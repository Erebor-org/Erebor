<?php

namespace App\Dofusdb;

use App\Entity\Referential\DofusDungeon;

/**
 * Le classement des donjons de dofusdb par leur nom (spec 08, § 1) :
 * - EXPEDITION : « Expédition - X », « Expédition de l'Audace - X », « Expédition de la Bravoure - X »,
 *   rattachée au donjon classique « X » ;
 * - AVENTURE : « X (Aventure) », rattaché au donjon « X » ;
 * - EVENEMENT : une liste tenue ici ;
 * - CLASSIQUE : tout le reste. Un classique a une Expédition si au moins une pointe vers lui.
 */
final class DungeonClassifier
{
    public const EXPEDITION_PREFIXES = ['Expédition - ', "Expédition de l'Audace - ", 'Expédition de la Bravoure - '];
    public const ADVENTURE_SUFFIX = ' (Aventure)';
    public const EVENTS = ['Donjon de Nowel', 'Caverne de Nowel', 'Maison du Papa Nowel', "Potager d'Halouine"];

    /**
     * @param array<array<string, mixed>> $dungeons les donjons bruts de dofusdb
     *
     * @return array<int, array{kind: string, baseId: ?int, hasExpedition: bool}> par id dofusdb
     */
    public static function classify(array $dungeons): array
    {
        $idsByName = [];
        foreach ($dungeons as $d) {
            $idsByName[self::name($d)][] = (int) $d['id'];
        }

        $result = [];
        foreach ($dungeons as $d) {
            $name = self::name($d);
            $kind = DofusDungeon::CLASSIQUE;
            $baseName = null;
            foreach (self::EXPEDITION_PREFIXES as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    $kind = DofusDungeon::EXPEDITION;
                    $baseName = trim(substr($name, strlen($prefix)));
                    break;
                }
            }
            if ($kind === DofusDungeon::CLASSIQUE && str_ends_with($name, self::ADVENTURE_SUFFIX)) {
                $kind = DofusDungeon::AVENTURE;
                $baseName = trim(substr($name, 0, -strlen(self::ADVENTURE_SUFFIX)));
            } elseif ($kind === DofusDungeon::CLASSIQUE && in_array($name, self::EVENTS, true)) {
                $kind = DofusDungeon::EVENEMENT;
            }
            $result[(int) $d['id']] = ['kind' => $kind, 'baseName' => $baseName, 'baseId' => null, 'hasExpedition' => false];
        }

        foreach ($result as $id => $entry) {
            if ($entry['baseName'] === null) {
                continue;
            }
            foreach ($idsByName[$entry['baseName']] ?? [] as $candidate) {
                if ($result[$candidate]['kind'] === DofusDungeon::CLASSIQUE) {
                    $result[$id]['baseId'] = $candidate;
                    if ($entry['kind'] === DofusDungeon::EXPEDITION) {
                        $result[$candidate]['hasExpedition'] = true;
                    }
                    break;
                }
            }
        }

        return array_map(fn (array $e) => [
            'kind' => $e['kind'],
            'baseId' => $e['baseId'],
            'hasExpedition' => $e['hasExpedition'],
        ], $result);
    }

    /** @param array<string, mixed> $dungeon */
    public static function name(array $dungeon): string
    {
        return trim((string) ($dungeon['name']['fr'] ?? ''));
    }
}
