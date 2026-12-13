<?php

namespace App\Tests\Dofusdb;

use App\Dofusdb\DungeonClassifier;
use App\Entity\Referential\DofusDungeon;
use App\Tests\Support\DofusdbReplay;
use PHPUnit\Framework\TestCase;

/** Le classement des 207 donjons de l'instantané du 11 décembre 2026 (spec 08, § 1). */
class DungeonClassifierTest extends TestCase
{
    public function testSnapshotClassification(): void
    {
        $raw = json_decode((string) file_get_contents(DofusdbReplay::DIR . '/dungeons.raw.json'), true)['data'];
        $kinds = DungeonClassifier::classify($raw);
        $count = array_count_values(array_column($kinds, 'kind'));

        $this->assertSame(207, count($kinds));
        $this->assertSame(132, $count[DofusDungeon::CLASSIQUE]);
        $this->assertSame(60, $count[DofusDungeon::EXPEDITION]);
        $this->assertSame(11, $count[DofusDungeon::AVENTURE]);
        $this->assertSame(4, $count[DofusDungeon::EVENEMENT]);
        $this->assertSame(40, count(array_filter($kinds, fn ($k) => $k['hasExpedition'])));

        foreach ($kinds as $id => $k) {
            if (in_array($k['kind'], [DofusDungeon::EXPEDITION, DofusDungeon::AVENTURE], true)) {
                $this->assertNotNull($k['baseId'], "Le donjon $id n'a pas trouvé son donjon de base.");
                $this->assertSame(DofusDungeon::CLASSIQUE, $kinds[$k['baseId']]['kind']);
            } else {
                $this->assertNull($k['baseId']);
            }
        }
    }

    public function testNameRules(): void
    {
        $kinds = DungeonClassifier::classify([
            ['id' => 1, 'name' => ['fr' => 'Cour du Bouftou Royal']],
            ['id' => 2, 'name' => ['fr' => 'Expédition de la Bravoure - Cour du Bouftou Royal']],
            ['id' => 3, 'name' => ['fr' => 'Pinacle du Temple']],
            ['id' => 4, 'name' => ['fr' => 'Pinacle du Temple (Aventure)']],
            ['id' => 5, 'name' => ['fr' => 'Donjon de Nowel']],
        ]);

        $this->assertSame(['kind' => DofusDungeon::CLASSIQUE, 'baseId' => null, 'hasExpedition' => true], $kinds[1]);
        $this->assertSame(['kind' => DofusDungeon::EXPEDITION, 'baseId' => 1, 'hasExpedition' => false], $kinds[2]);
        $this->assertSame(['kind' => DofusDungeon::CLASSIQUE, 'baseId' => null, 'hasExpedition' => false], $kinds[3], 'Un donjon « (Aventure) » ne donne pas d\'Expédition.');
        $this->assertSame(DofusDungeon::AVENTURE, $kinds[4]['kind']);
        $this->assertSame(3, $kinds[4]['baseId']);
        $this->assertSame(DofusDungeon::EVENEMENT, $kinds[5]['kind']);
    }
}
