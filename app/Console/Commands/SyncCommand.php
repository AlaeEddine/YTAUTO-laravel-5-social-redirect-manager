<?php

namespace App\Console\Commands;

use App\Jobs\DiscoverPublishedVideos;
use App\Jobs\PublishSocialPost;
use App\Jobs\ReconcileCampaigns;
use App\Jobs\RefreshSocialTokens;
use App\Jobs\SyncPlatformMetrics;
use App\Services\State\L5State;
use Illuminate\Console\Command;
use Throwable;

/**
 * l5:sync - cycle complet synchronise : decouverte (polling), resolution,
 * publication due, refresh tokens, metriques documentees, reconciliation
 * periodique. Idempotent, securise par verrous.
 */
class SyncCommand extends Command
{
    protected $signature = 'l5:sync {--force-reconcile : force la reconciliation complete}';

    protected $description = 'Cycle L5 : decouverte des videos L4, publication des posts dus, refresh, metriques';

    public function handle(L5State $state): int
    {
        $this->info('[L5] Debut du cycle de synchronisation.');

        // 1) Decouverte (polling incrementiel).
        DiscoverPublishedVideos::dispatchSync();

        // 2) Resolution des URLs en attente.
        \App\Jobs\ResolveVideoUrl::dispatchSync();

        // 3) Publications dues.
        try {
            $publishing = app(\App\Services\Publishing\PublishingService::class);
            $results = $publishing->publishDuePosts();
            $this->info(sprintf(
                'Publications : %d reussies, %d echouees, %d non confirmees, %d ignorees.',
                $results['published'], $results['failed'], $results['unconfirmed'], $results['skipped']
            ));
        } catch (Throwable $e) {
            $this->error('Erreur publication : '.$e->getMessage());
        }

        // 4) Refresh des tokens proches de l'expiration.
        RefreshSocialTokens::dispatchSync();

        // 5) Metriques documentees.
        SyncPlatformMetrics::dispatchSync();

        // 6) Reconciliation periodique (catch-up anti-videos manquantes).
        $lastReconcile = $state->get('last_reconcile_at');
        $hours = (int) config('ytauto.discovery.reconcile_every_hours', 6);
        $shouldReconcile = $this->option('force-reconcile')
            || $lastReconcile === null
            || now()->parse($lastReconcile)->addHours($hours)->isPast();

        if ($shouldReconcile) {
            ReconcileCampaigns::dispatchSync();
            $state->set('last_reconcile_at', now()->toIso8601String());
        }

        $this->info('[L5] Cycle termine.');
        return self::SUCCESS;
    }
}
