<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Vue d'une landing page publique (attribution "profile", jamais post). */
class LandingView extends Model
{
    protected $table = 'l5_landing_views';

    public $timestamps = false;

    protected $guarded = [];
}
