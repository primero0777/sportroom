<?php

namespace App\Services;

/**
 * QR dynamique : le contenu change toutes les 30 secondes, donc une capture d'écran
 * envoyée à un ami ne marche plus une minute après.
 *
 * Format : SA1.<CODE>.<FENETRE>.<SIGNATURE>
 *   FENETRE   = floor(temps unix / 30)
 *   SIGNATURE = 10 premiers caractères de HMAC-SHA256(secret du ticket, "CODE.FENETRE")
 * Même calcul en JavaScript dans frontend/src/qr.js.
 */
class QrDynamique
{
    public const PERIODE = 30;
    public const TOLERANCE = 2; // fenêtres acceptées autour de l'heure (horloges mal réglées)

    public static function signature(string $code, int $fenetre, string $secret): string
    {
        return substr(hash_hmac('sha256', $code.'.'.$fenetre, $secret), 0, 10);
    }

    public static function contenu(string $code, string $secret, ?int $temps = null): string
    {
        $f = intdiv($temps ?? time(), self::PERIODE);

        return 'SA1.'.$code.'.'.$f.'.'.self::signature($code, $f, $secret);
    }

    /** @return array{code:string,dynamique:bool}|null  null si le texte ne ressemble à rien */
    public static function lire(string $texte): ?array
    {
        $texte = trim($texte);
        if (preg_match('/^SA1\.([A-Z0-9]{6})\.(\d+)\.([a-f0-9]{10})$/', $texte, $m)) {
            return ['code' => $m[1], 'dynamique' => true, 'fenetre' => (int) $m[2], 'signature' => $m[3]];
        }
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $texte));

        return strlen($code) === 6 ? ['code' => $code, 'dynamique' => false] : null;
    }

    public static function valide(array $lu, string $secret, ?int $temps = null): bool
    {
        if (! $lu['dynamique']) {
            return true;
        }
        $actuelle = intdiv($temps ?? time(), self::PERIODE);
        if (abs($actuelle - $lu['fenetre']) > self::TOLERANCE) {
            return false;
        }

        return hash_equals(self::signature($lu['code'], $lu['fenetre'], $secret), $lu['signature']);
    }
}
