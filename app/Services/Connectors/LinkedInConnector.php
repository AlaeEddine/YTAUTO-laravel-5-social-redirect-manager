<?php

namespace App\Services\Connectors;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Connecteur LinkedIn — Posts API documentee (audit 2026-11).
 *
 * OAuth 3-legged :
 *   authorization : https://www.linkedin.com/oauth/v2/authorization
 *   token         : POST  https://www.linkedin.com/oauth/v2/accessToken
 *   scopes        : r_organization_social, w_organization_social
 *   access token ~60 jours ; refresh token 365 jours (partenaires MDP).
 *
 * Publication : POST https://api.linkedin.com/rest/posts
 *   headers : LinkedIn-Version: {YYYYMM}, X-Restli-Protocol-Version: 2.0.0
 *   author  : urn:li:organization:{id} (role ADMIN/CONTENT_ADMIN) ou personne.
 *   La Posts API ne scrape PAS les URLs : le lien YouTube est place dans le
 *   commentary (texte du post, rendu cliquable par LinkedIn) ; une carte
 *   article exige title/description/thumbnail fournis manuellement (non
 *   implante : capacite declaree partielle, cf. matrice).
 */
class LinkedInConnector implements ConnectorInterface
{
    public function platform(): string
    {
        return 'linkedin';
    }

    public function capabilities(): array
    {
        return [
            'publish_text' => true,     // POST /rest/posts (commentary)
            'publish_image' => false,   // exige l'upload d'une image (non documente pour nous)
            'clickable_link' => true,   // URL dans le texte (rendue cliquable par LinkedIn)
            'preview_card' => 'partiel', // carte article possible si thumbnail fourni (urn image requis)
            'api_scheduling' => false,  // non documente
            'read_metrics' => false,    // non implemente (organisation analytics hors perimetre documente)
            'refresh_token' => true,    // 365 jours, partenaires MDP approuves
            'token_model' => 'access_60_days_refresh_365',
        ];
    }

    // ------------------------------------------------------------------ OAuth

    public function oauthAuthorizeUrl(string $state): string
    {
        $this->assertConfigured();
        $params = http_build_query([
            'response_type' => 'code',
            'client_id' => config('ytauto.connectors.linkedin.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'state' => $state,
            'scope' => implode(' ', (array) config('ytauto.connectors.linkedin.scopes')),
        ]);
        return 'https://www.linkedin.com/oauth/v2/authorization?'.$params;
    }

    public function oauthExchangeCode(string $code): array
    {
        $this->assertConfigured();

        $response = Http::asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => config('ytauto.connectors.linkedin.client_id'),
            'client_secret' => config('ytauto.connectors.linkedin.client_secret'),
            'redirect_uri' => $this->redirectUri(),
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('LinkedIn : echange de code echoue ('.$response->status().') : '.$response->body());
        }

        $accessToken = (string) $response->json('access_token');
        $expiresIn = (int) $response->json('expires_in', 5184000);

        // Identite + organisations gerees (autorisees a poster).
        $identity = Http::withToken($accessToken)
            ->acceptJson()
            ->get('https://api.linkedin.com/v2/userinfo');
        $personUrn = (string) ($identity->json('sub') ?? '');
        if ($personUrn === '') {
            $me = Http::withToken($accessToken)->acceptJson()->get('https://api.linkedin.com/v2/me');
            $personUrn = (string) ($me->json('id') ?? '');
        }

        $orgUrn = $this->findAdminOrganization($accessToken, $personUrn);

        return [
            'access_token' => $accessToken,
            'refresh_token' => null, // refresh token programme : partenaires MDP approuves uniquement
            'expires_at' => now()->addSeconds($expiresIn),
            'external_id' => $orgUrn !== '' ? $orgUrn : $personUrn,
            'label' => $orgUrn !== '' ? 'Organisation LinkedIn '.$this->orgIdFromUrn($orgUrn) : 'Compte LinkedIn',
            'scopes' => (array) config('ytauto.connectors.linkedin.scopes'),
            'author_urn' => $orgUrn !== '' ? $orgUrn : null,
        ];
    }

    /** Organisation dont le membre authentifie peut poster (role admin). */
    private function findAdminOrganization(string $accessToken, string $personUrn): string
    {
        $response = Http::withToken($accessToken)
            ->withHeaders(['X-Restli-Protocol-Version' => '2.0.0'])
            ->acceptJson()
            ->get('https://api.linkedin.com/rest/organizations', [
                'q' => 'organizationAcls',
                'organizationRole' => 'ADMIN',
                'projection' => '(elements*(entity~(localizedName,vanityName)))',
            ]);

        if (! $response->successful()) {
            return '';
        }
        $elements = $response->json('elements', []);
        foreach ($elements as $element) {
            $entity = $element['entity'] ?? null;
            $urn = is_string($entity) ? $entity : ($entity['entityUrn'] ?? null);
            if ($urn !== null && str_starts_with((string) $urn, 'urn:li:organization:')) {
                return (string) $urn;
            }
        }
        return '';
    }

