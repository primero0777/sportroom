<?php

namespace App\Console\Commands;

use App\Models\Versement;
use App\Services\Ventes;
use Illuminate\Console\Command;

/** Filet de sécurité : vérifie auprès de PayGate les paiements restés en attente */
class VerifierPaiements extends Command
{
    protected $signature = 'salle:verifier-paiements';

    protected $description = 'Vérifie les paiements Mobile Money en attente';

    public function handle(Ventes $ventes): int
    {
        Versement::withoutGlobalScopes()->where('statut', 'en_attente')->where('created_at', '>', now()->subDay())
            ->each(fn ($v) => $ventes->actualiser($v));
        Versement::withoutGlobalScopes()->where('statut', 'en_attente')->where('created_at', '<=', now()->subDay())
            ->update(['statut' => 'echoue']);

        return self::SUCCESS;
    }
}
