<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\SocialPost;
use App\Services\Editorial\EditorialContentService;
use App\Services\Tracking\TrackingService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class CampaignsController extends Controller
{
    public function index()
    {
        $campaigns = Campaign::with(['video', 'posts'])->orderByDesc('id')->paginate(30);
        return view('l5.pages.campaigns', ['campaigns' => $campaigns]);
    }

    public function show(int $campaignId, TrackingService $tracking)
    {
        $campaign = Campaign::with(['video', 'posts.account', 'posts.events'])->findOrFail($campaignId);

        $clicks = $tracking->clicksForCampaign($campaign->id);

        return view('l5.pages.campaign', [
            'campaign' => $campaign,
            'clicksByPlatform' => $clicks['by_platform'],
            'clicksByPost' => $clicks['by_post'],
        ]);
    }

    public function pause(int $campaignId, Request $request)
    {
        $request->validate(['confirm' => 'accepted']);
        $campaign = Campaign::findOrFail($campaignId);
        $campaign->status = $campaign->status === 'paused' ? 'active' : 'paused';
        $campaign->save();
        return back()->with('status', 'Campagne '.($campaign->status === 'paused' ? 'suspendue (posts programmés annulés à la publication)' : 'réactivée').'.');
    }

    public function cancel(int $campaignId, Request $request)
    {
        $request->validate(['confirm' => 'accepted']);
        $campaign = Campaign::findOrFail($campaignId);
        $campaign->status = 'cancelled';
        $campaign->save();

        SocialPost::where('campaign_id', $campaign->id)
            ->whereIn('status', [SocialPost::STATUS_DRAFT, SocialPost::STATUS_SCHEDULED])
            ->update(['status' => SocialPost::STATUS_CANCELLED]);

        return redirect()->route('l5.campaigns')->with('status', 'Campagne annulée.');
    }
}
