<?php

use App\Http\Controllers\Api\AdherentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CaisseController;
use App\Http\Controllers\Api\EspaceClientController;
use App\Http\Controllers\Api\FormuleController;
use App\Http\Controllers\Api\GerantController;
use App\Http\Controllers\Api\InscriptionPubliqueController;
use App\Http\Controllers\Api\PayGateController;
use App\Http\Controllers\Api\ScanController;
use App\Http\Controllers\Api\SuperAdminController;
use Illuminate\Support\Facades\Route;

// ---------- Public ----------
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::get('/inscription/{slug}', [InscriptionPubliqueController::class, 'salle']);
Route::post('/inscription/{slug}', [InscriptionPubliqueController::class, 'store'])->middleware('throttle:20,1');
Route::post('/paygate/callback', [PayGateController::class, 'callback'])->middleware('throttle:60,1');

// Espace de l'adhérent (lien personnel envoyé par WhatsApp)
Route::prefix('client/{token}')->middleware('throttle:60,1')->group(function () {
    Route::get('/', [EspaceClientController::class, 'show']);
    Route::post('/renouveler', [EspaceClientController::class, 'renouveler']);
    Route::get('/versements/{id}', [EspaceClientController::class, 'versement']);
});

// ---------- Employés connectés ----------
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/moi', [AuthController::class, 'moi']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Super admin (NT & Co)
    Route::middleware('role:super_admin')->prefix('admin')->group(function () {
        Route::get('/salles', [SuperAdminController::class, 'index']);
        Route::post('/salles', [SuperAdminController::class, 'store']);
        Route::patch('/salles/{salle}', [SuperAdminController::class, 'update']);
        Route::post('/salles/{salle}/prolonger', [SuperAdminController::class, 'prolonger']);
    });

    Route::middleware('salle.active')->group(function () {
        Route::get('/formules', [FormuleController::class, 'index']);

        // Caisse
        Route::middleware('role:caissier')->group(function () {
            Route::get('/adherents', [AdherentController::class, 'index']);
            Route::post('/adherents', [AdherentController::class, 'store']);
            Route::get('/adherents/{adherent}', [AdherentController::class, 'show']);
            Route::post('/adherents/{adherent}/valider', [AdherentController::class, 'valider']);
            Route::post('/adherents/{adherent}/photo', [AdherentController::class, 'photo']);
            Route::post('/paiements', [CaisseController::class, 'encaisser']);
            Route::post('/paiements/{paiement}/versements', [CaisseController::class, 'verser']);
            Route::get('/versements/{versement}', [CaisseController::class, 'versement']);
            Route::get('/caisse/jour', [CaisseController::class, 'jour']);
        });

        // Scan à l'entrée
        Route::middleware('role:controleur')->group(function () {
            Route::post('/scan', [ScanController::class, 'scan']);
            Route::post('/scan/{ticket}/decision', [ScanController::class, 'decision']);
            Route::post('/scan/invite', [ScanController::class, 'invite']);
            Route::get('/scan/cache', [ScanController::class, 'cache']);
            Route::post('/scan/sync', [ScanController::class, 'sync']);
        });

        // Gérant
        Route::middleware('role:gerant')->group(function () {
            Route::post('/formules', [FormuleController::class, 'store']);
            Route::patch('/formules/{formule}', [FormuleController::class, 'update']);
            Route::get('/gerant/tableau', [GerantController::class, 'tableau']);
            Route::get('/gerant/journal', [GerantController::class, 'journal']);
            Route::get('/gerant/paiements', [GerantController::class, 'paiements']);
            Route::get('/gerant/stats', [GerantController::class, 'stats']);
            Route::get('/gerant/invites', [GerantController::class, 'invites']);
            Route::get('/gerant/relances', [GerantController::class, 'relances']);
            Route::post('/gerant/relances/{ticket}', [GerantController::class, 'marquerRelance']);
            Route::match(['get', 'patch'], '/gerant/reglages', [GerantController::class, 'reglages']);
            Route::post('/gerant/cloture', [GerantController::class, 'cloture']);
            Route::post('/paiements/{paiement}/annuler', [GerantController::class, 'annuler']);
            Route::post('/tickets/{ticket}/geler', [GerantController::class, 'geler']);
            Route::post('/tickets/{ticket}/delai-solde', [GerantController::class, 'delaiSolde']);
            Route::get('/employes', [GerantController::class, 'employes']);
            Route::post('/employes', [GerantController::class, 'ajouterEmploye']);
            Route::patch('/employes/{user}', [GerantController::class, 'modifierEmploye']);
        });
    });
});
