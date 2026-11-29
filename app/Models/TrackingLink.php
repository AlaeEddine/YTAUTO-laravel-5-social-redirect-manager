<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lien de tracking public : https://DOMAINE_PUBLIC/r/{token}
 * La destination est TOUJOURS l'URL YouTube verifiee stockee en DB.
 */
class TrackingLink extends Model
{
    protected $table = 'l5_tracking_links';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function clicks(): HasMany
    {
        return $this->hasMany(TrackingClick::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class);
    }

    public function isUsable(): bool
    {
        return $this->is_active
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
