<?php

namespace App\Console\Commands;

use App\Services\Tracking\TrackingService;
use Illuminate\Console\Command;

class TrackingStatsCommand extends Command
{
    protected $signature = 'l5:tracking:stats';

    protected $description = 'Statistiques de tracking des redirections (clics, uniques, par plateforme, par chaine)';

    public function handle(TrackingService $tracking): int
    {
        if (! $tracking->isAvailable()) {
            $this->warn('Tracking indisponible : L5_PUBLIC_BASE_URL non configure. Les campagnes utilisent des liens YouTube directs, les clics ne sont PAS trackes.');
            return self::SUCCESS;
        }

        $stats = $tracking->stats();
        $this->table(['Indicateur', 'Valeur'], [
            ['Clics total', (string) $stats['total']],
            ['Clics uniques (24h)', (string) $stats['unique']],
        ]);

        if (! empty($stats['by_platform'])) {
            $this->table(['Plateforme', 'Clics', 'Uniques'], array_map(fn ($r) => [$r['platform'], $r['n'], $r['u']], $stats['by_platform']));
        }
        if (! empty($stats['by_channel'])) {
            $this->table(['Chaine', 'Clics'], array_map(fn ($r) => [$r['channel_code'], $r['n']], $stats['by_channel']));
        }

        return self::SUCCESS;
    }
}
