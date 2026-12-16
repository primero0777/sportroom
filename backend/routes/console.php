<?php

use Illuminate\Support\Facades\Schedule;

// Lancer sur le serveur : * * * * * php /chemin/artisan schedule:run >> /dev/null 2>&1
Schedule::command('salle:relances')->dailyAt('09:00')->timezone('Africa/Lome');
Schedule::command('salle:resume-soir')->dailyAt('21:30')->timezone('Africa/Lome');
Schedule::command('salle:verifier-paiements')->everyFiveMinutes();
