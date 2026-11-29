<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Etat cle/valeur de L5 (curseurs de polling, verrous, compteurs). */
class StateEntry extends Model
{
    protected $table = 'l5_state';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['updated_at' => 'datetime'];
    }
}
