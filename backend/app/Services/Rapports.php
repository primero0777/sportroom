<?php

namespace App\Services;

use App\Models\Cloture;
use App\Models\EntreeInvite;
use App\Models\Presence;
use App\Models\Salle;
use App\Models\Ticket;
use App\Models\Versement;
use Carbon\CarbonInterface;

/** Chiffres du jour et texte du résumé envoyé au gérant le soir */
class Rapports
{
    public function jour(Salle $salle, CarbonInterface $jour): array
    {
        $versements = Versement::withoutGlobalScopes()->where('salle_id', $salle->id)->where('statut', 'confirme')
            ->whereDate('confirme_le', $jour)->where('moyen', '!=', 'offert')
            ->whereHas('paiement', fn ($p) => $p->whereNull('annule_le'))->get();
        $presences = Presence::withoutGlobalScopes()->where('salle_id', $salle->id)->whereDate('scanne_le', $jour);

        return [
            'recettes' => $versements->sum('montant'),
            'par_moyen' => $versements->groupBy('moyen')->map->sum('montant'),
            'entrees' => (clone $presences)->where('resultat', '!=', 'refuse')->count(),
            'refus' => (clone $presences)->where('resultat', 'refuse')->count(),
            'alertes_acceptees' => (clone $presences)->where('resultat', 'accepte_manuellement')->count(),
            'invites' => EntreeInvite::withoutGlobalScopes()->where('salle_id', $salle->id)->whereDate('created_at', $jour)->count(),
            'ecarts' => Cloture::withoutGlobalScopes()->where('salle_id', $salle->id)->whereDate('jour', $jour)->sum('ecart'),
            'a_renouveler' => Ticket::withoutGlobalScopes()->where('salle_id', $salle->id)->where('annule', false)
                ->whereBetween('fin', [now(), now()->addDays(3)])
                ->whereHas('formule', fn ($f) => $f->whereIn('type', ['semaine', 'mois']))->count(),
        ];
    }

    public function texteResume(Salle $salle, CarbonInterface $jour): string
    {
        $j = $this->jour($salle, $jour);
        $f = fn ($n) => number_format($n, 0, ',', ' ').' F';
        $lignes = [
            "{$salle->nom}, résumé du {$jour->format('d/m/Y')}",
            "Recettes : {$f($j['recettes'])}",
            "Entrées : {$j['entrees']} (refus : {$j['refus']}, après alerte : {$j['alertes_acceptees']})",
            "Invités : {$j['invites']}",
            'Écart de caisse : '.($j['ecarts'] == 0 ? 'aucun' : $f($j['ecarts'])),
            "À renouveler sous 3 jours : {$j['a_renouveler']}",
        ];

        return implode("\n", $lignes);
    }
}
