<?php

namespace App\Console\Commands;

use App\Jobs\SyncPlatformMetrics;
use Illuminate\Console\Command;

class AnalyticsSyncCommand extends Command
{
    protected $signature = 'l5:analytics:sync';

    protected $description = 'Synchronise les metriques documentees des publications (plateformes avec capacite read_metrics)';

    public function handle(): int
    {
        SyncPlatformMetrics::dispatchSync();
        $this->info('Synchronisation des metriques documentees terminee (les plateformes sans capacite documentee restent vides).');
        return self::SUCCESS;
    }
}
