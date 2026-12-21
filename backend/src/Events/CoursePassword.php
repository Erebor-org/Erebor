<?php

namespace App\Events;

use Symfony\Component\String\UnicodeString;

/**
 * Le mot de passe d'une étape (spec 12.2 § 3) : comparé sans majuscules, accents, espaces ni
 * ponctuation (« Rouleau », « rouleau », « ROULEAU ! » sont bons). Il ne reste que les lettres et
 * les chiffres en ASCII ; un mot de passe vide après coup ne vaut rien.
 */
final class CoursePassword
{
    public static function normalize(string $text): string
    {
        $ascii = (new UnicodeString($text))->ascii()->lower()->toString();

        return preg_replace('/[^a-z0-9]+/', '', $ascii) ?? '';
    }

    public static function matches(?string $expected, string $typed): bool
    {
        if ($expected === null) {
            return false;
        }
        $expected = self::normalize($expected);

        return $expected !== '' && hash_equals($expected, self::normalize($typed));
    }
}
