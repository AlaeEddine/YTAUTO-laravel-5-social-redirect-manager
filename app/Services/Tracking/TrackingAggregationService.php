<?php

namespace App\Services\Tracking;

use App\Models\TrackingClick;
use App\Models\TrackingDailyAggregate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Additive aggregation over raw l5_tracking_clicks. Raw table remains source of truth.
 * Idempotent: upserts by unique key (date,campaign,post,platform,metric_type,source).
 */
class TrackingAggregationService
{
    public function aggregate(?string $from = null, ?string $to = null): array
    {
        $fromDate = $from ? Carbon::parse($from)->toDateString() : now()->subDays(7)->toDateString();
        $toDate = $to ? Carbon::parse($to)->toDateString() : now()->toDateString();

        $rows = TrackingClick::query()
            ->whereDate('clicked_at', '>=', $fromDate)
            ->whereDate('clicked_at', '<=', $toDate)
            ->selectRaw('DATE(clicked_at) as metric_date, campaign_id, post_id, platform, COUNT(*) as raw_count, COUNT(DISTINCT dedup_key) as unique_count')
            ->groupBy('metric_date', 'campaign_id', 'post_id', 'platform')
            ->orderBy('metric_date')
            ->get();

        $upserted = 0;
        foreach ($rows as $row) {
            $key = [
                'metric_date' => $row->metric_date,
                'campaign_id' => $row->campaign_id,
                'post_id' => $row->post_id,
                'platform' => $row->platform ?: 'unknown',
                'metric_type' => 'l5.redirect.clicks',
                'source' => 'l5_tracking',
            ];
            $existing = TrackingDailyAggregate::where($key)->first();
            $payload = [
                'raw_count' => (int) $row->raw_count,
                'unique_count' => (int) $row->unique_count,
                'computed_at' => now(),
                'provenance' => [
                    'source_table' => 'l5_tracking_clicks',
                    'aggregation' => 'daily_group_by_campaign_post_platform',
                    'from' => $fromDate,
                    'to' => $toDate,
                ],
            ];
            if ($existing) {
                $changed = (int) $existing->raw_count !== (int) $payload['raw_count']
                    || (int) $existing->unique_count !== (int) $payload['unique_count'];
                if ($changed) {
                    $payload['export_status'] = 'pending';
                    $payload['exported_at'] = null;
                    $payload['last_export_error'] = null;
                }
                $existing->fill($payload)->save();
            } else {
                TrackingDailyAggregate::create($key + $payload + [
                    'export_status' => 'pending',
                    'export_attempts' => 0,
                ]);
            }
            $upserted++;
        }

        return [
            'from' => $fromDate,
            'to' => $toDate,
            'source_rows' => $rows->count(),
            'upserted' => $upserted,
            'table' => 'l5_tracking_daily_aggregates',
        ];
    }
}
