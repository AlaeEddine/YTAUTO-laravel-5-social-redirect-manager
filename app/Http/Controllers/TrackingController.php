<?php

namespace App\Http\Controllers;

use App\Models\LandingView;
use App\Models\Video;
use App\Services\Tracking\TrackingService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Controller PUBLIC L5 (accessible depuis le domaine public de tracking) :
 *  - GET /r/{token}      : redirection trackee vers la VIDEO YouTube ;
 *  - GET /videos[/{loc}] : landing page des dernieres videos FR/AR (lien
 *                          de bio pour plateformes sans lien cliquable) ;
 *  - GET /asset/{vid}    : miniature servie publiquement (requise par les
 *                          APIs Instagram/TikTok PULL_FROM_URL) ;
 *  - GET /health         : sonde minimale.
 */
class TrackingController extends Controller
{
    public function redirect(string $token, Request $request, TrackingService $tracking)
    {
        RateLimiter::tooManyAttempts('l5r:'.$request->ip(), 60)
            ? abort(429)
            : RateLimiter::hit('l5r:'.$request->ip(), 60);

        $result = $tracking->handleRedirect($token, $request);

        if (! $result['ok'] && ($result['status'] ?? 0) >= 400) {
            abort($result['status'], $result['reason'] ?? 'token invalide');
        }

        return redirect()->away($result['redirect_to'], 302)
            ->header('Cache-Control', 'no-store, max-age=0');
    }

    public function landing(?string $locale = null)
    {
        $locale = in_array($locale, ['fr', 'ar'], true) ? $locale : 'fr';

        $videos = Video::where('resolution_status', 'resolved')
            ->whereNotNull('youtube_url')
            ->where('channel_code', $locale)
            ->orderByDesc('id')
            ->limit(12)
            ->get();

        // Vue de landing : attribution "profil/bio", jamais post individuel.
        try {
            $ipHash = substr(hash('sha256', 'l5|'.request()->ip().'|'.config('app.key')), 0, 24);
            LandingView::firstOrCreate(
                ['dedup_key' => hash('sha256', 'landing|'.$locale.'|'.$ipHash.'|'.now()->format('YmdH'))],
                ['locale' => $locale, 'source' => 'bio', 'viewed_at' => now(), 'ip_hash' => $ipHash]
            );
        } catch (\Throwable $e) {
            // La page publique reste servie meme si le tracking DB echoue.
        }

        return view('l5.pages.landing', ['locale' => $locale, 'videos' => $videos]);
    }

    /** Minature d'une video (servie par le domaine public, cache longue). */
    public function asset(string $videoId)
    {
        $video = Video::where('youtube_video_id', $videoId)->firstOrFail();
        $path = (string) $video->thumbnail_path;

        if ($path === '' || ! is_file($path)) {
            abort(404, 'minature absente');
        }

        return response()->file($path, ['Cache-Control' => 'public, max-age=86400']);
    }

    public function health()
    {
        return response()->json(['ok' => true, 'app' => 'L5', 'time' => now()->toIso8601String()]);
    }
}
