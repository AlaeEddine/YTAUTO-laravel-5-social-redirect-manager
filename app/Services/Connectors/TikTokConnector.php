<?php

namespace App\Services\Connectors;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Connecteur TikTok — Content Posting API v2 (audit 2026-11).
 *
 * OAuth v2 :
 *   authorization : https://www.tiktok.com/v2/auth/authorize/
 *   token         : POST https://open.tiktokapis.com/v2/oauth/token/
 *   access token 2 h ; refresh token 180 jours (ROTATION : ancien token
 *   invalide des l'usage => stockage du nouveau token obligatoire).
 *
 * REGLES SPECIFIQUES (§6.6) :
 *  - L5 N'UPLOADE JAMAIS DE VIDEO TikTok (interdit) ;
 *  - la publication PHOTO (POST /v2/post/publish/content/init/,
 *    media_type=PHOTO, source PULL_FROM_URL sur domaine VERIFIE) est
 *    documentee : images publiques HTTPS ;
 *  - AUCUN champ lien externe dans post_info : les URLs ne sont pas
 *    cliquables et ne sont pas "matchees" (seuls # et @ le sont) ;
 *  - strategie declaree : "lien en bio" (landing L5), jamais de bouton
 *    cliquable simule ;
 *  - client non audite : posts en lecture SELF_ONLY uniquement =>
 *    l5:doctor avertit tant que l'audit d'app TikTok n'est pas passe ;
 *  - PULL_FROM_URL exige un prefixe d'URL VERIFIE dans la console TikTok.
 */
class TikTokConnector implements ConnectorInterface
{
    public function platform(): string
    {
        return 'tiktok';
    }

    public function capabilities(): array
    {
        return [
            'publish_text' => 'photo_only',  // pas de mode texte seul ; photo post + titre/description
            'publish_image' => true,          // media_type=PHOTO, PULL_FROM_URL, 35 images max
            'clickable_link' => false,        // AUCUN champ URL ; hashtags/mentions seulement
            'bio_link_strategy' => true,      // redirection uniquement via bio (non geree par API)
            'preview_card' => false,
            'api_scheduling' => false,
            'read_metrics' => false,          // hors perimetre documente approuve
            'refresh_token' => true,          // 180 jours, rotation a usage unique
            'token_model' => 'access_2h_refresh_180d_rotated',
            'limits' => ['title' => 90, 'description' => 4000, 'images' => 35, 'requests_per_min' => 6],
            'requires_app_audit' => true,     // sans audit : visibilite SELF_ONLY
        ];
    }

    // ------------------------------------------------------------------ OAuth

    public function oauthAuthorizeUrl(string $state): string
    {
        $this->assertConfigured();
        $params = http_build_query([
            'client_key' => config('ytauto.connectors.tiktok.client_key'),
            'scope' => implode(',', (array) config('ytauto.connectors.tiktok.scopes')),
            'redirect_uri' => $this->redirectUri(),
            'state' => $state,
            'response_type' => 'code',
        ]);
        return 'https://www.tiktok.com/v2/auth/authorize/?'.$params;
    }

    public function oauthExchangeCode(string $code): array
    {
        $this->assertConfigured();

        $response = Http::asForm()->post('https://open.tiktokapis.com/v2/oauth/token/', [
            'client_key' => config('ytauto.connectors.tiktok.client_key'),
            'client_secret' => config('ytauto.connectors.tiktok.client_secret'),
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->redirectUri(),
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('TikTok : echange de code echoue ('.$response->status().') : '.$response->body());
        }

        $data = $response->json('data');
        if (! is_array($data) || empty($data['access_token'])) {
            throw new RuntimeException('TikTok : access_token absent de la reponse.');
        }

        $openId = (string) ($data['open_id'] ?? '');
        $info = $this->userInfo($data['access_token'], $openId);

        return [
            'access_token' => (string) $data['access_token'],
            'refresh_token' => (string) ($data['refresh_token'] ?? '') ?: null,
            'expires_at' => now()->addSeconds((int) ($data['expires_in'] ?? 7200)),
            'refresh_expires_at' => now()->addSeconds((int) ($data['refresh_expires_in'] ?? 15552000)),
            'external_id' => $openId,
            'label' => (string) ($info['display_name'] ?? 'TikTok '.$openId),
            'scopes' => (array) ($data['scope'] ? explode(' ', (string) $data['scope']) : []),
        ];
    }

    public function oauthRefresh(SocialAccount $account): array
    {
        $refresh = $account->getRefreshToken();
        if ($refresh === null) {
            throw new RuntimeException('TikTok : refresh token absent, reconnexion requise.');
        }

        $response = Http::asForm()->post('https://open.tiktokapis.com/v2/oauth/token/', [
            'client_key' => config('ytauto.connectors.tiktok.client_key'),
            'client_secret' => config('ytauto.connectors.tiktok.client_secret'),
            'grant_type' => 'refresh_token',
            'refresh_token' => $refresh,
        ]);
        if (! $response->successful()) {
            throw new RuntimeException('TikTok : refresh echoue ('.$response->status().').');
        }

        $data = $response->json('data');
        if (! is_array($data) || empty($data['access_token'])) {
            throw new RuntimeException('TikTok : reponse refresh invalide.');
        }

        // ROTATION : le nouveau refresh_token remplace l'ancien (usage unique).
        return [
            'access_token' => (string) $data['access_token'],
            'refresh_token' => (string) ($data['refresh_token'] ?? ''),
            'expires_at' => now()->addSeconds((int) ($data['expires_in'] ?? 7200)),
            'refresh_expires_at' => now()->addSeconds((int) ($data['refresh_expires_in'] ?? 15552000)),
        ];
    }

    private function userInfo(string $accessToken, string $openId): array
    {
        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->post('https://open.tiktokapis.com/v2/user/info/', [
                'fields' => ['open_id', 'display_name', 'avatar_url', 'is_verified'],
            ]);
        $user = $response->json('data.user', []);
        return is_array($user) ? $user : [];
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
        $response = Http::withToken($token)->acceptJson()
            ->post('https://open.tiktokapis.com/v2/user/info/', ['fields' => ['open_id', 'display_name']]);
        $ok = $response->successful() && ((int) $response->json('data.user.open_id') !== 0 || is_array($response->json('data.user')));
        return [
            'ok' => $ok,
            'reason' => $ok ? null : 'http_'.$response->status(),
            'needs_reauth' => in_array($response->status(), [401], true),
            'display_name' => $response->json('data.user.display_name'),
        ];
    }

    // ------------------------------------------------------------ publication

    /**
     * Photo post (miniature de la video, servie par le domaine public L5,
     * prefixe d'URL verifie chez TikTok) + titre/description reels.
     * Aucun lien pretendu cliquable : CTA "lien en bio" uniquement.
     */
    public function publish(SocialAccount $account, SocialPost $post): PublishResult
    {
        $token = $account->getAccessToken();
        if ($token === null) {
            return PublishResult::failure(401, 'token_absent', 'Token illisible : reconnexion requise.', true);
        }

        $imageUrl = $this->publicThumbnailUrl($post);
        if ($imageUrl === null) {
            return PublishResult::failure(0, 'image_url_absente', 'Photo post impossible : L5_PUBLIC_BASE_URL (https) requis ou miniature absente.');
        }

        // Decoupe titre (90 runes) / description (4000 runes) documentee.
        $text = trim($post->content_text);
        $title = mb_substr(preg_split('/\n/', $text)[0] ?? '', 0, 90);
        $description = mb_substr($text, 0, 4000);

        $body = [
            'post_mode' => 'DIRECT_POST',
            'media_type' => 'PHOTO',
            'post_info' => [
                'title' => $title,
                'description' => $description,
                'privacy_level' => 'PUBLIC_TO_EVERYONE', // clients non audites : SELF_ONLY impose par TikTok
                'disable_comment' => false,
                'brand_content_toggle' => false,
                'brand_organic_toggle' => false,
            ],
            'source_info' => [
                'source' => 'PULL_FROM_URL',
                'photo_images' => [$imageUrl],
            ],
        ];

        $response = Http::timeout(30)
            ->withToken($token)
            ->acceptJson()
            ->post('https://open.tiktokapis.com/v2/post/publish/content/init/', $body);

        if ($response->timeout() || $response->connectionError()) {
            return PublishResult::ambiguous('Timeout TikTok : verification requise.');
        }

        $err = (string) $response->json('error.code', '');
        if ($response->successful() && ($err === 'ok' || $err === '')) {
            $publishId = (string) $response->json('data.publish_id', '');
            if ($publishId === '') {
                return PublishResult::ambiguous('publish_id absent de la reponse TikTok.');
            }
            return PublishResult::success($publishId, null, $response->status());
        }

        // Erreurs documentees.
        if (str_contains($err, 'spam_risk') || str_contains($err, 'rate')) {
            return PublishResult::failure($response->status(), $err, 'TikTok rate limit / spam risk : '.$err);
        }
        if (str_contains($err, 'unaudited_client_can_only_post_to_private_accounts')) {
            return PublishResult::failure($response->status(), $err, 'App TikTok non audite : posts limites aux comptes prives. Audit requis (voir docs/OAUTH_SETUP.md).');
        }
        if (str_contains($err, 'url_ownership_unverified')) {
            return PublishResult::failure($response->status(), $err, 'Prefixe d\'URL non verifie dans la console TikTok (domaine public L5).');
        }
        if (in_array($response->status(), [401], true)) {
            return PublishResult::failure($response->status(), $err, 'Token TikTok invalide.', true);
        }

        return PublishResult::failure($response->status(), $err ?: 'http_'.$response->status(), mb_substr((string) $response->body(), 0, 600));
    }

    public function verifyPublication(SocialAccount $account, SocialPost $post): ?PublishResult
    {
        // Polling de statut possible via /v2/post/publish/status/fetch/ mais
        // la reponse ne distingue pas un post deja cree d'un post echoue de
        // maniere fiable sans publish_id lisible => null honnete.
        return null;
    }

    public function readMetrics(SocialAccount $account, SocialPost $post): ?array
    {
        return null; // hors perimetre documente approuve
    }

    // ---------------------------------------------------------------- helpers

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
        return $base.'/asset/'.$campaign->video->youtube_video_id;
    }

    public function redirectUri(): string
    {
        return rtrim(config('app.url'), '/').'/social/tiktok/callback';
    }

    private function assertConfigured(): void
    {
        if (! config('ytauto.connectors.tiktok.client_key') || ! config('ytauto.connectors.tiktok.client_secret')) {
            throw new RuntimeException('TikTok non configure : renseignez L5_TIKTOK_CLIENT_KEY et L5_TIKTOK_CLIENT_SECRET (.env).');
        }
    }
}
