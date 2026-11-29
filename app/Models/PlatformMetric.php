<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Metriques plateforme publiees par les connecteurs qui les documentent. */
class PlatformMetric extends Model
{
    protected $table = 'l5_platform_metrics';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['raw' => 'array'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class);
    }
}
