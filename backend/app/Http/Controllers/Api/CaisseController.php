<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Adherent;
use App\Models\Formule;
use App\Models\Journal;
use App\Models\Paiement;
use App\Models\Ticket;
use App\Models\Versement;
use App\Services\Ventes;
use App\Services\WhatsApp;
use Illuminate\Http\Request;

class CaisseController extends Controller
{
    public function __construct(private Ventes $ventes) {}

    /**
     * Vente d'une formule. Espèces : ticket immédiat. Flooz / T-Money : demande envoyée
     * au téléphone du client, la caisse interroge ensuite /versements/{id}.
     * Paiement en deux fois : montant_verse inférieur au prix (si la salle l'autorise).
     */
    public function encaisser(Request $request)
    {
        $user = $request->user();
        $salle = $user->salle;
        $data = $request->validate([
            'adherent_id' => 'required|integer',
            'formule_id' => 'required|integer',
            'moyen' => 'required|in:especes,flooz,tmoney',
            'remise' => 'nullable|integer|min:0',
            'montant_verse' => 'nullable|integer|min:1',
            'telephone_paiement' => 'nullable|required_if:moyen,flooz,tmoney|string|max:20',
        ]);
        $adherent = Adherent::findOrFail($data['adherent_id']);
        $formule = Formule::where('active', true)->findOrFail($data['formule_id']);
        $remise = (int) ($data['remise'] ?? 0);
        $montant = $formule->prix - $remise;
        $verse = (int) ($data['montant_verse'] ?? $montant);

        if ($adherent->statut !== 'valide') {
            return response()->json(['message' => 'Validez d\'abord la photo de l\'adhérent.'], 422);
        }
        if ($remise > $formule->prix) {
            return response()->json(['message' => 'Remise supérieure au prix.'], 422);
        }
        if ($user->role === 'caissier' && $remise > $formule->prix * $salle->remise_max_pourcent / 100) {
            return response()->json(['message' => "Remise limitée à {$salle->remise_max_pourcent} % pour la caisse. Demandez au gérant."], 422);
        }
        if ($verse < $montant && ! $salle->paiement_partiel) {
            return response()->json(['message' => 'Le paiement en plusieurs fois n\'est pas autorisé dans cette salle.'], 422);
        }

        [$paiement, $versement] = $this->ventes->vendre($adherent, $formule, [
            'moyen' => $data['moyen'], 'montant_verse' => $verse, 'remise' => $remise,
            'telephone_paiement' => $data['telephone_paiement'] ?? null, 'origine' => 'caisse',
        ], $user->id);

        Journal::trace('vente', "{$formule->nom} à {$adherent->nom} : {$paiement->montant} F".($remise ? " (remise {$remise} F)" : '')
            .", versé {$versement->montant} F en {$data['moyen']}".($versement->statut === 'en_attente' ? ' (en attente)' : ''));

        return response()->json($this->etat($versement), 201);
    }

    /** Solde d'un paiement en deux fois */
    public function verser(Request $request, Paiement $paiement)
    {
        $data = $request->validate([
            'montant' => 'required|integer|min:1',
            'moyen' => 'required|in:especes,flooz,tmoney',
            'telephone_paiement' => 'nullable|required_if:moyen,flooz,tmoney|string|max:20',
        ]);
        $solde = $paiement->solde();
        if ($solde <= 0) {
            return response()->json(['message' => 'Ce paiement est déjà soldé.'], 422);
        }
        $v = $this->ventes->ajouterVersement($paiement, min($data['montant'], $solde), $data['moyen'], $data['telephone_paiement'] ?? null, $request->user()->id);
        Journal::trace('versement', "Versement {$v->montant} F ({$data['moyen']}) : {$paiement->adherent->nom}");

        return $this->etat($v);
    }

    /** La caisse interroge ce point toutes les 3 secondes pendant un paiement Mobile Money */
    public function versement(Versement $versement)
    {
        return $this->etat($this->ventes->actualiser($versement));
    }

    public function jour(Request $request)
    {
        $versements = Versement::with('paiement.adherent:id,nom', 'paiement.formule:id,nom')
            ->where('encaisse_par', $request->user()->id)->where('statut', 'confirme')
            ->whereDate('confirme_le', today())->where('moyen', '!=', 'offert')
            ->whereHas('paiement', fn ($p) => $p->whereNull('annule_le'))->latest()->get();

        return [
            'versements' => $versements,
            'especes' => $versements->where('moyen', 'especes')->sum('montant'),
            'total' => $versements->sum('montant'),
        ];
    }

    private function etat(Versement $v): array
    {
        $p = Paiement::with('adherent', 'formule')->find($v->paiement_id);
        $ticket = Ticket::with('adherent', 'formule')->where('paiement_id', $p->id)->first();
        $r = ['versement' => $v, 'paiement' => $p, 'solde' => $p->solde(), 'ticket' => null];
        if ($ticket) {
            $ticket->makeVisible('secret');
            $nom = request()->user()?->salle?->nom ?? '';
            $lien = rtrim(config('salle.frontend_url'), '/').'/t/'.$p->adherent->acces_token;
            $prenom = explode(' ', $p->adherent->nom)[0];
            $texte = "Bonjour {$prenom}, votre ticket {$ticket->formule->nom} est actif jusqu'au {$ticket->fin->format('d/m/Y')}. "
                ."Code d'entrée : {$ticket->code}. Votre ticket : {$lien}"
                .($r['solde'] > 0 ? ". Reste à payer : {$r['solde']} F." : '.')." {$nom}";
            $r['ticket'] = $ticket;
            $r['whatsapp'] = ['texte' => $texte, 'lien' => WhatsApp::lien($p->adherent->telephone, $texte)];
            $r['lien_client'] = $lien;
        }

        return $r;
    }
}
