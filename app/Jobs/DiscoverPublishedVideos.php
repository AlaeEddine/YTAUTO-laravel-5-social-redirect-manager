<?php

namespace App\Jobs;

use App\Services\Campaigns\CampaignService;
use App\Services\Publication\L4PublicationReader;
use App\Services\State\L5State;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Decouverte autonome des videos publiees par L4 (polling incrementiel par
 * curseur d'id ; catch-up periodique par reconciliation). Une deuxieme
 * execution ne cree JAMAIS de doublon (idempotence par upload_id unique).
 */
class DiscoverPublishedVideos implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly ?int $afterUploadId = null,
        public readonly bool $catchUp = false,
    ) {
    }

    public function handle(
        L4PublicationReader $reader,
        CampaignService $campaigns,
        L5State $state,
    ): void {
        // Verrou : eviter deux decouvertes concurrentes.
        if (! $state->acquireLock('discovery', 180)) {
            Log::info('[L5] Decouverte deja en cours (verrou) : ignoree.');
            return;
        }

        try {
            $afterId = $this->afterUploadId ?? $state->getInteger('cursor.l4_uploads_id', 0);
            $uploads = $this->catchUp
                ? $reader->recentPublishedUploads($state->getInteger('cursor.l4_uploads_id', 0) > 0 ? null : 200)
                : $reader->publishedUploadsSince($afterId > 0 ? $afterId : null, (int) config('ytauto.discovery.batch', 50));

            $created = 0;
            $known = 0;
            $notEligible = 0;

            foreach ($uploads as $upload) {
                $result = $campaigns->registerPublishedUpload($upload);
                match ($result['action']) {
                    'campaign_created' => $created++,
                    'already_known' => $known++,
                    default => $notEligible++,
                };

                // Generation du contenu des posts (une fois la campagne creee).
                if ($result['action'] === 'campaign_created' && $result['campaign_id']) {
                    GeneratePostContent::dispatch($result['campaign_id'])->delay(now()->addSeconds(5));
                }

                $newMax = max($afterId, (int) $upload->id);
                $state->set('cursor.l4_uploads_id', (string) $newMax);
            }

            Log::info('[L5] Decouverte terminee', [
                'examined' => count($uploads),
                'created' => $created,
                'known' => $known,
                'not_eligible' => $notEligible,
                'catch_up' => $this->catchUp,
            ]);
        } finally {
            $state->releaseLock('discovery');
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error('[L5] Job de decouverte en echec definitif', ['error' => $e->getMessage()]);
    }
}
