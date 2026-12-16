<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Formule;
use App\Models\Journal;
use Illuminate\Http\Request;

class FormuleController extends Controller
{
    public function index()
    {
        return Formule::where('active', true)->orderBy('prix')->get();
    }

    public function store(Request $request)
    {
        $formule = Formule::create($this->valider($request));
        Journal::trace('formule', "Nouvelle formule : {$formule->nom} ({$formule->prix} F)");

        return response()->json($formule, 201);
    }

    public function update(Request $request, Formule $formule)
    {
        $formule->update($this->valider($request, true));
        Journal::trace('formule', "Formule modifiée : {$formule->nom} ({$formule->prix} F)");

        return $formule;
    }

    private function valider(Request $request, bool $partiel = false): array
    {
        $req = $partiel ? 'sometimes' : 'required';
        $data = $request->validate([
            'nom' => "$req|string|max:80",
            'type' => "$req|in:seance,carnet,semaine,mois,cours",
            'prix' => "$req|integer|min:0",
            'duree_jours' => 'nullable|integer|min:1|max:366',
            'nb_seances' => 'nullable|required_if:type,carnet|integer|min:1|max:100',
            'une_entree_par_jour' => 'boolean',
            'cours_debut' => 'nullable|required_if:type,cours|date',
            'active' => 'boolean',
        ]);
        if (isset($data['type']) && empty($data['duree_jours'])) {
            $data['duree_jours'] = ['seance' => 1, 'cours' => 1, 'carnet' => 60, 'semaine' => 7, 'mois' => 30][$data['type']];
        }

        return $data;
    }
}
