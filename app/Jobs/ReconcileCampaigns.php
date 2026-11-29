<?php

namespace App\Jobs;

use App\Models\SocialPost;
use App\Models\Video;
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
 * Reconciliation (catch-up) : detecte les videos publiees MANQUEES par le
 * polling (hors fenetre de curseur, chgt de planning L4, arret de L5) et
 * rattrape sans creer de doublons. Le curseur est RECALCULE sur l'etat
 * reel, pas sur l'historique d'execution.
 */
class ReconcileCampaigns implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function handle(
        L4PublicationReader $reader,
        CampaignService $campaigns,
        L5State $state,
    ): void {
        if (! $state->acquireLock('reconcile', 300)) {
            return;
        }

        try {
            $recent = $reader->recentPublishedUploads(200);
            $maxKnown = (int) $state->getInteger('cursor.l4_uploads_id', 0);

            $missing = [];
            foreach ($recent as $upload) {
                if ((int) $upload->id > $maxKnown) {
                    $missing[] = (int) $upload->id;
                }
            }

            // Recalage du curseur au maximum reel observe.
            $realMax = $recent ? (int) max(array_map(fn ($u) => (int) $u->id, $recent)) : $maxKnown;
            if ($realMax < $maxKnown) {
                // L4 a pu etre purge/reset : on ne JAMAIS recule le curseur
                // silencieusement ; a traiter manuellement (doctor le signale).
                Log::warning('[L5] Curseur superieur aux uploads recents L4 : etat a verifier (l5:doctor).');
            }

            // Re-enregistrement idempotent de tout l'historique recent :
            // les videos deja connues ne sont pas re-creees.
            $created = 0;
            foreach ($recent as $upload) {
                $result = $campaigns->registerPublishedUpload($upload);
                if ($result['action'] === 'campaign_created') {
                    $created++;
                    if ($result['campaign_id'] !== null) {
                        GeneratePostContent::dispatch((int) $result['campaign_id']);
                    }
                }
            }

            if ($realMax > $maxKnown) {
                $state->set('cursor.l4_uploads_id', (string) $realMax);
            }

            // Videos L5 en attente dont l'URL est desormais disponible.
            ResolveVideoUrl::dispatch();

            Log::info('[L5] Reconciliation terminee', [
                'recent_uploads' => count($recent),
                'missing_ids' => $missing,
                'campaigns_created' => $created,
            ]);
        } finally {
            $state->releaseLock('reconcile');
        }
    }
}
