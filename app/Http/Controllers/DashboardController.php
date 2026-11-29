<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Tracking\TrackingService;
use Illuminate\Routing\Controller;

class DashboardController extends Controller
{
    public function index()
    {
        $kpi = [
            'videos_detected' => \App\Models\Video::count(),
            'videos_resolved' => \App\Models\Video::where('resolution_status', 'resolved')->count(),
            'campaigns_active' => Campaign::where('status', 'active')->count(),
            'posts_created' => SocialPost::count(),
            'posts_published' => SocialPost::published()->count(),
            'posts_scheduled' => SocialPost::scheduled()->count(),
            'posts_failed' => SocialPost::failed()->count(),
            'posts_unconfirmed' => SocialPost::where('status', SocialPost::STATUS_UNCONFIRMED)->count(),
            'accounts_connected' => SocialAccount::where('status', 'connected')->count(),
            'accounts_problem' => SocialAccount::whereIn('status', ['expired', 'revoked', 'error'])->count(),
        ];

        $tracking = app(TrackingService::class)->stats();

        // Repartition FR/AR des clics vers les chaines.
        $frClicks = collect($tracking['by_channel'] ?? [])->firstWhere('channel_code', 'fr')['n'] ?? 0;
        $arClicks = collect($tracking['by_channel'] ?? [])->firstWhere('channel_code', 'ar')['n'] ?? 0;

        $recentCampaigns = Campaign::with('video')->orderByDesc('id')->limit(8)->get();
        $recentPosts = SocialPost::with(['account', 'campaign.video'])->orderByDesc('id')->limit(10)->get();

        return view('l5.pages.dashboard', [
            'kpi' => $kpi,
            'trackingAvailable' => $tracking['available'],
            'clicksTotal' => $tracking['total'],
            'clicksUnique' => $tracking['unique'],
            'clicksByPlatform' => $tracking['by_platform'],
            'frClicks' => $frClicks,
            'arClicks' => $arClicks,
            'recentCampaigns' => $recentCampaigns,
            'recentPosts' => $recentPosts,
        ]);
    }
}
