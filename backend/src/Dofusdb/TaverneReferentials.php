<?php

namespace App\Dofusdb;

use App\Dofus\DofusAssets;
use Doctrine\DBAL\Connection;

/**
 * Les référentiels de la Taverne copiés de dofusdb (spec 10, § 3 et § 11) : bestiaire, classes et
 * sorts, objets (panoplies, recettes), ornements. Seuls les champs utiles sont lus ; aucune
 * adresse d'image de dofusdb n'est gardée (les images viennent du pack).
 */
final class TaverneReferentials
{
    public function __construct(
        private readonly Connection $db,
        private readonly DofusdbClient $client,
        private readonly ReferentialUpsert $upsert,
        private readonly DofusAssets $assets,
    ) {
    }

    /**
     * Zones, sous-zones, super-familles, familles et monstres. Les donjons doivent être en base
     * (leurs boss sont des BOSS, et chaque boss garde son donjon).
     *
     * @param array<array<string, mixed>> $rawDungeons les donjons bruts de dofusdb
     */
    public function bestiary(SyncReport $report, \DateTimeImmutable $now, array $rawDungeons): void
    {
        $areas = [];
        foreach ($this->client->all('areas', ['name']) as $a) {
            $areas[(int) $a['id']] = ['name' => self::fr($a['name'] ?? null)];
        }
        $this->upsert->run($report, 'dofus_area', 'id', ['name' => 'text'], $areas, $now, false);

        $subareaArea = [];
        $subareas = [];
        foreach ($this->client->all('subareas', ['name', 'areaId']) as $s) {
            $areaId = isset($s['areaId']) ? (int) $s['areaId'] : null;
            $subareaArea[(int) $s['id']] = $areaId;
            $subareas[(int) $s['id']] = ['name' => self::fr($s['name'] ?? null), 'area_id' => $areaId];
        }
        $this->upsert->run($report, 'dofus_subarea', 'id', ['name' => 'text', 'area_id' => 'int'], $subareas, $now);

        $superRaces = [];
        foreach ($this->client->all('monster-super-races', ['name']) as $r) {
            $superRaces[(int) $r['id']] = ['name' => self::fr($r['name'] ?? null)];
        }
        $this->upsert->run($report, 'dofus_monster_super_race', 'id', ['name' => 'text'], $superRaces, $now);

        $races = [];
        foreach ($this->client->all('monster-races', ['name', 'superRaceId']) as $r) {
            $races[(int) $r['id']] = ['name' => self::fr($r['name'] ?? null), 'super_race_id' => isset($r['superRaceId']) ? (int) $r['superRaceId'] : null];
        }
        $this->upsert->run($report, 'dofus_monster_race', 'id', ['name' => 'text', 'super_race_id' => 'int'], $races, $now);

        // Les boss de donjon : tous ceux de la liste, avec leur donjon (le premier qui les cite).
        $dungeonOf = [];
        foreach ($rawDungeons as $d) {
            foreach ($d['bosses'] ?? [] as $bossId) {
                $dungeonOf[(int) $bossId] ??= (int) $d['id'];
            }
        }
        $knownDungeons = array_flip(array_map('intval', $this->db->fetchFirstColumn('SELECT id FROM dofus_dungeon')));

        $monsters = [];
        $fields = ['name', 'gfxId', 'race', 'grades.level', 'subareas', 'drops.objectId', 'isBoss', 'isMiniBoss', 'isQuestMonster', 'isBounty', 'hideInBestiary'];
        foreach ($this->client->all('monsters', $fields) as $m) {
            $id = (int) $m['id'];
            $raceId = isset($m['race']) ? (int) $m['race'] : null;
            $race = $raceId !== null ? ($races[$raceId] ?? null) : null;
            $dungeonId = isset($dungeonOf[$id], $knownDungeons[$dungeonOf[$id]]) ? $dungeonOf[$id] : null;
            [$min, $max] = MonsterRules::levels($m['grades'] ?? []);
            $gfx = isset($m['gfxId']) ? (int) $m['gfxId'] : null;
            $subareaIds = array_values(array_unique(array_map('intval', $m['subareas'] ?? [])));
            sort($subareaIds);
            $areaIds = array_values(array_unique(array_filter(array_map(fn ($s) => $subareaArea[$s] ?? null, $subareaIds), fn ($a) => $a !== null)));
            sort($areaIds);
            $monsters[$id] = [
                'name' => self::fr($m['name'] ?? null),
                'gfx_id' => $gfx,
                'race_id' => $raceId,
                'super_race_id' => $race['super_race_id'] ?? null,
                'level_min' => $min,
                'level_max' => $max,
                'type' => MonsterRules::type($m, $race['name'] ?? null, isset($dungeonOf[$id])),
                'area_ids' => $areaIds,
                'subarea_ids' => $subareaIds,
                'dungeon_id' => $dungeonId,
                'drops' => MonsterRules::drops($m['drops'] ?? []),
                'is_visible' => MonsterRules::visible($m, $min, $gfx !== null && $this->assets->has(sprintf('images/monsters/%d.webp', $gfx))),
            ];
        }
        $this->upsert->run($report, 'dofus_monster', 'id', [
            'name' => 'text', 'gfx_id' => 'int', 'race_id' => 'int', 'super_race_id' => 'int', 'level_min' => 'smallint',
            'level_max' => 'smallint', 'type' => 'text', 'area_ids' => 'jsonb', 'subarea_ids' => 'jsonb', 'dungeon_id' => 'int',
            'drops' => 'jsonb', 'is_visible' => 'boolean',
        ], $monsters, $now);

        foreach ($this->db->fetchAllKeyValue('SELECT type, count(*) FROM dofus_monster WHERE is_active AND is_visible GROUP BY type ORDER BY type') as $type => $n) {
            $report->fact('Monstres tirables : ' . $type, (int) $n);
        }
        if ($this->assets->version() === null) {
            $report->warn('Pack des visuels du jeu absent : aucun monstre n\'est tirable (il faut une image pour la silhouette).');
        }
    }

