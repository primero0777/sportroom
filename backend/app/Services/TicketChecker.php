<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Règles d'accès, sans dépendance à Laravel pour pouvoir les tester seules.
 *
 * Statuts renvoyés :
 *  - ok     : vert, entrée acceptée
 *  - warn   : orange, entrée acceptée mais fin proche (ou peu de séances)
 *  - alert  : orange, scans rapprochés, le contrôleur décide après la photo
 *  - bad    : rouge, entrée refusée
 *
 * Les mêmes règles existent en JavaScript dans frontend/src/regles.js (scan hors ligne).
 */
class TicketChecker
{
    public const OK = 'ok';
    public const WARN = 'warn';
    public const ALERT = 'alert';
    public const BAD = 'bad';

    /**
     * @param string $type                seance | carnet | semaine | mois | cours
     * @param DateTimeInterface $fin      fin de validité (jours gelés déjà ajoutés)
     * @param int|null $restantes         séances restantes (carnet)
     * @param bool $uneParJour            option du gérant
     * @param DateTimeInterface[] $entrees entrées acceptées déjà enregistrées, de la plus ancienne à la plus récente
     * @param int $delaiAlerteMinutes     fenêtre des scans rapprochés
     * @param bool $annule                ticket annulé par le gérant
     */
    public function verifier(
        string $type,
        DateTimeInterface $fin,
        ?int $restantes,
        bool $uneParJour,
        array $entrees,
        DateTimeInterface $maintenant,
        int $delaiAlerteMinutes = 60,
        bool $annule = false,
        ?DateTimeInterface $debut = null,
        int $soldeDu = 0,
        ?DateTimeInterface $soldeLimite = null,
    ): array {
        $now = DateTimeImmutable::createFromInterface($maintenant);
        $derniere = $entrees ? DateTimeImmutable::createFromInterface(end($entrees)) : null;

        if ($annule) {
            return $this->r(self::BAD, 'Ticket annulé');
        }
        if ($debut && $now < $debut) {
            return $this->r(self::BAD, 'Valable à partir du '.$debut->format('d/m H:i'));
        }
        if ($now > $fin) {
            return $this->r(self::BAD, 'Expiré le '.$fin->format('d/m/Y'));
        }
        if (in_array($type, ['seance', 'cours'], true) && $derniere) {
            return $this->r(self::BAD, 'Ticket déjà utilisé à '.$derniere->format('H:i'));
        }
        if ($type === 'carnet' && ($restantes ?? 0) <= 0) {
            return $this->r(self::BAD, 'Plus aucune séance sur le carnet');
        }
        if ($uneParJour && $derniere && $derniere->format('Y-m-d') === $now->format('Y-m-d')) {
            return $this->r(self::BAD, 'Déjà entré aujourd\'hui à '.$derniere->format('H:i'));
        }
        if ($soldeDu > 0 && $soldeLimite && $now > $soldeLimite) {
            return $this->r(self::BAD, 'Solde impayé : '.$this->f($soldeDu).' à régler en caisse');
        }
        if ($type !== 'carnet' && $derniere
            && ($now->getTimestamp() - $derniere->getTimestamp()) < $delaiAlerteMinutes * 60) {
            return $this->r(self::ALERT, 'Déjà entré à '.$derniere->format('H:i').' : vérifiez la photo');
        }

        if ($soldeDu > 0) {
            $limite = $soldeLimite ? ' avant le '.$soldeLimite->format('d/m') : '';
            return $this->r(self::WARN, 'Reste '.$this->f($soldeDu).' à payer'.$limite);
        }

        $secondesRestantes = $fin->getTimestamp() - $now->getTimestamp();
        if (in_array($type, ['semaine', 'mois', 'carnet'], true) && $secondesRestantes < 2 * 86400) {
            return $this->r(self::WARN, 'Expire le '.$fin->format('d/m').' : pensez à renouveler');
        }
        if ($type === 'carnet' && $restantes <= 2) {
            return $this->r(self::WARN, 'Plus que '.($restantes - 1).' séance(s) après celle-ci');
        }

        return $this->r(self::OK, 'Valide jusqu\'au '.$fin->format('d/m/Y'));
    }

    /** Entrée acceptée d'office (vert ou orange) ? */
    public static function accepteDoffice(string $statut): bool
    {
        return $statut === self::OK || $statut === self::WARN;
    }

    private function f(int $montant): string
    {
        return number_format($montant, 0, ',', ' ').' F';
    }

    private function r(string $statut, string $message): array
    {
        return ['statut' => $statut, 'message' => $message];
    }
}
