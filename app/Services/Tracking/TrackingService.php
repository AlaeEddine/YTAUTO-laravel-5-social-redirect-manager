<?php

namespace App\Services\Tracking;

use App\Models\Campaign;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\TrackingClick;
use App\Models\TrackingLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Tracking des redirections L5 (master prompt §6.7/§6.8).
 *
 *  - URL publique : {L5_PUBLIC_BASE_URL}/r/{token} (jamais .local) ;
 *  - destination TOUJOURS lue en base (l4_uploads verifie) : aucune
 *    redirection ouverte, aucune destination arbitraire ;
 *  - protection : rate limit par IP, filtre robots, deduplication par
 *    (lien, ip_hashee, jour) => clics uniques ;
 *  - aucune donnee personnelle : IP hashee SHA-256 tronquee ;
 *  - si aucun domaine public n'est configure : tracking DECLARE
 *    INDISPONIBLE, liens YouTube directs (jamais d'URL .local publiee).
 */
class TrackingService
{
    public function isAvailable(): bool
    {
        $base = (string) config('ytauto.tracking.public_base_url');
        return $base !== '';
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('ytauto.tracking.public_base_url'), '/');
    }

    /** Lien de bio (landing page) pour plateformes sans lien cliquable. */
    public function bioLink(?string $locale = null): ?string
    {
        if (! $this->isAvailable()) {
            return null;
        }
        $locale = in_array($locale, ['fr', 'ar'], true) ? $locale : null;
        return $this->baseUrl().($locale ? '/videos/'.$locale : '/videos');
    }

    /** Cree le lien de tracking d'un post (idempotent : un lien par post). */
    public function createLinkForPost(SocialPost $post): ?TrackingLink
    {
        if (! $this->isAvailable()) {
            return null;
        }

        $existing = TrackingLink::where('post_id', $post->id)->first();
        if ($existing) {
            return $existing;
        }

        return TrackingLink::create([
            'token' => $this->generateToken(),
            'post_id' => $post->id,
            'campaign_id' => $post->campaign_id,
            'account_id' => $post->account_id,
            'platform' => $post->platform,
            'kind' => 'post',
            'destination_url' => $post->link_url, // URL YouTube verifiee
            'is_active' => true,
        ]);
    }

    public function trackingUrl(TrackingLink $link): string
    {
        return $this->baseUrl().'/r/'.$link->token;
    }

    /**
     * Redirection publique : valide le token, applique les protections,
     * enregistre le clic (avec deduplication) puis redirige.
     *
     * @return array{ok: bool, redirect_to?: string, status: int, reason?: string, link?: TrackingLink, counted?: bool}
     */
    public function handleRedirect(string $token, Request $request): array
    {
        $link = TrackingLink::where('token', $token)->first();
        if (! $link || ! $link->isUsable()) {
            return ['ok' => false, 'status' => 404, 'reason' => 'token_invalide'];
        }

        // Destination verifiee en base uniquement (jamais de parametre externe).
        $destination = $link->destination_url;
        if (! $this->isControlledYoutubeDestination($destination)) {
            return ['ok' => false, 'status' => 403, 'reason' => 'destination_non_autorisee'];
        }

        // Filtre robots obvious (aucune donnee enregistree).
        if ($this->looksLikeBot($request->userAgent())) {
            return ['ok' => true, 'status' => 200, 'redirect_to' => $destination, 'link' => $link, 'counted' => false];
        }

        $ip = $request->ip() ?: '0.0.0.0';
        $ipHash = substr(hash('sha256', 'l5|'.$ip.'|'.config('app.key')), 0, 24);

        // Rate limit par IP (fenetre glissante d'une minute).
        $window = (int) config('ytauto.tracking.clicks_per_ip_per_minute', 20);
        $counterKey = 'l5_rl_'.sha1($ipHash.'|'.now()->format('YmdHi'));
        $count = (int) Cache::get($counterKey, 0);
        if ($count >= $window) {
            // Au-dela du seuil : redirection quand meme (experience utilisateur),
            // clic NON enregistre, protection anti-spam documentee.
            return ['ok' => true, 'status' => 200, 'redirect_to' => $destination, 'link' => $link, 'counted' => false];
        }
        Cache::put($counterKey, $count + 1, 90);

        // Deduplication : (lien + ip + jour).
        $day = now()->format('Ymd');
        $dedupKey = hash('sha256', $link->id.'|'.$ipHash.'|'.$day);
        $uaHash = substr(hash('sha256', (string) $request->userAgent()), 0, 24);

        $click = TrackingClick::firstOrCreate(
            ['dedup_key' => $dedupKey],
            [
                'tracking_link_id' => $link->id,
                'campaign_id' => $link->campaign_id,
                'post_id' => $link->post_id,
                'platform' => $link->platform,
                'clicked_at' => now(),
                'ip_hash' => $ipHash,
                'ua_hash' => $uaHash,
                'referer_host' => $this->refererHost($request),
                'is_unique' => true,
            ]
        );

        return [
            'ok' => true,
            'status' => 302,
            'redirect_to' => $destination,
            'link' => $link,
            'counted' => true,
            'is_duplicate_today' => ! $click->wasRecentlyCreated,
        ];
    }

    // ---------------------------------------------------------------- statistiques

    /** @return array{total: int, unique: int, by_platform: array, by_channel: array}
     */
    public function stats(): array
    {
        $total = TrackingClick::count();
        $unique = TrackingClick::count('dedup_key');
        $byPlatform = TrackingClick::selectRaw('platform, COUNT(*) n, COUNT(DISTINCT dedup_key) u')
            ->groupBy('platform')->get();
        $byChannel = Campaign::join('l5_tracking_clicks', 'l5_tracking_clicks.campaign_id', '=', 'l5_campaigns.id')
            ->selectRaw('l5_campaigns.channel_code, COUNT(*) n')
            ->groupBy('l5_campaigns.channel_code')->get();

        return [
            'available' => $this->isAvailable(),
            'total' => $total,
            'unique' => $unique,
            'by_platform' => $byPlatform->toArray(),
            'by_channel' => $byChannel->toArray(),
        ];
    }

    /** Statistiques par campagne (clics par post, par plateforme, par video). */
    public function clicksForCampaign(int $campaignId): array
    {
        $clicks = TrackingClick::where('campaign_id', $campaignId)
            ->selectRaw('platform, COUNT(*) n, COUNT(DISTINCT dedup_key) u')
            ->groupBy('platform')
            ->get()
            ->toArray();

        $posts = TrackingClick::where('campaign_id', $campaignId)
            ->whereNotNull('post_id')
            ->selectRaw('post_id, COUNT(*) n')
            ->groupBy('post_id')
            ->pluck('n', 'post_id')
            ->toArray();

        return ['by_platform' => $clicks, 'by_post' => $posts];
    }

    // ---------------------------------------------------------------- helpers

    /** Destination RESTREINTE aux videos YouTube (https) : pas d'open redirect. */
    private function isControlledYoutubeDestination(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (! str_starts_with($url, 'https://')) {
            return false;
        }
        return in_array($host, ['www.youtube.com', 'youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtu.be'], true);
    }

    private function looksLikeBot(?string $userAgent): bool
    {
        if ($userAgent === null || trim($userAgent) === '') {
            return true;
        }
        $patterns = (array) config('ytauto.tracking.bot_user_agent_patterns', []);
        foreach ($patterns as $pattern) {
            if (stripos($userAgent, $pattern) !== false) {
                return true;
            }
        }
        return false;
    }

    private function refererHost(Request $request): ?string
    {
        $referer = $request->header('referer');
        if (! $referer) {
            return null;
        }
        $host = parse_url($referer, PHP_URL_HOST);
        return $host ? substr((string) $host, 0, 190) : null;
    }

    private function generateToken(): string
    {
        $length = (int) config('ytauto.tracking.token_length', 14);
        do {
            $token = strtoupper(Str::random($length));
        } while (TrackingLink::where('token', $token)->exists());
        return $token;
    }
}
