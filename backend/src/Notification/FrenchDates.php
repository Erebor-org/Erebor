<?php

namespace App\Notification;

/** Dates et durées en français courant pour les messages Discord. */
final class FrenchDates
{
    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public static function month(\DateTimeInterface|string $date): string
    {
        return self::MONTHS[(int) self::date($date)->format('n') - 1];
    }

    /** « novembre 2026 » */
    public static function monthYear(\DateTimeInterface|string $date): string
    {
        return self::month($date) . ' ' . self::date($date)->format('Y');
    }

    /** « 1er décembre », « 23 novembre » */
    public static function day(\DateTimeInterface|string $date): string
    {
        $d = self::date($date);
        $day = (int) $d->format('j');

        return ($day === 1 ? '1er' : (string) $day) . ' ' . self::month($d);
    }

    /** « du 16 au 22 novembre », « du 30 novembre au 6 décembre » */
    public static function range(\DateTimeInterface|string $start, \DateTimeInterface|string $end): string
    {
        $s = self::date($start);
        $e = self::date($end);
        $from = $s->format('n') === $e->format('n') ? ((int) $s->format('j') === 1 ? '1er' : $s->format('j')) : self::day($s);

        return sprintf('du %s au %s', $from, self::day($e));
    }

    /** Durée lisible : « 12 jours », « 3 mois », « 1 an et 2 mois ». */
    public static function duration(int $days): string
    {
        if ($days < 31) {
            return sprintf('%d jour%s', $days, $days > 1 ? 's' : '');
        }
        $months = intdiv($days, 30);
        if ($months < 12) {
            return sprintf('%d mois', $months);
        }
        $years = intdiv($days, 365);
        $rest = intdiv($days - $years * 365, 30);

        return sprintf('%d an%s', $years, $years > 1 ? 's' : '') . ($rest > 0 ? sprintf(' et %d mois', $rest) : '');
    }

    private static function date(\DateTimeInterface|string $date): \DateTimeImmutable
    {
        return $date instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($date) : new \DateTimeImmutable($date);
    }
}
