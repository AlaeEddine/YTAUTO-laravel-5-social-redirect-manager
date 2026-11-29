<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Campagne L5 : une par video publiee (unique sur upload_id => idempotence).
 */
class Campaign extends Model
{
    protected $table = 'l5_campaigns';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'editorial_context' => 'array',
            'offer_resolved_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(SocialPost::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function canGeneratePosts(): bool
    {
        return in_array($this->status, ['active', 'paused'], true)
            && $this->video?->isDestinationReady();
    }
}
