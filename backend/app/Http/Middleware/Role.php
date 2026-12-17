<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Usage : ->middleware('role:caissier,controleur'). Le gérant passe partout dans sa salle. */
class Role
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();
        if (! $user || $user->actif === false || ! $user->aRole(...$roles)) {
            return response()->json(['message' => 'Action non autorisée pour votre rôle.'], 403);
        }

        return $next($request);
    }
}
