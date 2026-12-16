<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AbonnementSaas extends Model
{
    protected $table = 'abonnements_saas';

    protected $fillable = ['salle_id', 'mois', 'montant', 'moyen', 'enregistre_par'];
}
