<?php

namespace App\Console\Commands;

use App\Jobs\DiscoverPublishedVideos;
use Illuminate\Console\Command;

class VideosDiscoverCommand extends Command
{
    protected $signature = 'l5:videos:discover {--catch-up : force le mode rattrapage}';

    protected $description = 'Decouvre les videos publiees par L4 (polling incrementiel, idempotent)';

    public function handle(): int
    {
        DiscoverPublishedVideos::dispatchSync((bool) $this->option('catch-up'));
        return self::SUCCESS;
    }
}
