<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Slot de publication L5 (scheduling propre, decouple du planning L4). */
class PublicationSlot extends Model
{
    protected $table = 'l5_publication_slots';

    protected $guarded = [];
}
