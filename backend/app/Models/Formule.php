<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSalle;
use Illuminate\Database\Eloquent\Model;

class Formule extends Model
{
    use BelongsToSalle;

    protected $fillable = ['salle_id', 'nom', 'type', 'prix', 'duree_jours', 'nb_seances', 'une_entree_par_jour', 'cours_debut', 'active'];

    protected $casts = ['une_entree_par_jour' => 'boolean', 'active' => 'boolean', 'cours_debut' => 'datetime'];
}
