<?php

namespace App\Dofusdb;

use App\Taverne\TaverneVocabulary;

/**
 * Le type et les niveaux d'un monstre de dofusdb (spec 10, § 1 ; plan de l'étape 0, § 2).
 *
 * dofusdb ne marque aucun monstre `isBounty`, et `isQuestMonster` est vrai pour plus de la moitié
 * du bestiaire : les recherchés et les monstres de quête se reconnaissent à leur **famille**
 * (« Avis de recherche… », « Monstres de quête… »), dont le nom est stable d'une version à l'autre.
 */
final class MonsterRules
{
    public const WANTED_RACE_PREFIX = 'Avis de recherche';
    public const QUEST_RACE_PREFIX = 'Monstres de quête';

    /**
     * Dans l'ordre de priorité de la spec : ARCHI, AVIS, BOSS, QUETE, MONSTRE.
     *
     * @param array<string, mixed> $monster      l'entrée dofusdb (`isMiniBoss`, `isBoss`, `isBounty`)
     * @param string|null          $raceName     le nom français de sa famille
     * @param bool                 $dungeonBoss  boss d'un donjon du référentiel
     */
    public static function type(array $monster, ?string $raceName, bool $dungeonBoss): string
    {
        $raceName = trim((string) $raceName);

        return match (true) {
            (bool) ($monster['isMiniBoss'] ?? false) => TaverneVocabulary::MONSTER_ARCHI,
            (bool) ($monster['isBounty'] ?? false), str_starts_with($raceName, self::WANTED_RACE_PREFIX) => TaverneVocabulary::MONSTER_AVIS,
            (bool) ($monster['isBoss'] ?? false), $dungeonBoss => TaverneVocabulary::MONSTER_BOSS,
            str_starts_with($raceName, self::QUEST_RACE_PREFIX) => TaverneVocabulary::MONSTER_QUETE,
            default => TaverneVocabulary::MONSTER_MONSTRE,
        };
    }

    /**
     * Le niveau du plus petit et du plus grand grade, ou [null, null] sans grade.
     *
     * @param array<array<string, mixed>> $grades
     * @return array{0: ?int, 1: ?int}
     */
    public static function levels(array $grades): array
    {
        $levels = array_values(array_filter(array_map(fn ($g) => isset($g['level']) ? (int) $g['level'] : null, $grades), fn ($l) => $l !== null && $l > 0));

        return $levels === [] ? [null, null] : [min($levels), max($levels)];
    }

    /**
     * Tirable dans les jeux : montré dans le bestiaire, avec un grade, et une image dans le pack
     * (il en faut une pour la silhouette et l'affiche).
     *
     * @param array<string, mixed> $monster
     */
    public static function visible(array $monster, ?int $levelMin, bool $hasImage): bool
    {
        return !($monster['hideInBestiary'] ?? false) && $levelMin !== null && $hasImage;
    }

    /**
     * Les objets qu'il laisse, sans doublon, dans l'ordre de dofusdb.
     *
     * @param array<array<string, mixed>> $drops
     * @return int[]
     */
    public static function drops(array $drops): array
    {
        $ids = [];
        foreach ($drops as $drop) {
            if (isset($drop['objectId'])) {
                $ids[(int) $drop['objectId']] = true;
            }
        }

        return array_keys($ids);
    }
}
