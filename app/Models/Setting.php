<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Parametre metier editable depuis le dashboard L5. */
class Setting extends Model
{
    protected $table = 'l5_settings';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
