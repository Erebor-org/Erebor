<?php

namespace App\Events;

/** Les textes saisis (spec 12, § 8) : espaces retirés, vide = null, longueur bornée, aucun HTML. */
final class Text
{
    public static function clean(?string $value, int $max, string $label): ?string
    {
        $value = $value === null ? null : trim($value);
        if ($value === null || $value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            throw EventError::invalid(sprintf('%s fait %d caractères au plus.', $label, $max));
        }
        if (preg_match('/<\s*\/?\s*[a-z!]/i', $value)) {
            throw EventError::invalid(sprintf('%s ne peut pas contenir de HTML.', $label));
        }

        return $value;
    }

    public static function required(?string $value, int $max, string $label): string
    {
        return self::clean($value, $max, $label) ?? throw EventError::invalid(sprintf('%s est obligatoire.', $label));
    }
}
