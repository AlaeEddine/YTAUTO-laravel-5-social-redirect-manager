<?php

namespace App\Jobs;

use App\Models\Video;
use App\Services\Campaigns\CampaignService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Resolution des URLs : un upload L4 "publie" sans youtube_url reste en
 * attente (awaiting_url) et RETENTE automatiquement jusqu'a ce que L4
 * renseigne l'URL reelle. Interdit : fabriquer l'URL depuis un id suppose.
 */
class ResolveVideoUrl implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $backoff = 300;

    public function handle(CampaignService $campaigns): void
    {
        $waiting = Video::whereIn('resolution_status', ['awaiting_url', 'pending'])
            ->where('resolution_attempts', '<', (int) config('ytauto.l4.resolve_url_max_attempts', 5))
            ->orderBy('id')
            ->limit(20)
            ->get();

        foreach ($waiting as $video) {
            $video->resolution_attempts = (int) $video->resolution_attempts + 1;
            $video->last_checked_at = now();
            $video->save();

            $result = $campaigns->refreshVideoFromL4((int) $video->upload_id);

            if ($result['action'] === 'upload_disappeared') {
                $video->resolution_status = 'failed';
                $video->save();
                continue;
            }

            // updateOrCreate a recharge les champs L4 reels (url comprise).
            $fresh = Video::find($video->id);
            if ($fresh->isDestinationReady()) {
                $fresh->resolution_status = 'resolved';
                $fresh->save();
            }

            // La video devient eligible : campagne creee par le service
            // (idempotente) => generation du contenu des posts.
            if ($result['action'] === 'campaign_created' && $result['campaign_id'] !== null) {
                GeneratePostContent::dispatch((int) $result['campaign_id']);
            }
        }

        if ($waiting->isNotEmpty()) {
            Log::info('[L5] Resolution URLs traitee', ['count' => $waiting->count()]);
        }
    }
}
