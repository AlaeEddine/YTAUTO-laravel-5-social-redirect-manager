<?php

namespace App\Jobs;

use App\Models\PlatformMetric;
use App\Models\SocialPost;
use App\Services\Connectors\ConnectorManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Metriques des publications : uniquement pour les connecteurs qui
 * documentent la capacite read_metrics (audit). Aucune fabrication :
 * les autres plateformes ne produisent aucune metrique (null documente).
 */
class SyncPlatformMetrics implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function handle(ConnectorManager $connectors): void
    {
        $posts = SocialPost::with('account')
            ->where('status', SocialPost::STATUS_PUBLISHED)
            ->whereNotNull('external_id')
            ->orderByDesc('published_at')
            ->limit(100)
            ->get();

        $captured = 0;
        foreach ($posts as $post) {
            $caps = $connectors->for($post->platform)->capabilities();
            if (($caps['read_metrics'] ?? false) !== true) {
                continue; // capacite non documentee : aucune metrique pretendue
            }
            if (! $post->account || $post->account->status !== 'connected') {
                continue;
            }

            $metrics = $connectors->for($post->platform)->readMetrics($post->account, $post);
            if ($metrics === null) {
                continue;
            }

            PlatformMetric::updateOrCreate(
                ['post_id' => $post->id, 'captured_on' => now()->toDateString()],
                [
                    'platform' => $post->platform,
                    'impressions' => $metrics['post_impressions'] ?? null,
                    'reactions' => null,
                    'comments' => null,
                    'shares' => null,
                    'raw' => $metrics,
                ]
            );
            $captured++;
        }

        if ($captured > 0) {
            Log::info('[L5] Metriques plateforme synchronisees', ['captured' => $captured]);
        }
    }
}