    /** Les classes et leurs sorts. */
    public function breeds(SyncReport $report, \DateTimeImmutable $now): void
    {
        $breeds = [];
        $spellBreed = [];
        foreach ($this->client->all('breeds', ['shortName', 'breedSpellsId']) as $b) {
            $spellIds = array_values(array_map('intval', $b['breedSpellsId'] ?? []));
            $name = self::fr($b['shortName'] ?? null);
            $breeds[(int) $b['id']] = ['name' => $name, 'short_name' => $name, 'spell_ids' => $spellIds];
            foreach ($spellIds as $spellId) {
                $spellBreed[$spellId] ??= (int) $b['id'];
            }
        }
        $this->upsert->run($report, 'dofus_breed', 'id', ['name' => 'text', 'short_name' => 'text', 'spell_ids' => 'jsonb'], $breeds, $now);

        $raw = $this->client->byIds('spells', array_keys($spellBreed), ['name', 'iconId', 'description', 'order', 'spellLevels']);
        // Le grade 1 de chaque sort : coût en PA, niveau d'obtention, éléments de dommages.
        $firstLevel = [];
        foreach ($raw as $id => $s) {
            if (isset($s['spellLevels'][0])) {
                $firstLevel[(int) $s['spellLevels'][0]] = $id;
            }
        }
        $grades = [];
        foreach ($this->client->byIds('spell-levels', array_keys($firstLevel), ['spellId', 'apCost', 'minPlayerLevel', 'effects']) as $levelId => $l) {
            $grades[$firstLevel[$levelId]] = $l;
        }
        $spells = [];
        foreach ($raw as $id => $s) {
            $g = $grades[$id] ?? [];
            $spells[$id] = [
                'name' => self::fr($s['name'] ?? null),
                'icon_id' => isset($s['iconId']) ? (int) $s['iconId'] : null,
                'breed_id' => $spellBreed[$id],
                'description' => self::fr($s['description'] ?? null) ?: null,
                'ap_cost' => isset($g['apCost']) ? (int) $g['apCost'] : null,
                'min_level' => isset($g['minPlayerLevel']) ? (int) $g['minPlayerLevel'] : null,
                'spell_order' => isset($s['order']) ? (int) $s['order'] : null,
                'elements' => self::elements($g['effects'] ?? []),
            ];
        }
        $this->upsert->run($report, 'dofus_spell', 'id', ['name' => 'text', 'icon_id' => 'int', 'breed_id' => 'int', 'description' => 'text', 'ap_cost' => 'smallint', 'min_level' => 'smallint', 'spell_order' => 'smallint', 'elements' => 'jsonb'], $spells, $now);
        $report->fact('Sorts de classe', count($spells));
    }

