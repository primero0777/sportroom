<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Adherent;
use App\Models\Journal;
use App\Models\Salle;
use App\Services\PhotoService;
use Illuminate\Http\Request;

/** Auto-inscription (QR de l'accueil, lien WhatsApp). Le compte reste en attente jusqu'à la caisse. */
class InscriptionPubliqueController extends Controller
{
    public function salle(string $slug)
    {
        $salle = Salle::where('slug', $slug)->firstOrFail();

        return ['nom' => $salle->nom, 'adresse' => $salle->adresse, 'parrainage' => $salle->parrainage_actif];
    }

    public function store(Request $request, string $slug, PhotoService $photos)
    {
        $salle = Salle::where('slug', $slug)->firstOrFail();
        $data = $request->validate([
            'nom' => 'required|string|max:120',
            'telephone' => 'required|string|max:20',
            'photo' => 'required|image|max:1024',
            'parrain_telephone' => 'nullable|string|max:20',
        ]);
        $tel = preg_replace('/\D/', '', $data['telephone']);
        if (Adherent::withoutGlobalScopes()->where('salle_id', $salle->id)->where('telephone', $tel)->exists()) {
            return response()->json(['message' => 'Ce numéro est déjà inscrit. Passez directement à la caisse.'], 422);
        }

        $adherent = Adherent::create([
            'salle_id' => $salle->id,
            'nom' => $data['nom'],
            'telephone' => $tel,
            'photo_path' => $photos->enregistrer($request->file('photo'), $salle->id),
            'statut' => 'en_attente',
            'origine' => 'auto',
            'parrain_id' => AdherentController::parrain($data['parrain_telephone'] ?? null, $salle->id, $tel),
        ]);
        Journal::trace('auto_inscription', "Auto-inscription de {$adherent->nom}", $salle->id);

        return response()->json([
            'message' => 'Inscription reçue. Présentez-vous à la caisse pour payer.',
            'lien_client' => rtrim(config('salle.frontend_url'), '/').'/t/'.$adherent->acces_token,
        ], 201);
    }
}
