<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Bloque une salle dont l'abonnement SaaS est suspendu ou échu */
class SalleActive
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && $user->role !== 'super_admin' && (! $user->salle || ! $user->salle->estActive())) {
            return response()->json(['message' => 'Abonnement de la salle expiré. Contactez NT & Co.'], 402);
        }

        return $next($request);
    }
}
