<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSalle;
use Illuminate\Database\Eloquent\Model;

class Presence extends Model
{
    use BelongsToSalle;

    protected $fillable = ['salle_id', 'ticket_id', 'scanne_le', 'scanne_par', 'resultat', 'motif', 'hors_ligne', 'uuid_local'];

    protected $casts = ['scanne_le' => 'datetime', 'hors_ligne' => 'boolean'];

    public function ticket() { return $this->belongsTo(Ticket::class); }
    public function controleur() { return $this->belongsTo(User::class, 'scanne_par'); }
}
