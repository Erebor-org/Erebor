<?php

namespace App\Tests\Dofusdb;

use App\Dofus\DofusAssets;
use App\Dofusdb\DofusdbClient;
use App\Dofusdb\DofusdbSynchronizer;
use App\Dofusdb\MonsterRules;
use App\Dofusdb\ReferentialUpsert;
use App\Dofusdb\SyncReport;
use App\Dofusdb\TaverneReferentials;
use App\Taverne\TaverneVocabulary as V;
use App\Tests\DatabaseTestCase;
use App\Tests\Support\DofusdbReplay;

/**
 * La synchro dofusdb étendue de la Taverne (spec 10, § 3 et § 11) sur un petit bestiaire écrit à
 * la main : types de monstre, visibilité (image du pack), zones, idempotence, désactivation,
 * classes et sorts, objets et panoplies, recettes, ornements.
 */
class TaverneSyncTest extends DatabaseTestCase
{
    private const PARTS = [DofusdbSynchronizer::DUNGEONS, DofusdbSynchronizer::BESTIARY, DofusdbSynchronizer::BREEDS, DofusdbSynchronizer::ITEMS, DofusdbSynchronizer::ORNAMENTS];

    private string $pack;

    protected function setUp(): void
    {
        parent::setUp();
        // Un pack minimal : les images de trois monstres seulement.
        $this->pack = sys_get_temp_dir() . '/erebor-pack-' . bin2hex(random_bytes(4));
        mkdir($this->pack . '/images/monsters', 0775, true);
        file_put_contents($this->pack . '/VERSION', 'test');
        foreach ([1001, 1002, 1003, 1004, 1006] as $gfx) {
            file_put_contents(sprintf('%s/images/monsters/%d.webp', $this->pack, $gfx), 'x');
        }
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->pack));
        parent::tearDown();
    }

    private function replay(): DofusdbReplay
    {
        $name = fn (string $fr) => ['fr' => $fr, 'en' => 'x'];

        return (new DofusdbReplay())
            ->with('areas', [['id' => 0, 'name' => $name('Amakna')], ['id' => 1, 'name' => $name('Île des Wabbits')]])
            ->with('subareas', [
                ['id' => 10, 'areaId' => 0, 'name' => $name('Champs de Cania')],
                ['id' => 11, 'areaId' => 0, 'name' => $name('Village d\'Amakna')],
                ['id' => 12, 'areaId' => 1, 'name' => $name('Terrier du Wa Wabbit')],
            ])
            ->with('monster-super-races', [['id' => 3, 'name' => $name('Créatures d\'Amakna')], ['id' => 27, 'name' => $name('Monstres spéciaux')]])
            ->with('monster-races', [
                ['id' => 5, 'superRaceId' => 3, 'name' => $name('Bouftous')],
                ['id' => 32, 'superRaceId' => 27, 'name' => $name('Avis de recherche')],
                ['id' => 156, 'superRaceId' => 27, 'name' => $name('Avis de recherche de Sufokia')],
                ['id' => 50, 'superRaceId' => 27, 'name' => $name('Monstres de quête')],
            ])
            ->with('monsters', [
                // Boss d'un donjon du référentiel (le donjon 1 cite 147 en boss), sans isBoss.
                ['id' => 147, 'name' => $name('Bouftou Royal'), 'gfxId' => 1001, 'race' => 5, 'grades' => [['level' => 12], ['level' => 20]], 'subareas' => [11, 10], 'drops' => [['objectId' => 300], ['objectId' => 300], ['objectId' => 301]], 'isBoss' => false, 'isMiniBoss' => false, 'isQuestMonster' => false, 'isBounty' => false, 'hideInBestiary' => false],
                ['id' => 201, 'name' => $name('Bouftou d\'Halouine'), 'gfxId' => 1002, 'race' => 5, 'grades' => [['level' => 40]], 'subareas' => [12], 'drops' => [], 'isBoss' => false, 'isMiniBoss' => true, 'isQuestMonster' => true, 'isBounty' => false, 'hideInBestiary' => false],
                ['id' => 202, 'name' => $name('Bandit recherché'), 'gfxId' => 1003, 'race' => 156, 'grades' => [['level' => 60]], 'subareas' => [10], 'drops' => [], 'isBoss' => true, 'isMiniBoss' => false, 'isQuestMonster' => true, 'isBounty' => false, 'hideInBestiary' => false],
                ['id' => 203, 'name' => $name('Fantôme de quête'), 'gfxId' => 1004, 'race' => 50, 'grades' => [['level' => 5]], 'subareas' => [], 'drops' => [], 'isBoss' => false, 'isMiniBoss' => false, 'isQuestMonster' => true, 'isBounty' => false, 'hideInBestiary' => false],
                // Pas d'image dans le pack : non tirable.
                ['id' => 204, 'name' => $name('Bouftou'), 'gfxId' => 1005, 'race' => 5, 'grades' => [['level' => 1], ['level' => 5]], 'subareas' => [10], 'drops' => [], 'isBoss' => false, 'isMiniBoss' => false, 'isQuestMonster' => false, 'isBounty' => false, 'hideInBestiary' => false],
                // Caché du bestiaire : non tirable, même avec une image.
                ['id' => 205, 'name' => $name('Bouftou caché'), 'gfxId' => 1006, 'race' => 5, 'grades' => [['level' => 3]], 'subareas' => [10], 'drops' => [], 'isBoss' => false, 'isMiniBoss' => false, 'isQuestMonster' => false, 'isBounty' => false, 'hideInBestiary' => true],
            ])
            ->with('breeds', [['id' => 1, 'shortName' => $name('Féca'), 'breedSpellsId' => [12983, 12978]]])
            ->with('spells', [
                ['id' => 12983, 'name' => $name('Retour du Bâton'), 'iconId' => 12145, 'description' => $name('Retire de la Force.'), 'order' => 1, 'spellLevels' => [41001, 41002]],
                ['id' => 12978, 'name' => $name('Glyphe Agressif'), 'iconId' => 12140, 'description' => $name(''), 'order' => 12, 'spellLevels' => [41010]],
            ])
            // Grade 1 : PA, niveau, effets (97 dommages Terre, 94 vol de vie Feu ; 145 n'est pas un élément).
            ->with('spell-levels', [
                ['id' => 41001, 'spellId' => 12983, 'apCost' => 3, 'minPlayerLevel' => 1, 'effects' => [['effectId' => 145], ['effectId' => 97], ['effectId' => 94]]],
                ['id' => 41010, 'spellId' => 12978, 'apCost' => 2, 'minPlayerLevel' => 40, 'effects' => []],
            ])
            ->with('item-types', [
                ['id' => 1, 'superTypeId' => 1, 'name' => $name('Amulette')],
                ['id' => 16, 'superTypeId' => 10, 'name' => $name('Chapeau')],
            ])
            ->with('items', [
                ['id' => 2411, 'name' => $name('Amulette du Bouftou'), 'iconId' => 1, 'typeId' => 1, 'level' => 20, 'itemSetId' => 1],
                ['id' => 2414, 'name' => $name('Coiffe du Bouftou'), 'iconId' => 2, 'typeId' => 16, 'level' => 20, 'itemSetId' => 1],
                ['id' => 300, 'name' => $name('Laine de Bouftou'), 'iconId' => 3, 'typeId' => 15, 'level' => 1, 'itemSetId' => -1],
            ])
            ->with('item-sets', [['id' => 1, 'name' => $name('Panoplie du Bouftou'), 'level' => 20]])
            ->with('recipes', [['id' => 2411, 'resultId' => 2411, 'jobId' => 16, 'ingredientIds' => [300, 301], 'quantities' => [3, 1]]])
            ->with('ornaments', [
                ['id' => 13, 'assetId' => 1, 'iconId' => 0, 'name' => $name('Niveau 100')],
                ['id' => 127, 'assetId' => 127, 'iconId' => 120, 'name' => $name('Bronze')],
            ]);
    }

    private function sync(DofusdbReplay $replay, array $parts = self::PARTS): SyncReport
    {
        $client = new DofusdbClient($replay->client(), 0);
        $db = $this->em->getConnection();
        $assets = new DofusAssets($this->pack);
        $report = (new DofusdbSynchronizer($this->em, $client, $assets, new TaverneReferentials($db, $client, new ReferentialUpsert($db), $assets)))
            ->run($parts, false, sys_get_temp_dir());
        $this->em->clear();

        return $report;
    }

    /** @return array<string, mixed> */
    private function monster(int $id): array
    {
        $row = $this->em->getConnection()->fetchAssociative('SELECT * FROM dofus_monster WHERE id = ?', [$id]);
        $this->assertNotFalse($row, "monstre $id");
        foreach (['area_ids', 'subarea_ids', 'drops'] as $json) {
            $row[$json] = json_decode($row[$json], true);
        }

        return $row;
    }

    public function testMonsterTypesFollowThePriorityOfTheSpec(): void
    {
        $this->sync($this->replay());

        $this->assertSame(V::MONSTER_BOSS, $this->monster(147)['type'], 'boss d\'un donjon du référentiel');
        $this->assertSame(V::MONSTER_ARCHI, $this->monster(201)['type'], 'isMiniBoss l\'emporte sur tout');
        $this->assertSame(V::MONSTER_AVIS, $this->monster(202)['type'], 'famille « Avis de recherche… » avant isBoss');
        $this->assertSame(V::MONSTER_QUETE, $this->monster(203)['type'], 'famille « Monstres de quête »');
        $this->assertSame(V::MONSTER_MONSTRE, $this->monster(204)['type'], 'isQuestMonster seul ne suffit pas');
    }

    public function testMonsterFieldsAndVisibility(): void
    {
        $this->sync($this->replay());

        $boss = $this->monster(147);
        $this->assertSame([12, 20], [(int) $boss['level_min'], (int) $boss['level_max']]);
        $this->assertSame([10, 11], $boss['subarea_ids']);
        $this->assertSame([0], $boss['area_ids']);
        $this->assertSame(3, (int) $boss['super_race_id']);
        $this->assertSame(1, (int) $boss['dungeon_id']);
        $this->assertSame([300, 301], $boss['drops']);
        $this->assertTrue((bool) $boss['is_visible']);

        $this->assertFalse((bool) $this->monster(204)['is_visible'], 'sans image dans le pack');
        $this->assertFalse((bool) $this->monster(205)['is_visible'], 'caché du bestiaire');
        $this->assertSame([], $this->monster(203)['area_ids']);

        $areas = $this->em->getConnection()->fetchAllKeyValue('SELECT id, area_id FROM dofus_subarea ORDER BY id');
        $this->assertSame([10 => 0, 11 => 0, 12 => 1], array_map('intval', $areas));
        $this->assertSame('Île des Wabbits', $this->em->getConnection()->fetchOne('SELECT name FROM dofus_area WHERE id = 1'));
    }

    public function testNoDofusdbImageAddressIsStored(): void
    {
        $replay = $this->replay()->change('monsters', 147, fn (array $m) => $m + ['img' => 'https://api.dofusdb.fr/img/monsters/1001.png']);
        $this->sync($replay);

        foreach (['dofus_monster', 'dofus_ornament', 'dofus_item', 'dofus_spell'] as $table) {
            $dump = json_encode($this->em->getConnection()->fetchAllAssociative("SELECT * FROM $table"));
            $this->assertStringNotContainsString('dofusdb', (string) $dump, $table);
        }
    }

    public function testSyncIsIdempotentAndDeactivatesWhatDisappears(): void
    {
        $first = $this->sync($this->replay());
        $this->assertSame(6, $first->get('dofus_monster', SyncReport::CREATED));

        $second = $this->sync($this->replay());
        $this->assertFalse($second->hasChanges(), 'une seconde passe ne change rien');
        $this->assertSame(6, $second->get('dofus_monster', SyncReport::UNCHANGED));

        $renamed = $this->replay()->without('monsters', 205)->change('monsters', 204, fn (array $m) => ['name' => ['fr' => 'Bouftou des champs']] + $m);
        $third = $this->sync($renamed);
        $this->assertSame(1, $third->get('dofus_monster', SyncReport::UPDATED));
        $this->assertSame(1, $third->get('dofus_monster', SyncReport::DEACTIVATED));
        $this->assertSame('Bouftou des champs', $this->monster(204)['name']);
        $this->assertFalse((bool) $this->monster(205)['is_active'], 'désactivé, jamais supprimé');
    }

    public function testBreedsSpellsItemsSetsRecipesAndOrnaments(): void
    {
        $this->sync($this->replay());
        $db = $this->em->getConnection();

        $this->assertSame('Féca', $db->fetchOne('SELECT name FROM dofus_breed WHERE id = 1'));
        $this->assertSame([12983, 12978], json_decode((string) $db->fetchOne('SELECT spell_ids FROM dofus_breed WHERE id = 1'), true));
        $this->assertSame(['Retour du Bâton', '12145', '1', 'Retire de la Force.'], array_map('strval', array_values($db->fetchAssociative('SELECT name, icon_id, breed_id, description FROM dofus_spell WHERE id = 12983'))));
        $this->assertNull($db->fetchOne('SELECT description FROM dofus_spell WHERE id = 12978'), 'description vide = nulle');
        $this->assertSame(['3', '1', '1', '["Terre", "Feu"]'], array_map('strval', array_values($db->fetchAssociative('SELECT ap_cost, min_level, spell_order, elements FROM dofus_spell WHERE id = 12983'))), 'grade 1 : PA, niveau, rang, éléments dans l\'ordre du jeu');
        $this->assertSame(['2', '40', '12', '[]'], array_map('strval', array_values($db->fetchAssociative('SELECT ap_cost, min_level, spell_order, elements FROM dofus_spell WHERE id = 12978'))), 'sans dommages : aucun élément');
        $this->assertSame(['Chapeau', '10'], array_map('strval', array_values($db->fetchAssociative('SELECT name, super_type_id FROM dofus_item_type WHERE id = 16'))));

        $this->assertSame([2411, 2414], json_decode((string) $db->fetchOne('SELECT item_ids FROM dofus_item_set WHERE id = 1'), true), 'pièces lues sur les objets');
        $this->assertNull($db->fetchOne('SELECT set_id FROM dofus_item WHERE id = 300'), 'itemSetId -1 = sans panoplie');
        $this->assertEquals([['itemId' => 300, 'qty' => 3], ['itemId' => 301, 'qty' => 1]], json_decode((string) $db->fetchOne('SELECT ingredients FROM dofus_recipe WHERE result_id = 2411'), true));
        $this->assertSame(16, (int) $db->fetchOne('SELECT job_id FROM dofus_recipe WHERE result_id = 2411'));

        $this->assertSame(['127', 'Bronze'], array_map('strval', array_values($db->fetchAssociative('SELECT asset_id, name FROM dofus_ornament WHERE id = 127'))));
    }

    public function testRulesOnTheirOwn(): void
    {
        $this->assertSame([null, null], MonsterRules::levels([]));
        $this->assertSame([3, 9], MonsterRules::levels([['level' => 9], ['level' => 3], ['level' => 0]]));
        $this->assertFalse(MonsterRules::visible([], null, true), 'sans grade');
        $this->assertSame(V::MONSTER_AVIS, MonsterRules::type(['isBounty' => true, 'isBoss' => true], 'Bouftous', false));
    }
}
