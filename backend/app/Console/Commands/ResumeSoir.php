<?php

namespace App\Console\Commands;

use App\Models\Salle;
use App\Services\Rapports;
use App\Services\WhatsApp;
use Illuminate\Console\Command;

/** Résumé du soir envoyé au gérant (recettes, entrées, écarts) */
class ResumeSoir extends Command
{
    protected $signature = 'salle:resume-soir';

    protected $description = 'Envoie au gérant le résumé de la journée par WhatsApp';

    public function handle(WhatsApp $wa, Rapports $rapports): int
    {
        foreach (Salle::where('resume_soir', true)->whereNotNull('whatsapp_gerant')->get()->filter->estActive() as $salle) {
            $j = $rapports->jour($salle, today());
            $ok = $wa->modele($salle->whatsapp_gerant, config('salle.whatsapp_modele_resume'), [
                $salle->nom, number_format($j['recettes'], 0, ',', ' ').' F', $j['entrees'], $j['ecarts'] == 0 ? 'aucun' : $j['ecarts'].' F', $j['a_renouveler'],
            ]);
            $this->line($salle->nom.' : '.($ok ? 'envoyé' : 'non envoyé (WhatsApp non configuré), visible dans l\'écran gérant'));
        }

        return self::SUCCESS;
    }
}
