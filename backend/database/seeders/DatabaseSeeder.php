<?php

namespace Database\Seeders;

use App\Models\Formule;
use App\Models\Salle;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Données de départ pour tester en local.
 * Comptes (mot de passe : demo1234) :
 *   super admin   90000000
 *   gérant        90000001
 *   caissier      90000002
 *   contrôleur    90000003
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::create(['name' => 'NT & Co', 'role' => 'super_admin', 'telephone' => '90000000', 'password' => 'demo1234']);

        $salle = Salle::create([
            'nom' => 'Salle Démo Lomé', 'slug' => 'salle-demo', 'adresse' => 'Lomé',
            'statut_saas' => 'essai', 'saas_fin' => today()->addDays(60), 'whatsapp_gerant' => '90000001',
        ]);

        foreach ([['M. Agbeko', 'gerant', '90000001'], ['Afi', 'caissier', '90000002'], ['Mawuli', 'controleur', '90000003']] as [$nom, $role, $tel]) {
            User::create(['salle_id' => $salle->id, 'name' => $nom, 'role' => $role, 'telephone' => $tel, 'password' => 'demo1234']);
        }

        $formules = [
            ['Séance', 'seance', 1000, 1, null],
            ['Carnet 10 séances', 'carnet', 8000, 60, 10],
            ['Semaine', 'semaine', 2500, 7, null],
            ['Mois', 'mois', 7000, 30, null],
            ['Mois étudiant', 'mois', 5000, 30, null],
        ];
        foreach ($formules as [$nom, $type, $prix, $jours, $n]) {
            Formule::create(['salle_id' => $salle->id, 'nom' => $nom, 'type' => $type, 'prix' => $prix, 'duree_jours' => $jours, 'nb_seances' => $n]);
        }
    }
}
