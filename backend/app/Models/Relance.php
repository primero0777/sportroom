<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSalle;
use Illuminate\Database\Eloquent\Model;

class Relance extends Model
{
    use BelongsToSalle;

    protected $fillable = ['salle_id', 'ticket_id', 'type', 'canal', 'envoye_par'];
}