    /**
     * Les éléments de dommages d'un grade de sort, dans l'ordre du jeu : effets « dommages » (96 à
     * 100) et « vol de vie » (91 à 95), Eau, Terre, Air, Feu, Neutre.
     *
     * @param array<int, array<string, mixed>> $effects
     *
     * @return string[]
     */
    public static function elements(array $effects): array
    {
        $names = [0 => 'Eau', 1 => 'Terre', 2 => 'Air', 3 => 'Feu', 4 => 'Neutre'];
        $found = [];
        foreach ($effects as $e) {
            $id = (int) ($e['effectId'] ?? 0);
            if ($id >= 91 && $id <= 100) {
                $found[($id - 91) % 5] = true;
            }
        }
        ksort($found);

        return array_values(array_map(fn ($k) => $names[$k], array_keys($found)));
    }

    /** Les objets, leurs types, les panoplies (leurs pièces se lisent sur les objets) et les recettes. */
    public function items(SyncReport $report, \DateTimeImmutable $now): void
    {
        $types = [];
        foreach ($this->client->all('item-types', ['name', 'superTypeId']) as $t) {
            $types[(int) $t['id']] = ['name' => self::fr($t['name'] ?? null), 'super_type_id' => isset($t['superTypeId']) ? (int) $t['superTypeId'] : null];
        }
        $this->upsert->run($report, 'dofus_item_type', 'id', ['name' => 'text', 'super_type_id' => 'int'], $types, $now);

        $items = [];
        $setItems = [];
        foreach ($this->client->all('items', ['name', 'iconId', 'typeId', 'level', 'itemSetId']) as $i) {
            $id = (int) $i['id'];
            $setId = isset($i['itemSetId']) && (int) $i['itemSetId'] > 0 ? (int) $i['itemSetId'] : null;
            $items[$id] = [
                'name' => self::fr($i['name'] ?? null),
                'icon_id' => isset($i['iconId']) ? (int) $i['iconId'] : null,
                'type_id' => isset($i['typeId']) ? (int) $i['typeId'] : null,
                'level' => isset($i['level']) ? (int) $i['level'] : null,
                'set_id' => $setId,
            ];
            if ($setId !== null) {
                $setItems[$setId][] = $id;
            }
        }
        $this->upsert->run($report, 'dofus_item', 'id', ['name' => 'text', 'icon_id' => 'int', 'type_id' => 'int', 'level' => 'smallint', 'set_id' => 'int'], $items, $now);

        $sets = [];
        foreach ($this->client->all('item-sets', ['name', 'level']) as $s) {
            $ids = $setItems[(int) $s['id']] ?? [];
            sort($ids);
            $sets[(int) $s['id']] = ['name' => self::fr($s['name'] ?? null), 'item_ids' => $ids, 'level' => isset($s['level']) ? (int) $s['level'] : null];
        }
        $this->upsert->run($report, 'dofus_item_set', 'id', ['name' => 'text', 'item_ids' => 'jsonb', 'level' => 'smallint'], $sets, $now);

        $recipes = [];
        foreach ($this->client->all('recipes', ['resultId', 'jobId', 'ingredientIds', 'quantities']) as $r) {
            $ingredients = [];
            foreach (array_values($r['ingredientIds'] ?? []) as $n => $itemId) {
                $ingredients[] = ['itemId' => (int) $itemId, 'qty' => (int) ($r['quantities'][$n] ?? 1)];
            }
            $recipes[(int) ($r['resultId'] ?? $r['id'])] = ['job_id' => isset($r['jobId']) ? (int) $r['jobId'] : null, 'ingredients' => $ingredients];
        }
        $this->upsert->run($report, 'dofus_recipe', 'result_id', ['job_id' => 'int', 'ingredients' => 'jsonb'], $recipes, $now);
    }

    /** Les ornements : id dofusdb (ligues de Kolizéum) et asset_id (dossier du pack). */
    public function ornaments(SyncReport $report, \DateTimeImmutable $now): void
    {
        $ornaments = [];
        foreach ($this->client->all('ornaments', ['assetId', 'iconId', 'name']) as $o) {
            $ornaments[(int) $o['id']] = [
                'asset_id' => (int) ($o['assetId'] ?? 0),
                'icon_id' => isset($o['iconId']) ? (int) $o['iconId'] : null,
                'name' => self::fr($o['name'] ?? null),
            ];
        }
        $this->upsert->run($report, 'dofus_ornament', 'id', ['asset_id' => 'int', 'icon_id' => 'int', 'name' => 'text'], $ornaments, $now);
    }

    private static function fr(mixed $value): string
    {
        return trim((string) (is_array($value) ? ($value['fr'] ?? '') : ($value ?? '')));
    }
}
