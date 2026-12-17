<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Crée le compte super admin NT & Co en production (sans les données de démonstration) */
class CreerAdmin extends Command
{
    protected $signature = 'sportroom:admin {telephone} {nom=NT & Co}';

    protected $description = 'Crée ou réinitialise le compte super admin';

    public function handle(): int
    {
        $tel = preg_replace('/\D/', '', $this->argument('telephone'));
        $mdp = $this->secret('Mot de passe (8 caractères minimum)');
        if (strlen((string) $mdp) < 8) {
            $this->error('Mot de passe trop court.');

            return self::FAILURE;
        }
        User::updateOrCreate(['telephone' => $tel], ['name' => $this->argument('nom'), 'role' => 'super_admin', 'salle_id' => null, 'password' => $mdp, 'actif' => true]);
        $this->info("Super admin prêt : connexion avec le {$tel}.");

        return self::SUCCESS;
    }
}
