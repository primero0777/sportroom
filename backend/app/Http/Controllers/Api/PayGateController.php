<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Versement;
use App\Services\Ventes;
use Illuminate\Http\Request;

/**
 * Retour de PayGate après un paiement. Ce retour n'est pas signé :
 * on ne fait confiance qu'à la vérification faite ensuite auprès de PayGate.
 */
class PayGateController extends Controller
{
    public function callback(Request $request, Ventes $ventes)
    {
        $identifier = (string) $request->input('identifier');
        $v = Versement::withoutGlobalScopes()->where('identifier', $identifier)->first();
        if ($v) {
            $ventes->actualiser($v);
        }

        return response()->json(['ok' => true]);
    }
}
