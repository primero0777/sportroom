<?php

namespace App\Services;

use App\Models\Versement;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * PayGate Global (Togo) : Flooz et T-Money.
 *  - Demande de paiement : POST https://paygateglobal.com/api/v1/pay
 *    { auth_token, phone_number, amount, description, identifier, network: FLOOZ|TMONEY }
 *    Réponse { tx_reference, status } ; status 0 = demande enregistrée.
 *    Le client reçoit une demande sur son téléphone et valide avec son code.
 *  - Vérification : POST https://paygateglobal.com/api/v2/status { auth_token, identifier }
 *    status : 0 payé, 2 en attente, 4 expiré, 6 annulé.
 *  - Le retour (callback) de PayGate n'est pas signé : il ne sert qu'à déclencher une vérification.
 *
 * Sans clé API (PAYGATE_API_KEY vide), le mode simulation confirme le paiement après 15 secondes.
 * Vérifiez ces endpoints dans le guide d'intégration de votre tableau de bord PayGate avant la mise en production.
 */
class PayGate
{
    private string $base = 'https://paygateglobal.com';

    public function simulation(): bool
    {
        return blank(config('salle.paygate_key'));
    }

    /** @return array{ok:bool,message:?string} */
    public function demander(Versement $v, string $description): array
    {
        if ($this->simulation()) {
            $v->update(['tx_reference' => 'SIMU-'.$v->identifier]);

            return ['ok' => true, 'message' => null];
        }

        try {
            $r = Http::timeout(20)->post($this->base.'/api/v1/pay', [
                'auth_token' => config('salle.paygate_key'),
                'phone_number' => $v->telephone_paiement,
                'amount' => $v->montant,
                'description' => mb_substr($description, 0, 100),
                'identifier' => $v->identifier,
                'network' => $v->moyen === 'flooz' ? 'FLOOZ' : 'TMONEY',
            ])->json();
        } catch (\Throwable $e) {
            Log::warning('PayGate injoignable', ['err' => $e->getMessage()]);

            return ['ok' => false, 'message' => 'PayGate injoignable, réessayez.'];
        }

        if ((int) ($r['status'] ?? -1) !== 0) {
            $messages = [2 => 'Clé API PayGate invalide.', 4 => 'Paramètres refusés par PayGate (numéro ?).', 6 => 'Transaction déjà envoyée.'];

            return ['ok' => false, 'message' => $messages[$r['status'] ?? 0] ?? 'Paiement refusé par PayGate.'];
        }
        $v->update(['tx_reference' => $r['tx_reference'] ?? null]);

        return ['ok' => true, 'message' => null];
    }

    /** @return 'confirme'|'en_attente'|'echoue' */
    public function verifier(Versement $v): string
    {
        if ($this->simulation()) {
            return $v->created_at->diffInSeconds(now()) >= 15 ? 'confirme' : 'en_attente';
        }

        try {
            $r = Http::timeout(15)->post($this->base.'/api/v2/status', [
                'auth_token' => config('salle.paygate_key'),
                'identifier' => $v->identifier,
            ])->json();
        } catch (\Throwable) {
            return 'en_attente';
        }

        $statut = (int) ($r['status'] ?? 2);
        if ($statut === 0) {
            $v->payment_reference = $r['payment_reference'] ?? null;
            $v->save();

            return 'confirme';
        }

        return in_array($statut, [4, 6], true) ? 'echoue' : 'en_attente';
    }
}
