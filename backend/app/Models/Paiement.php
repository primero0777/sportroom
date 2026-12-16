<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSalle;
use Illuminate\Database\Eloquent\Model;

class Paiement extends Model
{
    use BelongsToSalle;

    protected $fillable = ['salle_id', 'adherent_id', 'formule_id', 'prix', 'remise', 'montant', 'origine', 'vendu_par', 'annule_par', 'annule_le', 'motif_annulation'];

    protected $casts = ['annule_le' => 'datetime'];

    public function adherent() { return $this->belongsTo(Adherent::class); }
    public function formule() { return $this->belongsTo(Formule::class); }
    public function vendeur() { return $this->belongsTo(User::class, 'vendu_par'); }
    public function ticket() { return $this->hasOne(Ticket::class); }
    public function versements() { return $this->hasMany(Versement::class); }

    public function paye(): int
    {
        return (int) Versement::withoutGlobalScopes()->where('paiement_id', $this->id)->where('statut', 'confirme')->sum('montant');
    }

    public function solde(): int
    {
        return max(0, $this->montant - $this->paye());
    }
}
