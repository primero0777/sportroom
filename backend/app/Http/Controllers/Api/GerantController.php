<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Adherent;
use App\Models\Cloture;
use App\Models\EntreeInvite;
use App\Models\Journal;
use App\Models\Paiement;
use App\Models\Presence;
use App\Models\Relance;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Versement;
use App\Services\Rapports;
use App\Services\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GerantController extends Controller
{
    public function tableau(Request $request, Rapports $rapports)
    {
        $salle = $request->user()->salle;
        $jour = $request->date('jour') ?? today();

        $especes = Versement::with('caissier:id,name')->where('statut', 'confirme')->where('moyen', 'especes')
            ->whereDate('confirme_le', $jour)->whereNotNull('encaisse_par')
            ->whereHas('paiement', fn ($p) => $p->whereNull('annule_le'))->get()->groupBy('encaisse_par');

        return $rapports->jour($salle, $jour) + [
            'jour' => $jour->toDateString(),
            'adherents' => Adherent::count(),
            'en_attente' => Adherent::where('statut', 'en_attente')->count(),
            'soldes_dus' => Paiement::whereNull('annule_le')->whereHas('ticket', fn ($t) => $t->whereNotNull('solde_limite'))
                ->with('adherent:id,nom,telephone', 'ticket:id,paiement_id,solde_limite')->get()
                ->map(fn ($p) => ['paiement_id' => $p->id, 'adherent' => $p->adherent, 'solde' => $p->solde(), 'limite' => $p->ticket->solde_limite])
                ->filter(fn ($x) => $x['solde'] > 0)->values(),
            'caisse' => $especes->map(fn ($vs) => [
                'employe_id' => $vs->first()->encaisse_par,
                'nom' => $vs->first()->caissier->name,
                'especes_attendues' => $vs->sum('montant'),
                'cloture' => Cloture::where('employe_id', $vs->first()->encaisse_par)->whereDate('jour', $jour)->first(),
            ])->values(),
            'resume' => $this->resumeData($salle, $rapports),
        ];
    }

    public function journal(Request $request)
    {
        $jour = $request->date('jour') ?? today();

        return Journal::with('user:id,name,role')->whereDate('created_at', $jour)->latest('created_at')->limit(400)->get();
    }

    public function cloture(Request $request)
    {
        $data = $request->validate(['employe_id' => 'required|integer', 'montant_declare' => 'required|integer|min:0']);
        $attendu = (int) Versement::where('encaisse_par', $data['employe_id'])->where('moyen', 'especes')->where('statut', 'confirme')
            ->whereDate('confirme_le', today())->whereHas('paiement', fn ($p) => $p->whereNull('annule_le'))->sum('montant');

        $cloture = Cloture::updateOrCreate(
            ['salle_id' => $request->user()->salle_id, 'employe_id' => $data['employe_id'], 'jour' => today()],
            ['montant_attendu' => $attendu, 'montant_declare' => $data['montant_declare'],
                'ecart' => $data['montant_declare'] - $attendu, 'cloture_par' => $request->user()->id],
        );
        Journal::trace('cloture', "Clôture : attendu {$attendu} F, compté {$data['montant_declare']} F, écart {$cloture->ecart} F");

        return $cloture;
    }

    public function paiements(Request $request)
    {
        $jour = $request->date('jour') ?? today();

        return Paiement::with('adherent:id,nom', 'formule:id,nom', 'vendeur:id,name', 'versements')
            ->whereDate('created_at', $jour)->latest()->get()->each(fn ($p) => $p->setAttribute('solde', $p->solde()));
    }

    /** Seul le gérant annule ou rembourse : le ticket lié devient invalide */
    public function annuler(Request $request, Paiement $paiement)
    {
        $data = $request->validate(['motif' => 'required|string|max:200']);
        $paiement->update(['annule_par' => $request->user()->id, 'annule_le' => now(), 'motif_annulation' => $data['motif']]);
        $paiement->ticket?->update(['annule' => true]);
        Journal::trace('annulation', "Vente annulée ({$paiement->montant} F, {$paiement->adherent->nom}) : {$data['motif']}");

        return $paiement;
    }

    /** Gel (maladie, voyage) : les jours sont ajoutés à la fin */
    public function geler(Request $request, Ticket $ticket)
    {
        $data = $request->validate(['jours' => 'required|integer|min:1|max:60', 'motif' => 'nullable|string|max:120']);
        $ticket->update(['fin' => $ticket->fin->copy()->addDays($data['jours']), 'jours_geles' => $ticket->jours_geles + $data['jours']]);
        Journal::trace('gel', "Gel de {$data['jours']} jours : {$ticket->adherent->nom}".(! empty($data['motif']) ? " ({$data['motif']})" : ''));

        return $ticket;
    }

    /** Prolonger le délai pour finir de payer */
    public function delaiSolde(Request $request, Ticket $ticket)
    {
        $data = $request->validate(['jours' => 'required|integer|min:1|max:30']);
        $ticket->update(['solde_limite' => ($ticket->solde_limite ?? now())->copy()->addDays($data['jours'])]);
        Journal::trace('solde', "Délai de paiement prolongé de {$data['jours']} jours : {$ticket->adherent->nom}");

        return $ticket;
    }

    public function invites(Request $request)
    {
        $jour = $request->date('jour') ?? today();

        return EntreeInvite::with('employe:id,name')->whereDate('created_at', '>=', $jour->copy()->subDays(30))->latest()->limit(200)->get();
    }

    /** Fréquentation sur N jours : heures de pointe, jours, inactifs, renouvellement */
    public function stats(Request $request)
    {
        $jours = min(90, max(7, (int) $request->query('jours', 30)));
        $depuis = now()->subDays($jours)->startOfDay();
        $p = Presence::where('resultat', '!=', 'refuse')->where('scanne_le', '>=', $depuis)->get(['scanne_le', 'ticket_id']);

        $parHeure = array_fill(0, 24, 0);
        $parJour = array_fill(0, 7, 0);
        foreach ($p as $x) {
            $parHeure[(int) $x->scanne_le->format('G')]++;
            $parJour[(int) $x->scanne_le->format('N') - 1]++;
        }

        $recettes = Versement::where('statut', 'confirme')->where('moyen', '!=', 'offert')->where('confirme_le', '>=', $depuis)
            ->whereHas('paiement', fn ($q) => $q->whereNull('annule_le'))
            ->selectRaw('DATE(confirme_le) as jour, SUM(montant) as total')->groupBy('jour')->orderBy('jour')->pluck('total', 'jour');

        // abonnés avec un ticket actif mais aucune entrée depuis 10 jours
        $actifs = Ticket::with('adherent:id,nom,telephone', 'formule:id,nom')->where('annule', false)->where('fin', '>', now())
            ->whereHas('formule', fn ($f) => $f->whereIn('type', ['semaine', 'mois', 'carnet']))->get();
        $vus = Presence::where('scanne_le', '>=', now()->subDays(10))->where('resultat', '!=', 'refuse')->pluck('ticket_id')->unique()->flip();
        $inactifs = $actifs->filter(fn ($t) => ! isset($vus[$t->id]) && $t->debut->lt(now()->subDays(10)))->values()
            ->map(fn ($t) => ['adherent' => $t->adherent, 'formule' => $t->formule->nom, 'fin' => $t->fin,
                'lien' => WhatsApp::lien($t->adherent->telephone, 'Bonjour '.explode(' ', $t->adherent->nom)[0].', on ne vous a pas vu depuis quelques jours. Tout va bien ? On vous attend à la salle !')]);

        // taux de renouvellement : abonnements finis sur la période, suivis d'un nouvel achat sous 7 jours
        $finis = Ticket::where('annule', false)->whereBetween('fin', [$depuis, now()->subDays(7)])
            ->whereHas('formule', fn ($f) => $f->whereIn('type', ['semaine', 'mois']))->get(['id', 'adherent_id', 'fin']);
        $renouveles = $finis->filter(fn ($t) => Paiement::where('adherent_id', $t->adherent_id)->whereNull('annule_le')
            ->whereBetween('created_at', [$t->fin->copy()->subDays(5), $t->fin->copy()->addDays(7)])->exists())->count();

        return [
            'jours' => $jours,
            'entrees' => $p->count(),
            'par_heure' => $parHeure,
            'par_jour' => $parJour,
            'recettes' => $recettes,
            'inactifs' => $inactifs,
            'renouvellement' => ['finis' => $finis->count(), 'renouveles' => $renouveles],
            'nouveaux' => Adherent::where('created_at', '>=', $depuis)->count(),
            'parrainages' => Adherent::whereNotNull('parrain_id')->where('created_at', '>=', $depuis)->count(),
        ];
    }

    /** Abonnés à relancer : fin dans 2 jours, ou fini depuis moins de 5 jours sans renouvellement */
    public function relances()
    {
        $tickets = Ticket::with('adherent:id,nom,telephone', 'formule:id,nom,type')->where('annule', false)
            ->whereHas('formule', fn ($f) => $f->whereIn('type', ['semaine', 'mois']))
            ->whereBetween('fin', [now()->subDays(5), now()->addDays(2)])->orderBy('fin')->get();
        $deja = Relance::whereIn('ticket_id', $tickets->pluck('id'))->get()->groupBy('ticket_id');

        return $tickets->filter(fn ($t) => ! Ticket::where('adherent_id', $t->adherent_id)->where('id', '!=', $t->id)
            ->where('annule', false)->where('fin', '>', $t->fin)->exists())->values()
            ->map(function ($t) use ($deja) {
                $type = $t->fin->isFuture() ? 'avant_fin' : 'apres_fin';
                $texte = self::texteRelance($t, $type);

                return ['ticket_id' => $t->id, 'adherent' => $t->adherent, 'formule' => $t->formule->nom, 'fin' => $t->fin,
                    'type' => $type, 'deja_relance' => isset($deja[$t->id]) && $deja[$t->id]->contains('type', $type),
                    'texte' => $texte, 'lien' => WhatsApp::lien($t->adherent->telephone, $texte)];
            });
    }

    public function marquerRelance(Request $request, Ticket $ticket)
    {
        $type = $ticket->fin->isFuture() ? 'avant_fin' : 'apres_fin';
        Relance::firstOrCreate(['ticket_id' => $ticket->id, 'type' => $type], ['canal' => 'manuel', 'envoye_par' => $request->user()->id]);

        return ['ok' => true];
    }

    public static function texteRelance(Ticket $t, string $type): string
    {
        $prenom = explode(' ', $t->adherent->nom)[0];

        return $type === 'avant_fin'
            ? "Bonjour {$prenom}, votre abonnement {$t->formule->nom} se termine le {$t->fin->format('d/m')}. Pensez à renouveler pour ne pas vous arrêter !"
            : "Bonjour {$prenom}, votre abonnement {$t->formule->nom} est terminé depuis le {$t->fin->format('d/m')}. On vous attend pour reprendre !";
    }

    public function reglages(Request $request)
    {
        $salle = $request->user()->salle;
        if ($request->isMethod('get')) {
            return $salle;
        }
        $salle->update($request->validate([
            'nom' => 'sometimes|string|max:120',
            'adresse' => 'nullable|string|max:200',
            'whatsapp_gerant' => 'nullable|string|max:20',
            'delai_alerte_minutes' => 'sometimes|integer|min:5|max:720',
            'remise_max_pourcent' => 'sometimes|integer|min:0|max:100',
            'paiement_partiel' => 'sometimes|boolean',
            'delai_solde_jours' => 'sometimes|integer|min:1|max:30',
            'parrainage_actif' => 'sometimes|boolean',
            'resume_soir' => 'sometimes|boolean',
            'relances_auto' => 'sometimes|boolean',
        ]));
        Journal::trace('reglages', 'Réglages de la salle modifiés');

        return $salle;
    }

    public function employes(Request $request)
    {
        return User::where('salle_id', $request->user()->salle_id)->get(['id', 'name', 'role', 'telephone', 'actif']);
    }

    public function ajouterEmploye(Request $request)
    {
        $request->merge(['telephone' => preg_replace('/\s+/', '', (string) $request->input('telephone'))]);
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'telephone' => 'required|string|unique:users,telephone',
            'role' => ['required', Rule::in(['caissier', 'controleur'])],
            'password' => 'required|string|min:6',
        ]);
        $user = User::create($data + ['salle_id' => $request->user()->salle_id]);
        Journal::trace('employe', "Nouvel employé : {$user->name} ({$user->role})");

        return response()->json($user, 201);
    }

    public function modifierEmploye(Request $request, User $user)
    {
        abort_unless($user->salle_id === $request->user()->salle_id && $user->role !== 'gerant', 403);
        $data = $request->validate(['actif' => 'sometimes|boolean', 'password' => 'sometimes|string|min:6']);
        $user->update($data);
        if (($data['actif'] ?? true) === false) {
            $user->tokens()->delete();
        }
        Journal::trace('employe', "Employé modifié : {$user->name}".(isset($data['actif']) ? ($data['actif'] ? ' (réactivé)' : ' (désactivé)') : ''));

        return $user;
    }

    private function resumeData($salle, Rapports $rapports): array
    {
        $texte = $rapports->texteResume($salle, today());

        return ['texte' => $texte, 'lien' => $salle->whatsapp_gerant ? WhatsApp::lien($salle->whatsapp_gerant, $texte) : null];
    }
}
