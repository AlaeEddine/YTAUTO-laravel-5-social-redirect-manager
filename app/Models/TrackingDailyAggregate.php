<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrackingDailyAggregate extends Model
{
    protected $table = 'l5_tracking_daily_aggregates';
    protected $guarded = [];
    protected $casts = [
        'metric_date' => 'date',
        'computed_at' => 'datetime',
        'exported_at' => 'datetime',
        'provenance' => 'array',
        'raw_count' => 'integer',
        'unique_count' => 'integer',
        'export_attempts' => 'integer',
    ];
}
