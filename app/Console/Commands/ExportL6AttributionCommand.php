<?php

namespace App\Console\Commands;

use App\Services\Tracking\L6AttributionExportService;
use Illuminate\Console\Command;

class ExportL6AttributionCommand extends Command
{
    protected $signature = 'l5:tracking:export-l6 {--limit=100}';
    protected $description = 'Export pending L5 tracking aggregates to L6 attribution ingest endpoint (idempotent).';

    public function handle(L6AttributionExportService $service): int
    {
        $result = $service->exportPending((int) $this->option('limit'));
        $this->line(json_encode($result, JSON_UNESCAPED_SLASHES));
        return ($result['failed'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
    }
}
