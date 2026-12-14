<?php

namespace App\Taverne;

use Psr\Clock\ClockInterface;

/**
 * Le jour et la saison de la Taverne (spec 10, § 3 et § 4) : un « jour » est une date de Paris
 * (minuit à minuit, heure d'été comprise), une saison est un mois de Paris (« 2026-12 »).
 * Les dates rendues sont à minuit, dans le fuseau de Paris.
 */
final class ParisDay
{
    public const ZONE = 'Europe/Paris';

    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public static function zone(): \DateTimeZone
    {
        return new \DateTimeZone(self::ZONE);
    }

    /** Aujourd'hui à Paris, à minuit. */
    public function today(): \DateTimeImmutable
    {
        return self::dayOf($this->clock->now());
    }

    public function now(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now());
    }

    /** Le jour de Paris d'un instant, à minuit. */
    public static function dayOf(\DateTimeInterface $at): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($at)->setTimezone(self::zone())->setTime(0, 0);
    }

    /** Un jour donné en « Y-m-d ». */
    public static function parse(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day . ' 00:00', self::zone());
    }

    public static function format(\DateTimeInterface $day): string
    {
        return $day->format('Y-m-d');
    }

    /** La saison d'un jour : « YYYY-MM ». */
    public static function season(\DateTimeInterface $day): string
    {
        return $day->format('Y-m');
    }

    public static function previousSeason(string $season): string
    {
        return self::parse($season . '-01')->modify('-1 month')->format('Y-m');
    }

    /** Le premier jour (inclus) et le lendemain du dernier (exclu) d'une saison. */
    public static function seasonBounds(string $season): array
    {
        $start = self::parse($season . '-01');

        return [$start, $start->modify('+1 month')];
    }

    /** Le lundi de la semaine d'un jour (pour le plafond des sorties d'entraide). */
    public static function weekStart(\DateTimeInterface $day): \DateTimeImmutable
    {
        $d = self::dayOf($day);

        return $d->modify('-' . ((int) $d->format('N') - 1) . ' days');
    }
}
