<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Registre L5 des publications YouTube detectees chez L4.
 * Reference vers l4_uploads.id : la source de verite reste L4.
 */
class Video extends Model
{
    protected $table = 'l5_videos';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function isDestinationReady(): bool
    {
        return $this->resolution_status === 'resolved'
            && ! empty($this->youtube_url)
            && ! empty($this->youtube_video_id);
    }
}
