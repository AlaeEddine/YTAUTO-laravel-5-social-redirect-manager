<?php

namespace App\Services\Connectors;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Connecteur Instagram — Business Login (Instagram API with Instagram Login,
 * audit 2026-11).
 *
 * OAuth :
 *   authorization : https://www.instagram.com/oauth/authorize
 *   echange       : POST https://api.instagram.com/oauth/access_token
 *   long-lived    : GET  https://graph.instagram.com/access_token
 *                   (grant_type=ig_exchange_token, ~60 jours)
 *   refresh       : GET  https://graph.instagram.com/refresh_access_token
 *                   (grant_type=ig_refresh_token)
 *   scopes : instagram_business_basic, instagram_business_content_publish
 *
 * LIMITES ESSENTIELLES (regle §6.6 du master prompt : ne jamais pretendre
 * qu'une redirection fonctionne sans verification documentaire) :
 *   - publication image : conteneur (image_url PUBLIC HTTPS) + media_publish ;
 *   - les URL placees dans les LEGENDES de posts feed ne sont pas cliquables
 *     (comportement produit ; la doc ne le documente pas explicitement) ;
 *   - sticker "lien" des Stories : NON supporte par l'API (documente) ;
 *   - strategie honnete : "lien en bio" (landing page L5 en URL de profil,
 *     posee manuellement une fois) + tracking du bio.
 */
class InstagramConnector implements ConnectorInterface
{
    public function platform(): string
    {
        return 'instagram';
    }

    public function capabilities(): array
    {
        return [
            'publish_text' => true,     // legende (caption, 2200 caracteres)
            'publish_image' => true,    // conteneur image_url (HTTPS public) + media_publish
            'clickable_link' => false,  // liens de legende non cliquables (declaration stricte)
            'bio_link_strategy' => true, // redirection via lien de profil (landing L5)
            'preview_card' => false,
            'api_scheduling' => false, // non documente (les posts publies immediatement)
            'read_metrics' => false,    // non documente dans le perimetre approuve
            'refresh_token' => true,    // ig_refresh_token documente
            'token_model' => 'ig_long_lived_60d_refreshable',
            'limits' => ['caption' => 2200, 'hashtags' => 30, 'api_posts_24h' => 50],
        ];
    }

    // ------------------------------------------------------------------ OAuth

    public function oauthAuthorizeUrl(string $state): string
    {
        $this->assertConfigured();
        $params = http_build_query([
            'client_id' => config('ytauto.connectors.instagram.app_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(',', (array) config('ytauto.connectors.instagram.scopes')),
            'state' => $state,
        ]);
        return 'https://www.instagram.com/oauth/authorize?'.$params;
    }

    public function oauthExchangeCode(string $code): array
    {
        $this->assertConfigured();

        $response = Http::asForm()->post('https://api.instagram.com/oauth/access_token', [
            'client_id' => config('ytauto.connectors.instagram.app_id'),
            'client_secret' => config('ytauto.connectors.instagram.app_secret'),
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->redirectUri(),
            'code' => $code,
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('Instagram : echange de code echoue ('.$response->status().') : '.$response->body());
        }

        $shortToken = (string) $response->json('access_token');
        $userId = (string) $response->json('user_id');

        // Long-lived token (~60 jours, documente) puis profil.
        $long = Http::get('https://graph.instagram.com/access_token', [
            'grant_type' => 'ig_exchange_token',
            'client_secret' => config('ytauto.connectors.instagram.app_secret'),
            'access_token' => $shortToken,
        ]);
        $token = $long->successful() ? (string) $long->json('access_token') : $shortToken;

        $profile = Http::get("https://graph.instagram.com/v27.0/me", [
            'access_token' => $token,
            'fields' => 'id,username,account_type',
        ]);
        $username = (string) ($profile->json('username') ?? $userId);

        return [
            'access_token' => $token,
            'refresh_token' => null,
            'expires_at' => now()->addDays(55), // ~60 jours, marge de securite
            'external_id' => $userId,
            'label' => $username !== '' ? '@'.$username : 'Instagram '.$userId,
            'scopes' => (array) config('ytauto.connectors.instagram.scopes'),
        ];
    }

    public function oauthRefresh(SocialAccount $account): array
    {
        $token = $account->getAccessToken();
        if ($token === null) {
            throw new RuntimeException('Instagram : token illisible, reconnexion requise.');
        }
        $response = Http::get('https://graph.instagram.com/refresh_access_token', [
            'grant_type' => 'ig_refresh_token',
            'access_token' => $token,
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('Instagram : refresh echoue ('.$response->status().').');
        }
        return [
            'access_token' => (string) $response->json('access_token'),
            'expires_at' => now()->addDays(55),
        ];
    }

    // ------------------------------------------------------- capacites reelles

    public function verifyAccount(SocialAccount $account): array
    {
        $health = $this->checkHealth($account);
        return $this->capabilities() + ['verified' => $health['ok']];
    }

    public function checkHealth(SocialAccount $account): array
    {
        $token = $account->getAccessToken();
        if ($token === null) {
            return ['ok' => false, 'reason' => 'token_illisible'];
        }
        $response = Http::get("https://graph.instagram.com/v27.0/me", [
            'access_token' => $token,
            'fields' => 'id,username,account_type',
        ]);
        $ok = $response->successful();
        return [
            'ok' => $ok,
            'reason' => $ok ? null : 'http_'.$response->status(),
            'needs_reauth' => in_array($response->status(), [400, 401], true),
            'username' => $response->json('username'),
        ];
    }

    // ------------------------------------------------------------ publication

    /**
     * Publication Instagram : image (miniature de la video servie par le
     * domaine public L5) + legende. CTA HONNETE : "lien en bio" — jamais
     * d'affirmation d'un lien cliquable inexistant.
     */
    public function publish(SocialAccount $account, SocialPost $post): PublishResult
    {
        $token = $account->getAccessToken();
        if ($token === null) {
            return PublishResult::failure(401, 'token_absent', 'Token illisible : reconnexion requise.', true);
        }

        $imageUrl = $this->publicThumbnailUrl($post);
        if ($imageUrl === null) {
            return PublishResult::failure(0, 'image_url_absente', 'Publication Instagram impossible : L5_PUBLIC_BASE_URL non configure (image_url HTTPS publique requise).');
        }

        // 1) Conteneur.
        $container = Http::timeout(30)->post("https://graph.instagram.com/v27.0/{$account->external_id}/media", [
            'access_token' => $token,
            'image_url' => $imageUrl,
            'caption' => $post->content_text,
        ]);

        if ($container->timeout() || $container->connectionError()) {
            return PublishResult::ambiguous('Timeout a la creation du conteneur Instagram.');
        }
        if (! $container->successful()) {
            $code = (string) $container->json('error.code', $container->status());
            $needsReauth = in_array($container->status(), [400, 401], true) && str_contains((string) $container->body(), 'oauth');
            return PublishResult::failure($container->status(), $code, mb_substr((string) $container->body(), 0, 600), $needsReauth);
        }

        $creationId = (string) $container->json('id');
        if ($creationId === '') {
            return PublishResult::ambiguous('Conteneur Instagram cree sans id lisible.');
        }

        // 2) Attente de fin de traitement (polling documente ~1 min max).
        $ready = false;
        for ($i = 0; $i < 5; $i++) {
            sleep(min(12, max(3, $i * 4)));
            $status = Http::get("https://graph.instagram.com/v27.0/{$creationId}", [
                'access_token' => $token,
                'fields' => 'status_code',
            ]);
            $statusCode = (string) $status->json('status_code');
            if ($statusCode === 'FINISHED') {
                $ready = true;
                break;
            }
            if (in_array($statusCode, ['ERROR', 'EXPIRED'], true)) {
                return PublishResult::failure(200, $statusCode, 'Conteneur Instagram : '.$statusCode);
            }
        }
        if (! $ready) {
            return PublishResult::ambiguous('Conteneur Instagram non FINISHED dans le delai : verification requise.');
        }

        // 3) Publication.
        $publish = Http::timeout(30)->post("https://graph.instagram.com/v27.0/{$account->external_id}/media_publish", [
            'access_token' => $token,
            'creation_id' => $creationId,
        ]);
        if ($publish->timeout() || $publish->connectionError()) {
            return PublishResult::ambiguous('media_publish Instagram : reponse perdue, verification requise.');
        }
        if ($publish->successful()) {
            $mediaId = (string) $publish->json('id');
            return PublishResult::success($mediaId, null, $publish->status());
        }
        $code = (string) $publish->json('error.code', $publish->status());
        return PublishResult::failure($publish->status(), $code, mb_substr((string) $publish->body(), 0, 600));
    }

    public function verifyPublication(SocialAccount $account, SocialPost $post): ?PublishResult
    {
        $token = $account->getAccessToken();
        if ($token === null) {
            return null;
        }
        // Les conteneurs expires ne sont plus lisibles : verification via
        // media recent impossible de maniere documentee => null honnete.
        return null;
    }

    public function readMetrics(SocialAccount $account, SocialPost $post): ?array
    {
        // Non documente dans le perimetre approuve (audit) => null.
        return null;
    }

    // ---------------------------------------------------------------- helpers

    /** URL publique HTTPS de la miniature (requise par Meta). */
    private function publicThumbnailUrl(SocialPost $post): ?string
    {
        $base = rtrim((string) config('ytauto.tracking.public_base_url'), '/');
        if ($base === '' || ! str_starts_with($base, 'https://')) {
            return null;
        }
        $campaign = $post->campaign;
        $path = $campaign?->video?->thumbnail_path;
        if (! $path || ! is_file($path)) {
            return null;
        }
        // Sert la miniature via la route publique L5 (asset signe).
        return $base.'/asset/'.$campaign->video->youtube_video_id;
    }

    public function redirectUri(): string
    {
        return rtrim(config('app.url'), '/').'/social/instagram/callback';
    }

    private function assertConfigured(): void
    {
        if (! config('ytauto.connectors.instagram.app_id') || ! config('ytauto.connectors.instagram.app_secret')) {
            throw new RuntimeException('Instagram non configure : renseignez L5_INSTAGRAM_APP_ID et L5_INSTAGRAM_APP_SECRET (.env).');
        }
    }
}
