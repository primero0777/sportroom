<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AbonnementSaas;
use App\Models\Formule;
use App\Models\Salle;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Espace NT & Co : salles clientes, essais gratuits et abonnements SaaS */
class SuperAdminController extends Controller
{
    public function index()
    {
        $salles = Salle::withCount(['adherents', 'employes'])->latest()->get();
        $debutMois = now()->startOfMonth();

        return [
            'salles' => $salles,
            'revenu_mois' => AbonnementSaas::where('created_at', '>=', $debutMois)->sum('montant'),
            'actives' => $salles->filter->estActive()->count(),
        ];
    }

    public function store(Request $request)
    {
        $request->merge(['gerant_telephone' => preg_replace('/\s+/', '', (string) $request->input('gerant_telephone'))]);
        $data = $request->validate([
            'nom' => 'required|string|max:120',
            'adresse' => 'nullable|string|max:200',
            'gerant_nom' => 'required|string|max:80',
            'gerant_telephone' => 'required|string|unique:users,telephone',
            'gerant_password' => 'required|string|min:6',
            'jours_essai' => 'nullable|integer|min:0|max:90',
            'prix_saas_mensuel' => 'nullable|integer|min:0',
        ]);

        return DB::transaction(function () use ($data) {
            $salle = Salle::create([
                'nom' => $data['nom'],
                'slug' => Str::slug($data['nom']).'-'.Str::lower(Str::random(4)),
                'adresse' => $data['adresse'] ?? null,
                'whatsapp_gerant' => $data['gerant_telephone'],
                'statut_saas' => 'essai',
                'saas_fin' => today()->addDays($data['jours_essai'] ?? 30),
                'prix_saas_mensuel' => $data['prix_saas_mensuel'] ?? 15000,
            ]);
            User::create([
                'salle_id' => $salle->id, 'name' => $data['gerant_nom'], 'role' => 'gerant',
                'telephone' => $data['gerant_telephone'], 'password' => $data['gerant_password'],
            ]);
            foreach ([['Séance', 'seance', 1000, 1], ['Semaine', 'semaine', 2500, 7], ['Mois', 'mois', 7000, 30]] as [$nom, $type, $prix, $jours]) {
                Formule::create(['salle_id' => $salle->id, 'nom' => $nom, 'type' => $type, 'prix' => $prix, 'duree_jours' => $jours]);
            }

            return response()->json($salle, 201);
        });
    }

    public function update(Request $request, Salle $salle)
    {
        $salle->update($request->validate([
            'statut_saas' => 'sometimes|in:essai,actif,suspendu',
            'saas_fin' => 'sometimes|date',
            'prix_saas_mensuel' => 'sometimes|integer|min:0',
        ]));

        return $salle;
    }

    /** Encaissement de l'abonnement d'une salle : prolonge sa date de fin */
    public function prolonger(Request $request, Salle $salle)
    {
        $data = $request->validate(['mois' => 'required|integer|min:1|max:24', 'montant' => 'required|integer|min:0', 'moyen' => 'nullable|string|max:20']);
        $depart = $salle->saas_fin && $salle->saas_fin->isFuture() ? $salle->saas_fin->copy() : today();
        $salle->update(['saas_fin' => $depart->addMonths($data['mois']), 'statut_saas' => 'actif']);
        AbonnementSaas::create($data + ['salle_id' => $salle->id, 'enregistre_par' => $request->user()->id, 'moyen' => $data['moyen'] ?? 'especes']);

        return $salle;
    }
}
