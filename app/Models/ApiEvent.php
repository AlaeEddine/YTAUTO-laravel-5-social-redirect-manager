<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Journal des evenements OAuth/connecteurs (hors publications). */
class ApiEvent extends Model
{
    protected $table = 'l5_api_events';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
