<?php

namespace App\Services\Tracking;

use App\Models\TrackingDailyAggregate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class L6AttributionExportService
{
    public const CONTRACT = 'ytautomation.l5.attribution.v1';

    public function exportPending(int $limit = 100): array
    {
        $base = rtrim((string) config('ytauto.l6_attribution.base_url', ''), '/');
        $path = (string) config('ytauto.l6_attribution.ingest_path', '/api/v1/attribution/l5/ingest');
        $secret = (string) config('ytauto.l6_attribution.secret', '');
        $timeout = (int) config('ytauto.l6_attribution.timeout_seconds', 10);
        if ($base === '') {
            throw new RuntimeException('L6 attribution base URL not configured');
        }

        $rows = TrackingDailyAggregate::whereIn('export_status', ['pending', 'failed'])
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $sent = 0; $duplicates = 0; $failed = 0; $results = [];
        foreach ($rows as $row) {
            $events = $this->payloadForAggregate($row);
            $body = json_encode(['events' => $events], JSON_UNESCAPED_SLASHES);
            $timestamp = now()->toIso8601String();
            $sig = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
            try {
                $response = Http::timeout($timeout)
                    ->withHeaders([
                        'X-L6-Timestamp' => $timestamp,
                        'X-L6-Signature' => $sig,
                        'Accept' => 'application/json',
                        'Content-Type' => 'application/json',
                    ])
                    ->withBody($body, 'application/json')
                    ->post($base . $path);

                if ($response->successful()) {
                    $json = $response->json();
                    $row->export_status = 'sent';
                    $row->exported_at = now();
                    $row->export_attempts = (int) $row->export_attempts + 1;
                    $row->last_export_error = null;
                    $row->l6_dedupe_key = $events[0]['event_id'] ?? $row->l6_dedupe_key;
                    $row->save();
                    $sent++;
                    $duplicates += (int) ($json['duplicates'] ?? 0);
                    $results[] = ['aggregate_id' => $row->id, 'status' => 'sent', 'response' => $json];
                } else {
                    $row->export_status = 'failed';
                    $row->export_attempts = (int) $row->export_attempts + 1;
                    $row->last_export_error = substr((string) $response->body(), 0, 1000);
                    $row->save();
                    $failed++;
                    $results[] = ['aggregate_id' => $row->id, 'status' => 'failed', 'http' => $response->status()];
                }
            } catch (\Throwable $e) {
                $row->export_status = 'failed';
                $row->export_attempts = (int) $row->export_attempts + 1;
                $row->last_export_error = substr($e->getMessage(), 0, 1000);
                $row->save();
                $failed++;
                $results[] = ['aggregate_id' => $row->id, 'status' => 'error', 'error' => $e->getMessage()];
            }
        }

        return ['selected' => $rows->count(), 'sent' => $sent, 'duplicates' => $duplicates, 'failed' => $failed, 'results' => $results];
    }

    public function payloadForAggregate(TrackingDailyAggregate $row): array
    {
        $baseId = implode(':', ['l5agg', $row->id, $row->metric_date?->toDateString(), $row->campaign_id, $row->post_id ?? 'null', $row->platform]);
        $common = [
            'contract' => self::CONTRACT,
            'campaign_id' => (string) $row->campaign_id,
            'content_id' => $row->post_id !== null ? (string) $row->post_id : null,
            'platform' => (string) $row->platform,
            'metric_date' => $row->metric_date?->toDateString(),
            'collected_at' => ($row->computed_at ?? now())->toIso8601String(),
            'provenance' => [
                'source_system' => 'l5',
                'source_table' => 'l5_tracking_daily_aggregates',
                'aggregate_id' => $row->id,
                'metric_type_source' => $row->metric_type,
            ],
        ];
        return [
            $common + ['event_id' => $baseId . ':raw', 'metric_type' => 'l5.redirect.clicks.raw', 'metric_value' => (int) $row->raw_count],
            $common + ['event_id' => $baseId . ':unique', 'metric_type' => 'l5.redirect.clicks.unique', 'metric_value' => (int) $row->unique_count],
        ];
    }
}
