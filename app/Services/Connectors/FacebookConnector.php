<?php

namespace App\Services\Connectors;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Connecteur Facebook Pages — implementation reelle sur endpoints documentes
 * (audit du 2026-11, docs/API_CAPABILITY_MATRIX.md).
 *
 * OAuth (Login web, authorization code) :
 *   dialog   : https://www.facebook.com/{v}/dialog/oauth
 *   echange  : GET  https://graph.facebook.com/{v}/oauth/access_token
 *   long-lived : GET /oauth/access_token?grant_type=fb_exchange_token
 *   pages    : GET /me/accounts (jetons de Page ; taches CREATE_CONTENT)
 *
 * Publication (Page Feed) : POST /{page-id}/feed {message, link}
 *   - apercu du lien genere par le fournisseur (scraping du lien) ;
 *   - personnalisation d'image reservee aux liens possedes par la Page ;
 *   - le lien est cliquable (format "link post" documente).
 *
 * Tokens de Page long-lived : sans date d'expiration documentee.
 * Rate limits (BUC Pages, fenetre 24h) : erreurs 32 / 80001 => backoff.
 */
class FacebookConnector implements ConnectorInterface
{
    private const RETRYABLE_CODES = [4, 17, 32, 613, 80001];

    public function platform(): string
    {
        return 'facebook';
    }

    /** Capacites documentees (audit) : aucune capacite non documentee. */
    public function capabilities(): array
    {
        return [
            'publish_text' => true,      // POST /{page-id}/feed (message)
            'publish_image' => true,     // parametre picture (lien possede) / apercu
            'clickable_link' => true,    // link post
            'preview_card' => true,      // apercu auto (scraping du lien)
            'api_scheduling' => true,    // scheduled_publish_time (10 min - 75 j)
            'read_metrics' => true,      // post insights + champs (pages_read_engagement)
            'refresh_token' => true,    // page tokens long-lived sans expiration
            'token_model' => 'page_access_token_long_lived',
        ];
    }

    // ------------------------------------------------------------------ OAuth

    public function oauthAuthorizeUrl(string $state): string
    {
        $this->assertConfigured();
        $v = $this->graphVersion();
        $params = http_build_query([
            'client_id' => config('ytauto.connectors.facebook.app_id'),
            'redirect_uri' => $this->redirectUri(),
            'state' => $state,
            'response_type' => 'code',
            'scope' => implode(',', (array) config('ytauto.connectors.facebook.scopes')),
        ]);
        return "https://www.facebook.com/{$v}/dialog/oauth?{$params}";
    }

    public function oauthExchangeCode(string $code): array
    {
        $this->assertConfigured();
        $v = $this->graphVersion();

        // 1) Echange court terme.
        $response = Http::get("https://graph.facebook.com/{$v}/oauth/access_token", [
            'client_id' => config('ytauto.connectors.facebook.app_id'),
            'client_secret' => config('ytauto.connectors.facebook.app_secret'),
            'redirect_uri' => $this->redirectUri(),
            'code' => $code,
        ]);
        $this->assertGraphOk($response, 'echange code');

        $userToken = $response->json('access_token');
        if (empty($userToken)) {
            throw new RuntimeException('Facebook : access_token absent de la reponse.');
        }

        // 2) Echange long-lived user token (~60 jours, documente).
        $longLived = Http::get("https://graph.facebook.com/{$v}/oauth/access_token", [
            'grant_type' => 'fb_exchange_token',
            'client_id' => config('ytauto.connectors.facebook.app_id'),
            'client_secret' => config('ytauto.connectors.facebook.app_secret'),
            'fb_exchange_token' => $userToken,
        ]);
        if ($longLived->successful()) {
            $userToken = $longLived->json('access_token', $userToken);
        }

        // 3) Pages gerees + jetons de Page (external_id = page id).
        $pages = $this->listManagedPages($userToken);
        if ($pages === []) {
            throw new RuntimeException('Aucune Page Facebook geree par ce compte (tache CREATE_CONTENT requise pour publier).');
        }

        $primary = $pages[0];

        return [
            'access_token' => $primary['access_token'],
            'refresh_token' => null,
            'expires_at' => null, // Page token long-lived : pas d'expiration documentee
            'external_id' => (string) $primary['id'],
            'label' => (string) $primary['name'],
            'scopes' => (array) config('ytauto.connectors.facebook.scopes'),
        ];
    }

    /** Pages secondaires : autres comptes crees par le centre OAuth (§6.12). */
    public function listManagedPages(string $userToken): array
    {
        $v = $this->graphVersion();
        $response = Http::get("https://graph.facebook.com/{$v}/me/accounts", [
            'access_token' => $userToken,
            'fields' => 'id,name,access_token,tasks',
            'limit' => 25,
        ]);
        $this->assertGraphOk($response, 'me/accounts');

        $pages = [];
        foreach ($response->json('data', []) as $page) {
            $tasks = $page['tasks'] ?? [];
            // Tache documentee permettant CREATE_CONTENT sur la Page.
            if (in_array('CREATE_CONTENT', $tasks, true) || in_array('MANAGE', $tasks, true)) {
                if (! empty($page['access_token'])) {
                    $pages[] = $page;
                }
            }
        }
        return $pages;
    }

    public function oauthRefresh(SocialAccount $account): array
    {
        // Jetons de Page long-lived : sans expiration documentee ; le
        // renouvellement est donc un no-op (verifie par checkHealth).
        $token = $account->getAccessToken();
        if ($token === null) {
            throw new RuntimeException('Token absent : reconnexion requise.');
        }
        return ['access_token' => $token, 'expires_at' => $account->token_expires_at];
    }

