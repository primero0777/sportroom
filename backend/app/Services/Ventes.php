<?php

namespace App\Services;

use App\Models\Adherent;
use App\Models\Formule;
use App\Models\Journal;
use App\Models\Paiement;
use App\Models\Salle;
use App\Models\Ticket;
use App\Models\Versement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Toute la logique d'argent : vente, versements, confirmation Mobile Money,
 * création du ticket et bonus de parrainage.
 * Règle d'or : pas de ticket sans versement confirmé.
 */
class Ventes
{
    public function __construct(private PayGate $paygate) {}

    /**
     * @param array{moyen:string,montant_verse:int,remise:int,telephone_paiement:?string,origine:string} $o
     */
    public function vendre(Adherent $adherent, Formule $formule, array $o, ?int $vendeurId): array
    {
        return DB::transaction(function () use ($adherent, $formule, $o, $vendeurId) {
            $montant = max(0, $formule->prix - $o['remise']);
            $paiement = Paiement::create([
                'salle_id' => $adherent->salle_id,
                'adherent_id' => $adherent->id,
                'formule_id' => $formule->id,
                'prix' => $formule->prix,
                'remise' => $o['remise'],
                'montant' => $montant,
                'origine' => $o['origine'],
                'vendu_par' => $vendeurId,
            ]);
            $versement = $this->ajouterVersement($paiement, min($o['montant_verse'], $montant), $o['moyen'], $o['telephone_paiement'] ?? null, $vendeurId);

            return [$paiement->fresh(), $versement];
        });
    }

    public function ajouterVersement(Paiement $p, int $montant, string $moyen, ?string $tel, ?int $userId): Versement
    {
        $mobile = in_array($moyen, ['flooz', 'tmoney'], true);
        $v = Versement::create([
            'salle_id' => $p->salle_id,
            'paiement_id' => $p->id,
            'montant' => $montant,
            'moyen' => $moyen,
            'statut' => $mobile ? 'en_attente' : 'confirme',
            'encaisse_par' => $userId,
            'telephone_paiement' => $tel ? preg_replace('/\D/', '', $tel) : null,
            'identifier' => $mobile ? 'SAL'.$p->salle_id.'-'.strtoupper(Str::random(10)) : null,
            'confirme_le' => $mobile ? null : now(),
        ]);

        if ($mobile) {
            $r = $this->paygate->demander($v, $p->formule->nom.' - '.$p->adherent->nom);
            if (! $r['ok']) {
                $v->update(['statut' => 'echoue']);
                abort(response()->json(['message' => $r['message']], 422));
            }
        } else {
            $this->apresConfirmation($v);
        }

        return $v->fresh();
    }

    /** Appelée par le polling de la caisse, la page du client ou le callback PayGate */
    public function actualiser(Versement $v): Versement
    {
        if ($v->statut !== 'en_attente') {
            return $v;
        }
        $statut = $this->paygate->verifier($v);
        if ($statut === 'en_attente') {
            return $v;
        }

        DB::transaction(function () use ($v, $statut) {
            $v = Versement::withoutGlobalScopes()->lockForUpdate()->find($v->id);
            if ($v->statut !== 'en_attente') {
                return;
            }
            $v->update(['statut' => $statut, 'confirme_le' => $statut === 'confirme' ? now() : null]);
            if ($statut === 'confirme') {
                Journal::trace('mobile_money', "{$v->montant} F reçus par ".strtoupper($v->moyen)." ({$v->payment_reference})", $v->salle_id);
                $this->apresConfirmation($v);
            }
        });

        return $v->fresh();
    }

    /** Crée le ticket au premier versement confirmé, ou met à jour le solde */
    private function apresConfirmation(Versement $v): void
    {
        $p = Paiement::withoutGlobalScopes()->with('formule', 'adherent', 'ticket')->find($v->paiement_id);
        $salle = Salle::find($p->salle_id);

        if (! $p->ticket) {
            $this->creerTicket($p, $salle);
            if ($p->origine !== 'parrainage' && $p->montant > 0) {
                $this->bonusParrainage($p->adherent, $salle);
            }
        } elseif ($p->solde() <= 0) {
            $p->ticket->update(['solde_limite' => null]);
        }
    }

    private function creerTicket(Paiement $p, Salle $salle): Ticket
    {
        $f = $p->formule;
        $now = now();
        // un renouvellement avant la fin s'ajoute à la suite de l'abonnement en cours
        $enCours = Ticket::withoutGlobalScopes()->where('adherent_id', $p->adherent_id)->where('annule', false)
            ->whereHas('formule', fn ($q) => $q->where('type', $f->type))->where('fin', '>', $now)->latest('fin')->first();
        $depart = in_array($f->type, ['semaine', 'mois'], true) && $enCours ? $enCours->fin->copy() : $now->copy();

        [$debut, $fin] = match ($f->type) {
            'seance' => $p->origine === 'parrainage' ? [$now, $now->copy()->addDays(30)] : [$now, $now->copy()->endOfDay()],
            'cours' => [$f->cours_debut->copy()->startOfDay(), $f->cours_debut->copy()->endOfDay()],
            default => [$depart, $depart->copy()->addDays($f->duree_jours)],
        };

        return Ticket::create([
            'salle_id' => $p->salle_id,
            'paiement_id' => $p->id,
            'adherent_id' => $p->adherent_id,
            'formule_id' => $f->id,
            'code' => Ticket::nouveauCode($p->salle_id),
            'secret' => Str::random(32),
            'debut' => $debut,
            'fin' => $fin,
            'solde_limite' => $p->solde() > 0 ? $now->copy()->addDays($salle->delai_solde_jours)->endOfDay() : null,
            'seances_restantes' => $f->type === 'carnet' ? $f->nb_seances : null,
        ]);
    }

    /** « Amène un ami, gagne une séance » : au premier achat du filleul */
    private function bonusParrainage(Adherent $filleul, Salle $salle): void
    {
        if (! $salle->parrainage_actif || ! $filleul->parrain_id || $filleul->bonus_parrainage_donne) {
            return;
        }
        $seance = Formule::withoutGlobalScopes()->where('salle_id', $salle->id)->where('type', 'seance')->where('active', true)->first();
        $parrain = Adherent::withoutGlobalScopes()->find($filleul->parrain_id);
        if (! $seance || ! $parrain) {
            return;
        }
        $filleul->update(['bonus_parrainage_donne' => true]);
        $this->vendre($parrain, $seance, ['moyen' => 'offert', 'montant_verse' => 0, 'remise' => $seance->prix, 'origine' => 'parrainage'], null);
        Journal::trace('parrainage', "Séance offerte à {$parrain->nom} (parrain de {$filleul->nom})", $salle->id);
    }
}
