<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Salle extends Model
{
    protected $fillable = [
        'nom', 'slug', 'adresse', 'telephone', 'whatsapp_gerant', 'statut_saas', 'saas_fin', 'prix_saas_mensuel',
        'delai_alerte_minutes', 'remise_max_pourcent', 'paiement_partiel', 'delai_solde_jours',
        'parrainage_actif', 'resume_soir', 'relances_auto',
    ];

    protected $casts = [
        'saas_fin' => 'date', 'paiement_partiel' => 'boolean', 'parrainage_actif' => 'boolean',
        'resume_soir' => 'boolean', 'relances_auto' => 'boolean',
    ];

    public function employes() { return $this->hasMany(User::class); }
    public function adherents() { return $this->hasMany(Adherent::class); }
    public function formules() { return $this->hasMany(Formule::class); }
    public function abonnements() { return $this->hasMany(AbonnementSaas::class); }

    public function estActive(): bool
    {
        return $this->statut_saas !== 'suspendu' && (! $this->saas_fin || $this->saas_fin->copy()->endOfDay()->isFuture());
    }
}
