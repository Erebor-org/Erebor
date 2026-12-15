<?php

namespace App\Taverne\Game;

/**
 * Le retour d'une colonne (spec 10, § 5) : vert (identique), orange (partiel), rouge, et une
 * flèche quand la réponse est plus haute ou plus basse que l'essai.
 */
final class Feedback
{
    public const GOOD = 'GOOD';
    public const PARTIAL = 'PARTIAL';
    public const BAD = 'BAD';
    public const UP = 'UP';     // la réponse est au-dessus
    public const DOWN = 'DOWN'; // la réponse est en dessous

    /** @return array{value: mixed, state: string, arrow: ?string} */
    public static function cell(mixed $value, string $state, ?string $arrow = null): array
    {
        return ['value' => $value, 'state' => $state, 'arrow' => $arrow];
    }

    /** Deux ensembles : identiques, une partie en commun, rien en commun. Deux ensembles vides sont identiques. */
    public static function sets(array $guess, array $answer): string
    {
        $g = array_values(array_unique($guess));
        $a = array_values(array_unique($answer));
        sort($g);
        sort($a);
        if ($g === $a) {
            return self::GOOD;
        }

        return array_intersect($g, $a) !== [] ? self::PARTIAL : self::BAD;
    }

    /** Deux nombres (ou valeurs ordonnées) : égal, sinon une flèche vers la réponse. */
    public static function compare(int|string $guess, int|string $answer): array
    {
        if ($guess === $answer) {
            return [self::GOOD, null];
        }

        return [self::BAD, $answer > $guess ? self::UP : self::DOWN];
    }

    /** Première lettre, en majuscule, sans accent ni article ignoré. */
    public static function firstLetter(string $name): string
    {
        $letter = mb_strtoupper(mb_substr(trim($name), 0, 1));

        return strtr($letter, ['É' => 'E', 'È' => 'E', 'Ê' => 'E', 'À' => 'A', 'Â' => 'A', 'Î' => 'I', 'Ô' => 'O', 'Û' => 'U', 'Ç' => 'C']);
    }

    /** Pour comparer des noms : minuscules, sans accents. */
    public static function fold(string $s): string
    {
        $s = mb_strtolower(trim($s));

        return strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae', '’' => "'"]);
    }

    /**
     * Pour rapprocher une saisie libre d'un nom (Panoplie, spec 10.1, § 4) : fold(), puis les
     * apostrophes et les tirets deviennent des espaces, les espaces multiples sont réduits et ceux
     * des bords retirés. « Amulette  du Bouftou-Royal » → « amulette du bouftou royal ».
     */
    public static function loose(string $s): string
    {
        $s = str_replace(["'", '‘', '`', '-', '‐', '–', '—'], ' ', self::fold($s));

        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    /** La même chose en SQL (PostgreSQL), sur une expression. */
    public static function foldSql(string $expr): string
    {
        // lower() ne touche pas les lettres accentuées selon la collation : on les traduit toutes.
        return sprintf("replace(replace(translate(lower(%s), 'àâäéèêëîïôöùûüçÀÂÄÉÈÊËÎÏÔÖÙÛÜÇŒÆ’', 'aaaeeeeiioouuucaaaeeeeiioouuucœæ'''), 'œ', 'oe'), 'æ', 'ae')", $expr);
    }
}