    // ------------------------------------------------------- capacites reelles

    public function verifyAccount(SocialAccount $account): array
    {
        $health = $this->checkHealth($account);
        return $this->capabilities() + [
            'verified' => $health['ok'],
            'page_name' => $health['name'] ?? null,
            'tasks' => $health['tasks'] ?? [],
        ];
    }

    public function checkHealth(SocialAccount $account): array
    {
        $token = $account->getAccessToken();
        if ($token === null) {
            return ['ok' => false, 'reason' => 'token_illisible'];
        }
        $v = $this->graphVersion();
        $response = Http::get("https://graph.facebook.com/{$v}/{$account->external_id}", [
            'access_token' => $token,
            'fields' => 'id,name,permalink,tasks',
        ]);

        if (! $response->successful()) {
            $error = $response->json('error.code');
            return [
                'ok' => false,
                'reason' => 'http_'.$response->status(),
                'error_code' => $error,
                'needs_reauth' => in_array((int) $error, [190, 102, 10, 200], true),
            ];
        }

        $tasks = $response->json('tasks', []);
        return [
            'ok' => true,
            'name' => $response->json('name'),
            'tasks' => $tasks,
            'can_publish' => in_array('CREATE_CONTENT', $tasks, true) || in_array('MANAGE', $tasks, true),
        ];
    }

    // ------------------------------------------------------------ publication

    public function publish(SocialAccount $account, SocialPost $post): PublishResult
    {
        $token = $account->getAccessToken();
        if ($token === null) {
            return PublishResult::failure(401, 'token_absent', 'Token illisible ou manquant : reconnexion requise.', true);
        }

        $v = $this->graphVersion();
        $payload = [
            'message' => $post->content_text,
            'link' => $post->link_url,
            'published' => true,
        ];

        $response = Http::timeout(30)
            ->post("https://graph.facebook.com/{$v}/{$account->external_id}/feed", $payload + ['access_token' => $token]);

        if ($response->timeout() || $response->connectionError()) {
            // Reponse PERDUE : la publication a pu etre creee sans confirmation.
            return PublishResult::ambiguous('Timeout/connexion perdue lors de la publication Facebook.');
        }

        if ($response->successful() && $response->json('id')) {
            $postId = (string) $response->json('id');
            return PublishResult::success($postId, null, $response->status());
        }

        $error = $response->json('error');
        $code = (int) ($error['code'] ?? 0);
        $message = (string) ($error['message'] ?? $response->body());

        if (in_array($code, self::RETRYABLE_CODES, true)) {
            return PublishResult::failure($response->status(), (string) $code, 'Rate limit Facebook : '.$message);
        }
        if (in_array($code, [190, 102, 10, 200, 458], true)) {
            return PublishResult::failure($response->status(), (string) $code, $message, true);
        }

        return PublishResult::failure($response->status(), (string) $code, $message);
    }

    /**
     * Verification d'une publication "unconfirmed" : lecture des derniers
     * posts de la Page et recherche du contenu identique. Si trouve :
     * la publication existait => confirmation, jamais de doublon.
     */
    public function verifyPublication(SocialAccount $account, SocialPost $post): ?PublishResult
    {
        $token = $account->getAccessToken();
        if ($token === null) {
            return null;
        }
        $v = $this->graphVersion();
        $response = Http::get("https://graph.facebook.com/{$v}/{$account->external_id}/feed", [
            'access_token' => $token,
            'fields' => 'id,message,created_time,permalink_url',
            'limit' => 10,
        ]);
        if (! $response->successful()) {
            return null;
        }
        $needle = mb_substr(trim($post->content_text), 0, 120);
        foreach ($response->json('data', []) as $remote) {
            $remoteMessage = (string) ($remote['message'] ?? '');
            if ($needle !== '' && str_starts_with($remoteMessage, $needle)) {
                return PublishResult::success((string) $remote['id'], (string) ($remote['permalink_url'] ?? ''), 200);
            }
        }
        return null; // introuvable : la publication n'a vraisemblablement pas ete creee
    }

    public function readMetrics(SocialAccount $account, SocialPost $post): ?array
    {
        if (empty($post->external_id)) {
            return null;
        }
        $token = $account->getAccessToken();
        if ($token === null) {
            return null;
        }
        $v = $this->graphVersion();

        $insights = Http::get("https://graph.facebook.com/{$v}/{$post->external_id}/insights", [
            'access_token' => $token,
            'metric' => 'post_impressions,post_impressions_unique,post_clicks',
        ]);
        if (! $insights->successful()) {
            return null;
        }

        $metrics = ['captured_at' => now()->toIso8601String()];
        foreach ($insights->json('data', []) as $row) {
            $metrics[$row['name']] = $row['values'][0]['value'] ?? null;
        }
        return $metrics;
    }

    // ---------------------------------------------------------------- helpers

    private function graphVersion(): string
    {
        return (string) config('ytauto.connectors.facebook.graph_version', 'v27.0');
    }

    public function redirectUri(): string
    {
        return rtrim(config('app.url'), '/').'/social/facebook/callback';
    }

    private function assertConfigured(): void
    {
        if (! config('ytauto.connectors.facebook.app_id') || ! config('ytauto.connectors.facebook.app_secret')) {
            throw new RuntimeException('Facebook non configure : renseignez L5_FACEBOOK_APP_ID et L5_FACEBOOK_APP_SECRET (.env).');
        }
    }

    private function assertGraphOk($response, string $context): void
    {
        if (! $response->successful()) {
            $error = $response->json('error.message', $response->body());
            throw new RuntimeException("Facebook ({$context}) : {$error}");
        }
    }
}
