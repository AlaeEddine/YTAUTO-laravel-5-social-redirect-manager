<?php

namespace App\Console\Commands;

use App\Jobs\ReconcileCampaigns;
use Illuminate\Console\Command;

class VideosReconcileCommand extends Command
{
    protected $signature = 'l5:videos:reconcile';

    protected $description = 'Reconciliation : detecte et rattrape les videos publiees manquantes (catch-up)';

    public function handle(): int
    {
        ReconcileCampaigns::dispatchSync();
        return self::SUCCESS;
    }
}
