<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Periode;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class PeriodeTest extends TestCase
{
    public function testBornesConvertitLesJoursLocauxEnUtc(): void
    {
        self::assertSame(
            [
                'debut' => '2026-12-08 21:00:00',
                'fin' => '2026-12-09 21:00:00',
            ],
            Periode::bornes('2026-12-09', '2026-12-09')
        );
    }

    public function testPeriodeInconnueRetombeSurSeptJours(): void
    {
        $periode = Periode::depuisRequete(
            ['periode' => 'valeur-inconnue'],
            new DateTimeImmutable('2026-12-09 12:00:00', new DateTimeZone('UTC'))
        );

        self::assertSame('7j', $periode['choix']);
        self::assertSame('2026-12-03', $periode['debut_local']);
        self::assertSame('2026-12-09', $periode['fin_local']);
    }

    public function testJourneeEstCalculeeDansLeFuseauLocal(): void
    {
        $periode = Periode::depuisRequete(
            ['periode' => 'jour'],
            new DateTimeImmutable('2026-12-09 21:30:00', new DateTimeZone('UTC'))
        );

        self::assertSame('2026-12-10', $periode['aujourdhui']);
    }

    public function testPeriodePersonnaliseeInvalideRetombeSurSeptJours(): void
    {
        $maintenant = new DateTimeImmutable('2026-12-09 12:00:00', new DateTimeZone('UTC'));
        $periode = Periode::depuisRequete([
            'periode' => 'perso',
            'debut' => 'date-invalide',
            'fin' => '2026-12-09',
        ], $maintenant);

        self::assertSame('2026-12-03', $periode['debut_local']);
        self::assertSame('2026-12-09', $periode['fin_local']);
    }

    public function testPeriodePersonnaliseeInversementBorneesRetombeSurSeptJours(): void
    {
        $maintenant = new DateTimeImmutable('2026-12-09 12:00:00', new DateTimeZone('UTC'));
        $periode = Periode::depuisRequete([
            'periode' => 'perso',
            'debut' => '2026-12-10',
            'fin' => '2026-12-09',
        ], $maintenant);

        self::assertSame('2026-12-03', $periode['debut_local']);
        self::assertSame('2026-12-09', $periode['fin_local']);
    }

    public function testPeriodePersonnaliseeDePlusDeQuatreVingtDouzeJoursRetombeSurSeptJours(): void
    {
        $maintenant = new DateTimeImmutable('2026-12-09 12:00:00', new DateTimeZone('UTC'));
        $periode = Periode::depuisRequete([
            'periode' => 'perso',
            'debut' => '2026-09-07',
            'fin' => '2026-12-09',
        ], $maintenant);

        self::assertSame('2026-12-03', $periode['debut_local']);
        self::assertSame('2026-12-09', $periode['fin_local']);
    }

    public function testPeriodeMoisCommenceAuPremierJourLocalDuMois(): void
    {
        $periode = Periode::depuisRequete(
            ['periode' => 'mois'],
            new DateTimeImmutable('2026-12-09 21:30:00', new DateTimeZone('UTC'))
        );

        self::assertSame('2026-12-01', $periode['debut_local']);
    }

    public function testPeriodeTrenteJoursInclutTrenteJoursLocaux(): void
    {
        $periode = Periode::depuisRequete(
            ['periode' => '30j'],
            new DateTimeImmutable('2026-12-09 21:30:00', new DateTimeZone('UTC'))
        );

        self::assertSame('2026-11-11', $periode['debut_local']);
        self::assertSame('2026-12-10', $periode['fin_local']);
    }
}
