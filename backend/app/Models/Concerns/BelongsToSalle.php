<?php

namespace App\Models\Concerns;

use App\Models\Salle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Isolation multi-salles : chaque requête est filtrée sur la salle de l'employé connecté,
 * et salle_id est rempli tout seul à la création.
 */
trait BelongsToSalle
{
    protected static function bootBelongsToSalle(): void
    {
        static::addGlobalScope('salle', function (Builder $q) {
            $user = Auth::user();
            if ($user && $user->role !== 'super_admin') {
                $q->where($q->getModel()->getTable().'.salle_id', $user->salle_id);
            }
        });

        static::creating(function ($model) {
            if (! $model->salle_id && Auth::user()) {
                $model->salle_id = Auth::user()->salle_id;
            }
        });
    }

    public function salle()
    {
        return $this->belongsTo(Salle::class);
    }
}
