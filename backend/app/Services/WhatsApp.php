<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Envoi automatique par l'API WhatsApp Cloud (Meta), si elle est configurée.
 * Un message envoyé à l'initiative de la salle doit utiliser un modèle (template) approuvé par Meta.
 * Sans configuration, l'application propose des liens wa.me que le gérant envoie d'un clic.
 */
class WhatsApp
{
    public function configure(): bool
    {
        return filled(config('salle.whatsapp_token')) && filled(config('salle.whatsapp_phone_id'));
    }

    /** Lien « clic pour envoyer » qui marche sans aucune configuration */
    public static function lien(string $telephone, string $texte): string
    {
        return 'https://wa.me/'.self::international($telephone).'?text='.rawurlencode($texte);
    }

    public static function international(string $telephone): string
    {
        $t = preg_replace('/\D/', '', $telephone);

        return strlen($t) === 8 ? '228'.$t : $t; // numéro togolais sans indicatif
    }

    /** @param string[] $variables valeurs {{1}}, {{2}}... du modèle */
    public function modele(string $telephone, string $modele, array $variables): bool
    {
        if (! $this->configure() || blank($modele)) {
            return false;
        }
        $url = 'https://graph.facebook.com/v21.0/'.config('salle.whatsapp_phone_id').'/messages';
        try {
            $r = Http::withToken(config('salle.whatsapp_token'))->timeout(15)->post($url, [
                'messaging_product' => 'whatsapp',
                'to' => self::international($telephone),
                'type' => 'template',
                'template' => [
                    'name' => $modele,
                    'language' => ['code' => 'fr'],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => (string) $v], $variables),
                    ]],
                ],
            ]);

            return $r->successful();
        } catch (\Throwable $e) {
            Log::warning('WhatsApp non envoyé', ['err' => $e->getMessage()]);

            return false;
        }
    }
}
