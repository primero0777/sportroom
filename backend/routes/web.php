<?php

use Illuminate\Support\Facades\Route;

// Ce serveur ne sert que l'API (/api). L'interface est l'application React (dossier frontend).
Route::get('/', fn () => response()->json(['app' => config('app.name'), 'api' => url('/api')]));
