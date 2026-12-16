<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['telephone' => 'required|string', 'password' => 'required|string']);
        $tel = preg_replace('/\s+/', '', $data['telephone']);
        $user = User::where('telephone', $tel)->first();

        if (! $user || ! $user->actif || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Téléphone ou mot de passe incorrect.'], 422);
        }

        return [
            'token' => $user->createToken('appareil')->plainTextToken,
            'user' => $user->load('salle'),
        ];
    }

    public function moi(Request $request)
    {
        return $request->user()->load('salle');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }
}
