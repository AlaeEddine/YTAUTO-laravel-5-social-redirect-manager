<?php

namespace App\Console\Commands;

use App\Services\Tracking\TrackingAggregationService;
use Illuminate\Console\Command;

class AggregateTrackingCommand extends Command
{
    protected $signature = 'l5:tracking:aggregate {--from=} {--to=}';
    protected $description = 'Aggregate raw L5 tracking clicks into daily idempotent aggregates (additive).';

    public function handle(TrackingAggregationService $service): int
    {
        $result = $service->aggregate($this->option('from'), $this->option('to'));
        $this->line(json_encode($result, JSON_UNESCAPED_SLASHES));
        return self::SUCCESS;
    }
}
