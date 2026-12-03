<?php

namespace App\Validation;

use App\Entity\Characters;

/**
 * Normalisation des champs saisis dans les formulaires de membres et de mules.
 * Chaque méthode renvoie la valeur propre, ou null si elle est absente ou invalide.
 */
final class MemberFields
{
    /** Texte non vide après trim, 255 caractères au plus (taille des colonnes). */
    public static function text(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' || mb_strlen($value) > 255 ? null : $value;
    }

    /** Classe connue (insensible à la casse), renvoyée en minuscules. */
    public static function className(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = strtolower(trim($value));

        return in_array($value, Characters::CLASSES, true) ? $value : null;
    }
}
