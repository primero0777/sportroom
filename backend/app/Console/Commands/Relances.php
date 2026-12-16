<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\GerantController;
use App\Models\Relance;
use App\Models\Salle;
use App\Models\Ticket;
use App\Services\WhatsApp;
use Illuminate\Console\Command;

/** Rappels automatiques par WhatsApp (si l'API WhatsApp Cloud est configurée) */
class Relances extends Command
{
    protected $signature = 'salle:relances';

    protected $description = 'Envoie les rappels de renouvellement par WhatsApp';

    public function handle(WhatsApp $wa): int
    {
        if (! $wa->configure()) {
            $this->info('WhatsApp non configuré : les relances se font d\'un clic depuis l\'écran gérant.');

            return self::SUCCESS;
        }
        $n = 0;
        foreach (Salle::where('relances_auto', true)->get()->filter->estActive() as $salle) {
            $tickets = Ticket::withoutGlobalScopes()->with('adherent', 'formule')->where('salle_id', $salle->id)->where('annule', false)
                ->whereHas('formule', fn ($f) => $f->whereIn('type', ['semaine', 'mois']))
                ->where(fn ($q) => $q->whereBetween('fin', [now(), now()->addDays(2)])->orWhereBetween('fin', [now()->subDays(2), now()->subDay()]))
                ->get();
            foreach ($tickets as $t) {
                $type = $t->fin->isFuture() ? 'avant_fin' : 'apres_fin';
                $renouvele = Ticket::withoutGlobalScopes()->where('adherent_id', $t->adherent_id)->where('id', '!=', $t->id)
                    ->where('annule', false)->where('fin', '>', $t->fin)->exists();
                if ($renouvele || Relance::withoutGlobalScopes()->where('ticket_id', $t->id)->where('type', $type)->exists()) {
                    continue;
                }
                $ok = $wa->modele($t->adherent->telephone, config('salle.whatsapp_modele_relance'), [
                    explode(' ', $t->adherent->nom)[0], $t->formule->nom, $t->fin->format('d/m'), $salle->nom,
                ]);
                if ($ok) {
                    Relance::create(['salle_id' => $salle->id, 'ticket_id' => $t->id, 'type' => $type, 'canal' => 'whatsapp_api']);
                    $n++;
                }
            }
        }
        $this->info("{$n} relance(s) envoyée(s).");

        return self::SUCCESS;
    }
}
