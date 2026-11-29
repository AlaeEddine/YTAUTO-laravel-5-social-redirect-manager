<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Evenement de clic enregistre au passage sur /r/{token}.
 * IP hashee + cle de deduplication : pas de donnee personnelle en clair.
 */
class TrackingClick extends Model
{
    protected $table = 'l5_tracking_clicks';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['clicked_at' => 'datetime'];
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(TrackingLink::class, 'tracking_link_id');
    }
}
