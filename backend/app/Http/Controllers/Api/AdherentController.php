<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Adherent;
use App\Models\Journal;
use App\Models\Presence;
use App\Services\PhotoService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdherentController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $tel = preg_replace('/\s+/', '', $q);

        return Adherent::query()
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('nom', 'like', "%{$q}%")->orWhere('telephone', 'like', "%{$tel}%")))
            ->when($request->query('statut'), fn ($b, $s) => $b->where('statut', $s))
            ->with(['tickets' => fn ($t) => $t->with('formule')->where('annule', false)->latest('fin')->limit(1)])
            ->orderByDesc('updated_at')->limit(30)->get();
    }

    /** Inscription par le caissier : photo prise par lui, compte validé tout de suite */
    public function store(Request $request, PhotoService $photos)
    {
        $salleId = $request->user()->salle_id;
        $request->merge(['telephone' => preg_replace('/\s+/', '', (string) $request->input('telephone'))]);
        $data = $request->validate([
            'nom' => 'required|string|max:120',
            'telephone' => ['required', 'string', 'max:20', Rule::unique('adherents')->where('salle_id', $salleId)],
            'photo' => 'required|image|max:1024',
            'parrain_telephone' => 'nullable|string|max:20',
        ], ['telephone.unique' => 'Ce numéro est déjà inscrit dans la salle.']);

        $adherent = Adherent::create([
            'nom' => $data['nom'],
            'telephone' => $data['telephone'],
            'photo_path' => $photos->enregistrer($request->file('photo'), $salleId),
            'statut' => 'valide',
            'valide_par' => $request->user()->id,
            'valide_le' => now(),
            'origine' => 'caisse',
            'parrain_id' => self::parrain($data['parrain_telephone'] ?? null, $salleId, $data['telephone']),
        ]);
        Journal::trace('inscription', "Inscription de {$adherent->nom}".($adherent->parrain_id ? ' (parrainé)' : ''));

        return response()->json($adherent, 201);
    }

    /** Fiche complète : tickets, paiements avec solde, présences, parrainage */
    public function show(Adherent $adherent)
    {
        $adherent->load(['parrain:id,nom', 'paiements' => fn ($p) => $p->with('formule:id,nom,type', 'versements', 'ticket')->latest()->limit(20)])
            ->loadCount('filleuls');
        $adherent->paiements->each(fn ($p) => $p->setAttribute('solde', $p->solde()));

        return $adherent->setAttribute('presences', Presence::with('ticket.formule:id,nom', 'controleur:id,name')
            ->whereHas('ticket', fn ($t) => $t->where('adherent_id', $adherent->id))->latest('scanne_le')->limit(60)->get())
            ->setAttribute('tickets', $adherent->tickets()->with('formule')->latest('fin')->limit(10)->get()->each->makeVisible('secret'))
            ->setAttribute('lien_client', rtrim(config('salle.frontend_url'), '/').'/t/'.$adherent->acces_token);
    }

    public function valider(Request $request, Adherent $adherent)
    {
        $adherent->update(['statut' => 'valide', 'valide_par' => $request->user()->id, 'valide_le' => now()]);
        Journal::trace('photo_validee', "Photo validée : {$adherent->nom}");

        return $adherent;
    }

    public function photo(Request $request, Adherent $adherent, PhotoService $photos)
    {
        $request->validate(['photo' => 'required|image|max:1024']);
        $photos->supprimer($adherent->photo_path);
        $adherent->update([
            'photo_path' => $photos->enregistrer($request->file('photo'), $adherent->salle_id),
            'statut' => 'valide', 'valide_par' => $request->user()->id, 'valide_le' => now(),
        ]);
        Journal::trace('photo_reprise', "Nouvelle photo : {$adherent->nom}");

        return $adherent;
    }

    public static function parrain(?string $tel, int $salleId, string $telFilleul): ?int
    {
        $tel = preg_replace('/\D/', '', (string) $tel);
        if (! $tel || $tel === $telFilleul) {
            return null;
        }

        return Adherent::withoutGlobalScopes()->where('salle_id', $salleId)->where('telephone', $tel)->value('id');
    }
}
