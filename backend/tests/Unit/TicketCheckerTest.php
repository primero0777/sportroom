<?php

namespace Tests\Unit;

use App\Services\TicketChecker;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class TicketCheckerTest extends TestCase
{
    private TicketChecker $c;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->c = new TicketChecker();
        $this->now = new DateTimeImmutable('2026-12-16 18:00:00');
    }

    private function d(string $modif): DateTimeImmutable
    {
        return $this->now->modify($modif);
    }

    public function test_mois_valide_est_vert(): void
    {
        $r = $this->c->verifier('mois', $this->d('+20 days'), null, false, [], $this->now);
        $this->assertSame('ok', $r['statut']);
    }

    public function test_mois_expire_est_rouge(): void
    {
        $r = $this->c->verifier('mois', $this->d('-1 day'), null, false, [], $this->now);
        $this->assertSame('bad', $r['statut']);
    }

    public function test_semaine_qui_expire_demain_est_orange(): void
    {
        $r = $this->c->verifier('semaine', $this->d('+1 day'), null, false, [], $this->now);
        $this->assertSame('warn', $r['statut']);
    }

    public function test_entrees_illimitees_par_defaut(): void
    {
        $r = $this->c->verifier('mois', $this->d('+20 days'), null, false, [$this->d('-3 hours')], $this->now);
        $this->assertSame('ok', $r['statut']);
    }

    public function test_scans_rapproches_declenchent_une_alerte(): void
    {
        $r = $this->c->verifier('mois', $this->d('+20 days'), null, false, [$this->d('-20 minutes')], $this->now);
        $this->assertSame('alert', $r['statut']);
    }

    public function test_option_une_entree_par_jour(): void
    {
        $r = $this->c->verifier('mois', $this->d('+20 days'), null, true, [$this->d('-3 hours')], $this->now);
        $this->assertSame('bad', $r['statut']);
    }

    public function test_seance_ne_sert_qu_une_fois(): void
    {
        $fin = new DateTimeImmutable('2026-12-16 23:59:59');
        $this->assertSame('ok', $this->c->verifier('seance', $fin, null, false, [], $this->now)['statut']);
        $this->assertSame('bad', $this->c->verifier('seance', $fin, null, false, [$this->d('-5 minutes')], $this->now)['statut']);
    }

    public function test_carnet(): void
    {
        $fin = $this->d('+30 days');
        $this->assertSame('ok', $this->c->verifier('carnet', $fin, 5, false, [], $this->now)['statut']);
        $this->assertSame('warn', $this->c->verifier('carnet', $fin, 2, false, [], $this->now)['statut']);
        $this->assertSame('bad', $this->c->verifier('carnet', $fin, 0, false, [], $this->now)['statut']);
        // un carnet peut servir deux fois de suite (deux séances payées)
        $this->assertSame('ok', $this->c->verifier('carnet', $fin, 5, false, [$this->d('-5 minutes')], $this->now)['statut']);
    }

    public function test_ticket_annule(): void
    {
        $r = $this->c->verifier('mois', $this->d('+20 days'), null, false, [], $this->now, 60, true);
        $this->assertSame('bad', $r['statut']);
    }

    public function test_solde_restant_est_orange(): void
    {
        $r = $this->c->verifier('mois', $this->d('+20 days'), null, false, [], $this->now, 60, false, null, 3000, $this->d('+5 days'));
        $this->assertSame('warn', $r['statut']);
    }

    public function test_solde_impaye_apres_la_limite_est_rouge(): void
    {
        $r = $this->c->verifier('mois', $this->d('+20 days'), null, false, [], $this->now, 60, false, null, 3000, $this->d('-1 day'));
        $this->assertSame('bad', $r['statut']);
    }
}
