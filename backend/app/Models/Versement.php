<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSalle;
use Illuminate\Database\Eloquent\Model;

class Versement extends Model
{
    use BelongsToSalle;

    protected $fillable = ['salle_id', 'paiement_id', 'montant', 'moyen', 'statut', 'encaisse_par', 'telephone_paiement', 'identifier', 'tx_reference', 'payment_reference', 'confirme_le'];

    protected $casts = ['confirme_le' => 'datetime'];

    public function paiement() { return $this->belongsTo(Paiement::class); }
    public function caissier() { return $this->belongsTo(User::class, 'encaisse_par'); }
}
