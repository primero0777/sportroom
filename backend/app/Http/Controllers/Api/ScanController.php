<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EntreeInvite;
use App\Models\Journal;
use App\Models\Presence;
use App\Models\Ticket;
use App\Services\QrDynamique;
use App\Services\TicketChecker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScanController extends Controller
{
    public function __construct(private TicketChecker $checker) {}

    /** Accepte un code court (6 caractères) ou le contenu d'un QR dynamique */
    public function scan(Request $request)
    {
        $user = $request->user();
        $lu = QrDynamique::lire((string) $request->input('code'));
        if (! $lu) {
            return ['statut' => 'bad', 'message' => 'Code illisible', 'ticket' => null];
        }

        return DB::transaction(function () use ($lu, $user) {
            $ticket = Ticket::with('adherent', 'formule', 'paiement')->where('code', $lu['code'])->lockForUpdate()->first();
            if (! $ticket) {
                Journal::trace('scan_inconnu', "Code inconnu : {$lu['code']}");

                return ['statut' => 'bad', 'message' => 'Code inconnu', 'ticket' => null];
            }
            if (! QrDynamique::valide($lu, $ticket->secret)) {
                $this->enregistrer($ticket, 'refuse', $user->id, 'QR périmé (capture d\'écran ?)');

                return ['statut' => 'bad', 'message' => 'QR périmé : probablement une capture d\'écran', 'ticket' => $this->vue($ticket)];
            }

            $verdict = $this->verifier($ticket, $user->salle->delai_alerte_minutes);
            if (TicketChecker::accepteDoffice($verdict['statut'])) {
                $this->enregistrer($ticket, 'accepte', $user->id);
            } elseif ($verdict['statut'] === 'bad') {
                $this->enregistrer($ticket, 'refuse', $user->id, $verdict['message']);
            }

            return $verdict + ['ticket' => $this->vue($ticket->fresh(['adherent', 'formule', 'paiement']))];
        });
    }

    public function decision(Request $request, Ticket $ticket)
    {
        $accepter = $request->boolean('accepter');
        $this->enregistrer($ticket, $accepter ? 'accepte_manuellement' : 'refuse', $request->user()->id, 'Scans rapprochés');

        return ['ok' => true];
    }

    /** Entrée gratuite tracée (famille, ami du coach, séance d'essai) */
    public function invite(Request $request)
    {
        $data = $request->validate(['nom' => 'required|string|max:80', 'motif' => 'required|string|max:120']);
        $e = EntreeInvite::create($data + ['autorise_par' => $request->user()->id]);
        Journal::trace('invite', "Invité : {$e->nom} ({$e->motif})");

        return response()->json($e, 201);
    }

    /** Ce que le téléphone du contrôleur garde pour scanner hors ligne (secrets compris, pour le QR dynamique) */
    public function cache(Request $request)
    {
        $tickets = Ticket::with(['adherent:id,nom,photo_path', 'formule:id,nom,type,une_entree_par_jour', 'paiement',
            'presences' => fn ($p) => $p->whereIn('resultat', ['accepte', 'accepte_manuellement'])->where('scanne_le', '>=', now()->subDay())])
            ->where('annule', false)->where('fin', '>', now())->get();

        return [
            'genere_le' => now(),
            'delai_alerte_minutes' => $request->user()->salle->delai_alerte_minutes,
            'tickets' => $tickets->map(fn ($t) => [
                'id' => $t->id, 'code' => $t->code, 'secret' => $t->secret,
                'debut' => $t->debut, 'fin' => $t->fin,
                'seances_restantes' => $t->seances_restantes,
                'solde' => $t->solde(), 'solde_limite' => $t->solde_limite,
                'formule' => $t->formule,
                'adherent' => ['nom' => $t->adherent->nom, 'photo_url' => $t->adherent->photo_url],
                'entrees' => $t->presences->pluck('scanne_le'),
            ]),
        ];
    }

    public function sync(Request $request)
    {
        $data = $request->validate([
            'presences' => 'required|array|max:500',
            'presences.*.uuid' => 'required|uuid',
            'presences.*.code' => 'required|string',
            'presences.*.scanne_le' => 'required|date',
            'presences.*.resultat' => 'required|in:accepte,accepte_manuellement,refuse',
        ]);
        $faits = 0;
        foreach ($data['presences'] as $p) {
            if (Presence::where('uuid_local', $p['uuid'])->exists()) {
                continue;
            }
            $ticket = Ticket::with('adherent', 'formule')->where('code', strtoupper($p['code']))->first();
            if (! $ticket) {
                continue;
            }
            DB::transaction(fn () => $this->enregistrer($ticket, $p['resultat'], $request->user()->id, null, $p['scanne_le'], $p['uuid']));
            $faits++;
        }

        return ['synchronises' => $faits];
    }

    private function vue(Ticket $t): array
    {
        return [
            'id' => $t->id, 'code' => $t->code, 'fin' => $t->fin, 'seances_restantes' => $t->seances_restantes,
            'solde' => $t->solde(), 'formule' => $t->formule,
            'adherent' => ['id' => $t->adherent->id, 'nom' => $t->adherent->nom, 'photo_url' => $t->adherent->photo_url],
        ];
    }

    private function verifier(Ticket $ticket, int $delai): array
    {
        $entrees = $ticket->presences()->whereIn('resultat', ['accepte', 'accepte_manuellement'])->pluck('scanne_le')->all();

        return $this->checker->verifier(
            $ticket->formule->type, $ticket->fin, $ticket->seances_restantes, $ticket->formule->une_entree_par_jour,
            $entrees, now(), $delai, $ticket->annule, $ticket->debut, $ticket->solde(), $ticket->solde_limite,
        );
    }

    private function enregistrer(Ticket $ticket, string $resultat, int $userId, ?string $motif = null, $quand = null, ?string $uuid = null): void
    {
        Presence::create([
            'salle_id' => $ticket->salle_id, 'ticket_id' => $ticket->id, 'scanne_le' => $quand ?? now(),
            'scanne_par' => $userId, 'resultat' => $resultat, 'motif' => $motif,
            'hors_ligne' => $uuid !== null, 'uuid_local' => $uuid,
        ]);
        if ($resultat !== 'refuse' && $ticket->formule->type === 'carnet' && $ticket->seances_restantes > 0) {
            $ticket->decrement('seances_restantes');
        }
        $libelle = ['accepte' => 'Entrée', 'accepte_manuellement' => 'Entrée après alerte', 'refuse' => 'Refus'][$resultat];
        Journal::trace('scan', "{$libelle} : {$ticket->adherent->nom} ({$ticket->formule->nom})".($motif ? ", {$motif}" : ''));
    }
}
