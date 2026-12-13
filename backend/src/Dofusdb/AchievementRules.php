<?php

namespace App\Dofusdb;

/**
 * Les règles des succès des donjons classiques (spec 08, § 1) :
 * - la simple Victoire (un nom sans parenthèses, « Cour du Bouftou Royal ») n'est pas gardée ;
 * - un succès rattaché à plusieurs donjons ne reste que sur celui dont la liste de succès est la
 *   plus courte (cas connu : la Tempête de l'Eliocalypse, qui reprend ceux des Cavaliers) ;
 * - le nom court est le texte entre parenthèses, avec une majuscule initiale ; dans un donjon à
 *   plusieurs boss, où deux succès ont le même nom court, il devient « Boss · Nom court » ;
 * - la description est celle du challenge `[challenge,N]` quand il y en a un, avec ses paramètres
 *   remplis (`{0}` : le monstre visé, `{1}` : le nombre de tours) ou « … » à défaut, et ses listes
 *   à puces mises en ligne.
 */
final class AchievementRules
{
    public const MISSING = '…';

    public static function isVictory(string $name): bool
    {
        return !str_contains($name, '(');
    }

    /** « Bouftou Royal (Duo) » → « Duo » ; « Pinacle du Temple (5 améliorations) » → « 5 améliorations ». */
    public static function shortName(string $name): string
    {
        if (!preg_match('/\(([^()]*)\)\s*$/u', $name, $m)) {
            return self::ucfirst(trim($name));
        }

        return self::ucfirst(trim($m[1]));
    }

    /** « Tengu Givrefoux (Duo) » → « Tengu Givrefoux ». */
    public static function bossPart(string $name): string
    {
        return trim((string) preg_replace('/\s*\([^()]*\)\s*$/u', '', $name));
    }

    /**
     * Répartit les succès entre les donjons classiques.
     *
     * @param array<int, int[]>                  $listsByDungeon id du donjon => ses id de succès (ordre de dofusdb)
     * @param array<int, array<string, mixed>>   $achievements   succès bruts par id
     *
     * @return array<int, int[]> id du donjon => id des succès gardés, dans l'ordre de dofusdb
     */
    public static function assign(array $listsByDungeon, array $achievements): array
    {
        $owners = [];
        foreach ($listsByDungeon as $dungeonId => $ids) {
            foreach (array_unique($ids) as $id) {
                $owners[$id][] = $dungeonId;
            }
        }

        $kept = [];
        foreach ($listsByDungeon as $dungeonId => $ids) {
            $kept[$dungeonId] = [];
            foreach (array_unique($ids) as $id) {
                $raw = $achievements[$id] ?? null;
                if ($raw === null || self::isVictory(self::frName($raw))) {
                    continue;
                }
                if (self::owner($owners[$id], $listsByDungeon) !== $dungeonId) {
                    continue;
                }
                $kept[$dungeonId][] = $id;
            }
        }

        return $kept;
    }

    /**
     * Les noms affichés des succès gardés d'un donjon.
     *
     * @param array<int, array<string, mixed>> $achievements succès bruts du donjon, par id
     *
     * @return array<int, string>
     */
    public static function displayNames(array $achievements): array
    {
        $shorts = [];
        foreach ($achievements as $id => $raw) {
            $shorts[$id] = self::shortName(self::frName($raw));
        }
        $severalBosses = count(array_unique(array_map('mb_strtolower', $shorts))) < count($shorts);
        if (!$severalBosses) {
            return $shorts;
        }

        $names = [];
        foreach ($achievements as $id => $raw) {
            $boss = self::bossPart(self::frName($raw));
            $names[$id] = $boss !== '' ? $boss . ' · ' . $shorts[$id] : $shorts[$id];
        }

        return $names;
    }

    /** L'id du challenge cité par la description d'un succès (« … [challenge,121]. »), ou null. */
    public static function challengeId(?string $achievementDescription): ?int
    {
        return $achievementDescription !== null && preg_match('/\[challenge,(\d+)\]/', $achievementDescription, $m)
            ? (int) $m[1]
            : null;
    }

    /**
     * La description affichée : celle du challenge si on l'a, sinon celle du succès.
     *
     * @param array<string, mixed>|null $challenge  challenge brut (description, targetMonsterId, completionCriterion)
     * @param array<int, string>        $monsterNames noms des monstres par id
     */
    public static function description(?string $achievementDescription, ?array $challenge, array $monsterNames): ?string
    {
        if ($challenge !== null && ($text = $challenge['description']['fr'] ?? null)) {
            $target = isset($challenge['targetMonsterId']) ? ($monsterNames[(int) $challenge['targetMonsterId']] ?? null) : null;
            $turns = preg_match('/\bST<(\d+)/', (string) ($challenge['completionCriterion'] ?? ''), $m) ? $m[1] : null;
            $text = preg_replace_callback('/\{(\d+)\}/', function (array $p) use ($target, $turns) {
                return match ($p[1]) {
                    '0' => $target ?? self::MISSING,
                    '1' => $turns ?? self::MISSING,
                    default => self::MISSING,
                };
            }, $text);

            return self::inline($text);
        }

        if ($achievementDescription === null || trim($achievementDescription) === '') {
            return null;
        }
        // Sans challenge connu, on ne laisse pas la balise brute dans le texte.
        $text = preg_replace('/\s*\[challenge,\d+\]/', '', $achievementDescription);

        return self::inline((string) preg_replace('/\{\d+\}/', self::MISSING, $text));
    }

    /**
     * Met les listes à puces en ligne et les paragraphes bout à bout :
     * « éléments suivants :\n• des poisons,\n• des pièges. » → « éléments suivants : des poisons, des pièges. »
     */
    public static function inline(string $text): string
    {
        $out = '';
        $items = [];
        $flush = function () use (&$out, &$items): void {
            if ($items !== []) {
                $out = rtrim($out) . ' ' . implode(', ', $items);
                $items = [];
            }
        };

        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            // Puce « • », « · », « * », ou tiret suivi d'une espace (« -50 % » n'est pas une puce).
            if (preg_match('/^(?:[•·*]|-(?=\s))\s*(.+)$/u', $line, $m)) {
                $item = trim($m[1]);
                // La virgule ou le point-virgule de fin d'élément est remis par la jonction.
                $items[] = preg_replace('/[,;]$/u', '', $item);
                continue;
            }
            $flush();
            $out = $out === '' ? $line : rtrim($out) . ' ' . $line;
        }
        $flush();

        return trim((string) preg_replace('/[ \t]{2,}/', ' ', $out));
    }

    /** @param array<string, mixed> $raw */
    public static function frName(array $raw): string
    {
        return trim((string) ($raw['name']['fr'] ?? ''));
    }

    /**
     * Le donjon qui garde un succès partagé : la liste la plus courte, puis le plus petit id.
     *
     * @param int[]             $dungeonIds
     * @param array<int, int[]> $lists
     */
    private static function owner(array $dungeonIds, array $lists): int
    {
        usort($dungeonIds, fn (int $a, int $b) => [count(array_unique($lists[$a])), $a] <=> [count(array_unique($lists[$b])), $b]);

        return $dungeonIds[0];
    }

    private static function ucfirst(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }
}
