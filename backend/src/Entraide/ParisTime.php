<?php

namespace App\Entraide;

/**
 * L'heure de Paris pour l'entraide : les dates sont en UTC en base, mais les jours et les
 * créneaux du profil (lundi soir, mardi matin…) se lisent à Paris, heure d'été comprise.
 */
final class ParisTime
{
    public const ZONE = 'Europe/Paris';

    public static function zone(): \DateTimeZone
    {
        return new \DateTimeZone(self::ZONE);
    }

    public static function local(\DateTimeInterface $at): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($at)->setTimezone(self::zone());
    }

    /** Jour du profil : 0 = lundi … 6 = dimanche. */
    public static function day(\DateTimeInterface $at): int
    {
        return (int) self::local($at)->format('N') - 1;
    }

    /** Créneau du profil (MATIN, APRES_MIDI, SOIR, NUIT). */
    public static function slot(\DateTimeInterface $at): string
    {
        return EntraideVocabulary::slotOfHour((int) self::local($at)->format('G'));
    }

    /** @return array{day: int, slot: string} */
    public static function daySlot(\DateTimeInterface $at): array
    {
        return ['day' => self::day($at), 'slot' => self::slot($at)];
    }

    /** « Ce soir » : le jour de Paris en cours, créneau SOIR. */
    public static function tonight(\DateTimeInterface $now): array
    {
        return ['day' => self::day($now), 'slot' => EntraideVocabulary::TONIGHT_SLOT];
    }

    /** Une date saisie au front (ISO 8601, avec ou sans fuseau : sans fuseau = heure de Paris), en UTC, à la minute. */
    public static function parse(string $value): ?\DateTimeImmutable
    {
        try {
            $date = new \DateTimeImmutable($value, self::zone());
        } catch (\Exception) {
            return null;
        }
        $utc = $date->setTimezone(new \DateTimeZone('UTC'));

        return $utc->setTime((int) $utc->format('G'), (int) $utc->format('i'), 0);
    }
}