    public function oauthRefresh(SocialAccount $account): array
    {
        $refresh = $account->getRefreshToken();
        if ($refresh === null) {
            // Sans refresh token programme : re-authentification necessaire
            // (documente). Le token de 60 jours est revalidable via la
            // reconnexion utilisateur.
            throw new RuntimeException('LinkedIn : refresh token non disponible pour ce compte (produit non approuve). Reconnexion requise.');
        }

        $response = Http::asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refresh,
            'client_id' => config('ytauto.connectors.linkedin.client_id'),
            'client_secret' => config('ytauto.connectors.linkedin.client_secret'),
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('LinkedIn : refresh echoue ('.$response->status().')');
        }
        return [
            'access_token' => (string) $response->json('access_token'),
            'expires_at' => now()->addSeconds((int) $response->json('expires_in', 5184000)),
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
        $response = Http::withToken($token)
            ->withHeaders([
                'X-Restli-Protocol-Version' => '2.0.0',
                'LinkedIn-Version' => $this->apiVersion(),
            ])
            ->acceptJson()
            ->get('https://api.linkedin.com/rest/organizations', ['q' => 'organizationAcls', 'organizationRole' => 'ADMIN']);

        return [
            'ok' => $response->successful(),
            'reason' => $response->successful() ? null : 'http_'.$response->status(),
            'needs_reauth' => in_array($response->status(), [401, 403], true),
        ];
    }

    // ------------------------------------------------------------ publication

    public function publish(SocialAccount $account, SocialPost $post): PublishResult
    {
        $token = $account->getAccessToken();
        if ($token === null) {
            return PublishResult::failure(401, 'token_absent', 'Token illisible : reconnexion requise.', true);
        }

        $author = $account->author_urn ?: $account->external_id;
        $body = [
            'author' => str_starts_with($author, 'urn:li:') ? $author : 'urn:li:person:'.$author,
            'commentary' => $post->content_text,
            'visibility' => 'PUBLIC',
            'distribution' => [
                'feedDistribution' => 'MAIN_FEED',
                'targetEntities' => [],
                'thirdPartyDistributionChannels' => [],
            ],
            'lifecycleState' => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
        ];

        $response = Http::timeout(30)
            ->withToken($token)
            ->withHeaders([
                'LinkedIn-Version' => $this->apiVersion(),
                'X-Restli-Protocol-Version' => '2.0.0',
            ])
            ->acceptJson()
            ->post('https://api.linkedin.com/rest/posts', $body);

        if ($response->timeout() || $response->connectionError()) {
            return PublishResult::ambiguous('Timeout lors de la publication LinkedIn : verification requise.');
        }

        if ($response->status() === 201) {
            $postId = $response->header('x-restli-id') ?? '';
            return PublishResult::success($postId, null, 201);
        }

        $message = mb_substr((string) $response->body(), 0, 600);
        $code = $response->json('code') ?? (string) $response->status();
        $needsReauth = in_array($response->status(), [401, 403], true);

        return PublishResult::failure($response->status(), (string) $code, $message, $needsReauth);
    }

    public function verifyPublication(SocialAccount $account, SocialPost $post): ?PublishResult
    {
        // Lecture des posts recents de l'organisation et recherche du contenu.
        $token = $account->getAccessToken();
        if ($token === null) {
            return null;
        }
        $author = $account->author_urn ?: $account->external_id;
        $response = Http::withToken($token)
            ->withHeaders([
                'LinkedIn-Version' => $this->apiVersion(),
                'X-Restli-Protocol-Version' => '2.0.0',
            ])
            ->acceptJson()
            ->get('https://api.linkedin.com/rest/posts', [
                'author' => $author,
                'count' => 10,
                'q' => 'author',
                'projection' => '(elements*(id,commentary))',
            ]);

        if (! $response->successful()) {
            return null;
        }
        $needle = mb_substr(trim($post->content_text), 0, 120);
        foreach ($response->json('elements', []) as $element) {
            $commentary = (string) ($element['commentary'] ?? '');
            if ($needle !== '' && str_starts_with($commentary, $needle)) {
                return PublishResult::success((string) $element['id'], null, 200);
            }
        }
        return null;
    }

    public function readMetrics(SocialAccount $account, SocialPost $post): ?array
    {
        // Non documente dans notre perimetre approuve => null honnete.
        return null;
    }

    // ---------------------------------------------------------------- helpers

    private function apiVersion(): string
    {
        return (string) config('ytauto.connectors.linkedin.api_version', '202609');
    }

    public function redirectUri(): string
    {
        return rtrim(config('app.url'), '/').'/social/linkedin/callback';
    }

    private function orgIdFromUrn(string $urn): string
    {
        return str_replace('urn:li:organization:', '', $urn);
    }

    private function assertConfigured(): void
    {
        if (! config('ytauto.connectors.linkedin.client_id') || ! config('ytauto.connectors.linkedin.client_secret')) {
            throw new RuntimeException('LinkedIn non configure : renseignez L5_LINKEDIN_CLIENT_ID et L5_LINKEDIN_CLIENT_SECRET (.env).');
        }
    }
}
