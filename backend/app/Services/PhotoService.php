<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PhotoService
{
    /** Le front envoie déjà une photo carrée compressée (~50 Ko). On la range par salle. */
    public function enregistrer(UploadedFile $photo, int $salleId): string
    {
        $nom = Str::uuid().'.jpg';

        return $photo->storeAs("photos/{$salleId}", $nom, 'public');
    }

    public function supprimer(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}
