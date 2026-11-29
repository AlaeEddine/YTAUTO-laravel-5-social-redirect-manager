<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Journal d'evenements de publication (requete/reponse expurgees).
 */
class PostEvent extends Model
{
    public const EVENT_REQUEST = 'api_request';
    public const EVENT_RESPONSE = 'api_response';
    public const EVENT_RETRY = 'retry';
    public const EVENT_ERROR = 'error';
    public const EVENT_VERIFY = 'verify';

    protected $table = 'l5_post_events';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class);
    }
}
