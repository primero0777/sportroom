<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Adherent;
use App\Models\Formule;
use App\Models\Journal;
use App\Models\Salle;
use App\Models\Ticket;
use App\Models\Versement;
use App\Services\Ventes;
use Illuminate\Http\Request;

/**
 * Lien personnel de l'adhérent (envoyé par WhatsApp) : son QR dynamique,
 * ses dates, son solde, et le renouvellement par Flooz / T-Money sans passer en caisse.
 */
class EspaceClientController extends Controller
{
    public function __construct(private Ventes $ventes) {}

    public function show(string $token)
    {
        $a = $this->adherent($token);
        $salle = Salle::find($a->salle_id);
        $tickets = Ticket::withoutGlobalScopes()->with('formule', 'paiement')->where('adherent_id', $a->id)
            ->where('annule', false)->where('fin', '>', now())->orderBy('fin')->get();

        return [
            'salle' => ['nom' => $salle->nom, 'adresse' => $salle->adresse],
            'adherent' => ['nom' => $a->nom, 'photo_url' => $a->photo_url, 'statut' => $a->statut, 'telephone' => $a->telephone],
            'tickets' => $tickets->map(fn ($t) => [
                'code' => $t->code, 'secret' => $t->secret, 'fin' => $t->fin, 'debut' => $t->debut,
                'formule' => $t->formule->only('nom', 'type'), 'seances_restantes' => $t->seances_restantes,
                'solde' => $t->solde(), 'solde_limite' => $t->solde_limite,
            ]),
            'formules' => Formule::withoutGlobalScopes()->where('salle_id', $a->salle_id)->where('active', true)
                ->where('type', '!=', 'cours')->orderBy('prix')->get(['id', 'nom', 'type', 'prix']),
        ];
    }

    public function renouveler(Request $request, string $token)
    {
        $a = $this->adherent($token);
        $data = $request->validate([
            'formule_id' => 'required|integer',
            'moyen' => 'required|in:flooz,tmoney',
            'telephone_paiement' => 'required|string|max:20',
        ]);
        if ($a->statut !== 'valide') {
            return response()->json(['message' => 'Passez d\'abord une fois à la caisse pour valider votre photo.'], 422);
        }
        $formule = Formule::withoutGlobalScopes()->where('salle_id', $a->salle_id)->where('active', true)->findOrFail($data['formule_id']);
        [$paiement, $versement] = $this->ventes->vendre($a, $formule, [
            'moyen' => $data['moyen'], 'montant_verse' => $formule->prix, 'remise' => 0,
            'telephone_paiement' => $data['telephone_paiement'], 'origine' => 'client',
        ], null);
        Journal::trace('vente_client', "Renouvellement en ligne : {$a->nom}, {$formule->nom}", $a->salle_id);

        return response()->json(['versement_id' => $versement->id, 'statut' => $versement->statut], 201);
    }

    public function versement(string $token, int $id)
    {
        $a = $this->adherent($token);
        $v = Versement::withoutGlobalScopes()->whereHas('paiement', fn ($p) => $p->withoutGlobalScopes()->where('adherent_id', $a->id))->findOrFail($id);

        return ['statut' => $this->ventes->actualiser($v)->statut];
    }

    private function adherent(string $token): Adherent
    {
        return Adherent::withoutGlobalScopes()->where('acces_token', $token)->firstOrFail();
    }
}
