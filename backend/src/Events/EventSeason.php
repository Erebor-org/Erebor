<?php

namespace App\Events;

use App\Entraide\ParisTime;

/** La saison d'un événement (spec 12, § 5) : l'année civile de son début, à l'heure de Paris. */
final class EventSeason
{
    public static function of(?\DateTimeInterface $startsAt): ?int
    {
        return $startsAt === null ? null : (int) ParisTime::local($startsAt)->format('Y');
    }
}
