<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSalle;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    use BelongsToSalle;

    protected $fillable = ['salle_id', 'paiement_id', 'adherent_id', 'formule_id', 'code', 'secret', 'debut', 'fin', 'solde_limite', 'seances_restantes', 'jours_geles', 'annule'];

    protected $casts = ['debut' => 'datetime', 'fin' => 'datetime', 'solde_limite' => 'datetime', 'annule' => 'boolean'];

    protected $hidden = ['secret'];

    public function adherent() { return $this->belongsTo(Adherent::class); }
    public function formule() { return $this->belongsTo(Formule::class); }
    public function paiement() { return $this->belongsTo(Paiement::class); }
    public function presences() { return $this->hasMany(Presence::class)->orderBy('scanne_le'); }

    public function solde(): int
    {
        return $this->paiement ? $this->paiement->solde() : 0;
    }

    /** Code court lisible : pas de 0/O ni de 1/I */
    public static function nouveauCode(int $salleId): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (static::withoutGlobalScopes()->where('salle_id', $salleId)->where('code', $code)->exists());

        return $code;
    }
}
