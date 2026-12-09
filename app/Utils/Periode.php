<?php

declare(strict_types=1);

namespace App\Utils;

use DateTimeImmutable;
use DateTimeZone;

final class Periode
{
    private const FUSEAU = 'Indian/Antananarivo';

    /**
     * Bornes SQL (UTC) d'une plage de jours locaux, fin exclue.
     * @return array{debut:string,fin:string}
     */
    public static function bornes(string $debutLocal, string $finLocal): array
    {
        $tz = new DateTimeZone(self::FUSEAU);
        $utc = new DateTimeZone('UTC');
        $d = new DateTimeImmutable($debutLocal . ' 00:00:00', $tz);
        $f = (new DateTimeImmutable($finLocal . ' 00:00:00', $tz))->modify('+1 day');

        return [
            'debut' => $d->setTimezone($utc)->format('Y-m-d H:i:s'),
            'fin' => $f->setTimezone($utc)->format('Y-m-d H:i:s'),   // borne exclue
        ];
    }

    /**
     * @param array<string, mixed> $query
     * @return array{choix:string,aujourdhui:string,debut_local:string,fin_local:string,debut:string,fin:string,jour_debut:string,jour_fin:string}
     */
    public static function depuisRequete(array $query, ?DateTimeImmutable $maintenant = null): array
    {
        $tz = new DateTimeZone(self::FUSEAU);
        $aujourdhui = ($maintenant ?? new DateTimeImmutable('now'))->setTimezone($tz)->setTime(0, 0);
        $choix = is_string($query['periode'] ?? null) ? $query['periode'] : '7j';
        if (!in_array($choix, ['jour', '7j', '30j', 'mois', 'perso'], true)) {
            $choix = '7j';
        }

        $debut = match ($choix) {
            'jour' => $aujourdhui,
            '30j' => $aujourdhui->modify('-29 days'),
            'mois' => $aujourdhui->modify('first day of this month'),
            default => $aujourdhui->modify('-6 days'),
        };
        $fin = $aujourdhui;

        if ($choix === 'perso') {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($query['debut'] ?? ''), $tz);
            $f = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($query['fin'] ?? ''), $tz);
            if ($d !== false && $f !== false && $d <= $f && $d->diff($f)->days <= 92) {
                $debut = $d;
                $fin = $f;
            }
        }

        $jour = self::bornes($aujourdhui->format('Y-m-d'), $aujourdhui->format('Y-m-d'));
        $plage = self::bornes($debut->format('Y-m-d'), $fin->format('Y-m-d'));

        return [
            'choix' => $choix,
            'aujourdhui' => $aujourdhui->format('Y-m-d'),
            'debut_local' => $debut->format('Y-m-d'),
            'fin_local' => $fin->format('Y-m-d'),
            'debut' => $plage['debut'],
            'fin' => $plage['fin'],
            'jour_debut' => $jour['debut'],
            'jour_fin' => $jour['fin'],
        ];
    }
}