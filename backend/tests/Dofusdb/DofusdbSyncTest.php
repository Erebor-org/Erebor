<?php

namespace App\Tests\Dofusdb;

use App\Dofus\DofusAssets;
use App\Dofusdb\DofusdbClient;
use App\Dofusdb\DofusdbSynchronizer;
use App\Dofusdb\ReferentialUpsert;
use App\Dofusdb\TaverneReferentials;
use App\Dofusdb\SyncReport;
use App\Entity\Referential\DofusAchievement;
use App\Entity\Referential\DofusDungeon;
use App\Entity\Referential\DofusJob;
use App\Tests\DatabaseTestCase;
use App\Tests\Support\DofusdbReplay;

/**
 * `app:dofusdb:sync` sur l'instantané du 11 décembre 2026, rejoué par un faux client HTTP
 * (spec 08, § 7) : exclusions, catégories, classement des donjons, succès, idempotence,
 * désactivation, images.
 */
class DofusdbSyncTest extends DatabaseTestCase
{
    private const DATA = [DofusdbSynchronizer::JOBS, DofusdbSynchronizer::DUNGEONS, DofusdbSynchronizer::ACHIEVEMENTS];

    private string $imagesDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->imagesDir = sys_get_temp_dir() . '/erebor-dofusdb-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->imagesDir)) {
            exec('rm -rf ' . escapeshellarg($this->imagesDir));
        }
        parent::tearDown();
    }

    private function sync(DofusdbReplay $replay, array $parts = self::DATA, bool $dryRun = false): SyncReport
    {
        $client = new DofusdbClient($replay->client(), 0);
        $synchronizer = new DofusdbSynchronizer($this->em, $client, new DofusAssets(null), new TaverneReferentials($this->em->getConnection(), $client, new ReferentialUpsert($this->em->getConnection()), new DofusAssets(null)));
        $report = $synchronizer->run($parts, $dryRun, $this->imagesDir);
        $this->em->clear();

        return $report;
    }

    private function countSql(string $sql): int
    {
        return (int) $this->em->getConnection()->fetchOne($sql);
    }

    public function testFixturesAreTheDocsSnapshot(): void
    {
        $docs = dirname(__DIR__, 3) . '/docs/design/donnees';
        if (!is_dir($docs)) {
            $this->markTestSkipped('docs/ n\'est pas visible depuis ce conteneur.');
        }
        $this->assertFileEquals($docs . '/dofusdb-jobs.raw.json', DofusdbReplay::DIR . '/jobs.raw.json');
        $this->assertFileEquals($docs . '/dofusdb-dungeons.raw.json', DofusdbReplay::DIR . '/dungeons.raw.json');
    }

    public function testJobs(): void
    {
        $report = $this->sync(new DofusdbReplay(), [DofusdbSynchronizer::JOBS]);

        $this->assertSame(20, $report->get('dofus_job', SyncReport::CREATED));
        $this->assertSame(20, $this->countSql('SELECT COUNT(*) FROM dofus_job WHERE is_active'));
        $this->assertSame(0, $this->countSql('SELECT COUNT(*) FROM dofus_job WHERE id IN (1, 75, 78)'), 'Base, Parchomage et Bestiologue sont exclus.');
        $this->assertSame(
            ['ARTISANAT' => 7, 'ELEVAGE' => 1, 'FORGEMAGIE' => 6, 'RECOLTE' => 6],
            array_map('intval', $this->em->getConnection()->fetchAllKeyValue('SELECT category, COUNT(*) FROM dofus_job GROUP BY category ORDER BY category'))
        );

        $joaillomage = $this->em->find(DofusJob::class, 63);
        $this->assertSame(16, $joaillomage->getCraftJob()?->getId(), 'Joaillomage améliore les objets du Bijoutier.');
        $this->assertSame(37, $joaillomage->getIconId());
        $this->assertNull($this->em->find(DofusJob::class, 26)->getCraftJob());
    }

    public function testDungeonsAndAchievementsMatchTheSnapshotFigures(): void
    {
        $report = $this->sync(new DofusdbReplay());

        $this->assertSame(207, $this->countSql('SELECT COUNT(*) FROM dofus_dungeon'));
        $this->assertSame(132, $this->countSql("SELECT COUNT(*) FROM dofus_dungeon WHERE kind = 'CLASSIQUE' AND is_active"));
        $this->assertSame(40, $this->countSql("SELECT COUNT(*) FROM dofus_dungeon WHERE kind = 'CLASSIQUE' AND has_expedition"));
        $this->assertSame(131, $this->countSql("SELECT COUNT(*) FROM dofus_dungeon WHERE kind = 'CLASSIQUE' AND boss_gfx_id IS NOT NULL"));
        $this->assertSame(580, $this->countSql('SELECT COUNT(*) FROM dofus_achievement WHERE is_active'));
        $this->assertSame(4, $this->countSql("SELECT COUNT(*) FROM dofus_dungeon d WHERE kind = 'CLASSIQUE' AND NOT EXISTS (SELECT 1 FROM dofus_achievement a WHERE a.dungeon_id = d.id)"));
        $this->assertSame(['Succès gardés' => 580, 'Donjons classiques sans succès' => 4], array_intersect_key($report->facts(), ['Succès gardés' => 0, 'Donjons classiques sans succès' => 0]));

        // Zone et boss.
        $court = $this->em->find(DofusDungeon::class, 1);
        $this->assertSame('Cour du Bouftou Royal', $court->getName());
        $this->assertSame('Astrub', $court->getArea()?->getName());
        $this->assertSame('Bouftou Royal', $court->getBossName());
        $this->assertSame(74, $court->getBossGfxId());
        $this->assertTrue($court->hasExpedition());
        $araknas = $this->em->find(DofusDungeon::class, 96);
        $this->assertNull($araknas->getBossGfxId(), 'Le Temple maudit d\'Araknas n\'a pas de boss.');

        // Les Expéditions pointent vers leur donjon classique.
        $this->assertSame(0, $this->countSql("SELECT COUNT(*) FROM dofus_dungeon WHERE kind IN ('EXPEDITION', 'AVENTURE') AND base_dungeon_id IS NULL"));

        // Pas de Victoire, rien sur la Tempête de l'Eliocalypse, noms des donjons à deux boss.
        $this->assertNull($this->em->find(DofusAchievement::class, 33), 'La Victoire de Kardorim n\'est pas gardée.');
        $this->assertSame(0, $this->countSql('SELECT COUNT(*) FROM dofus_achievement WHERE dungeon_id = 121'));
        $givrefoux = $this->em->getConnection()->fetchFirstColumn('SELECT short_name FROM dofus_achievement WHERE dungeon_id = 58 ORDER BY position');
        $this->assertContains('Tengu Givrefoux · Duo', $givrefoux);
        $this->assertContains('Fuji Givrefoux Nourricière · Duo', $givrefoux);
        $this->assertSame('Forme ultime', $this->em->find(DofusAchievement::class, 9156)->getShortName());

        // Challenge, paramètres remplis, puces en ligne.
        $duo = $this->em->find(DofusAchievement::class, 487);
        $this->assertSame('Duo', $duo->getShortName());
        $this->assertSame(102, $duo->getChallengeId());
        $this->assertStringContainsString('en moins de 20', (string) $duo->getDescription());
        $this->assertSame('Kardorim doit être achevé en premier.', $this->em->find(DofusAchievement::class, 574)->getDescription());
        $this->assertSame(0, $this->countSql("SELECT COUNT(*) FROM dofus_achievement WHERE description ~ '\\{[0-9]\\}' OR description LIKE '%[challenge,%' OR description LIKE '%•%' OR description LIKE E'%\\n%'"));
    }

    public function testSecondRunChangesNothing(): void
    {
        $this->sync(new DofusdbReplay());
        $syncedAt = $this->em->getConnection()->fetchOne('SELECT MAX(synced_at) FROM dofus_achievement');

        $report = $this->sync(new DofusdbReplay());

        $this->assertFalse($report->hasChanges(), 'Une seconde exécution ne change rien.');
        $this->assertSame(20, $report->get('dofus_job', SyncReport::UNCHANGED));
        $this->assertSame(207, $report->get('dofus_dungeon', SyncReport::UNCHANGED));
        $this->assertSame(580, $report->get('dofus_achievement', SyncReport::UNCHANGED));
        $this->assertSame($syncedAt, $this->em->getConnection()->fetchOne('SELECT MAX(synced_at) FROM dofus_achievement'));
    }

    public function testWhatDisappearsBecomesInactiveAndIsNeverDeleted(): void
    {
        $this->sync(new DofusdbReplay());

        $replay = (new DofusdbReplay())
            ->without('jobs', 2)          // Bûcheron
            ->change('dungeons', 1, function (array $d) {   // Cour du Bouftou Royal perd son Duo (490)
                $d['achievements'] = array_values(array_diff($d['achievements'], [490]));

                return $d;
            })
            ->without('dungeons', 90);   // Crypte de Kardorim
        $report = $this->sync($replay);

        $this->assertSame(1, $report->get('dofus_job', SyncReport::DEACTIVATED));
        $this->assertSame(1, $report->get('dofus_dungeon', SyncReport::DEACTIVATED));
        $this->assertFalse($this->em->find(DofusJob::class, 2)->isActive());
        $this->assertFalse($this->em->find(DofusDungeon::class, 90)->isActive());
        $this->assertFalse($this->em->find(DofusAchievement::class, 490)->isActive());
        $this->assertSame(0, $this->countSql('SELECT COUNT(*) FROM dofus_achievement WHERE dungeon_id = 90 AND is_active'));
        $this->assertSame(207, $this->countSql('SELECT COUNT(*) FROM dofus_dungeon'), 'Rien n\'est supprimé.');
    }

    public function testUnknownJobIsStoredInactiveWithAWarning(): void
    {
        $replay = (new DofusdbReplay())->change('jobs', 78, fn (array $j) => ['id' => 99, 'iconId' => 50, 'name' => ['fr' => 'Nouveau métier']] + $j);
        // Le 78 (exclu) devient 99 : inconnu du catalogue.
        $report = $this->sync($replay, [DofusdbSynchronizer::JOBS]);

        $job = $this->em->find(DofusJob::class, 99);
        $this->assertNotNull($job);
        $this->assertFalse($job->isActive());
        $this->assertNull($job->getCategory());
        $this->assertStringContainsString('Métier inconnu', implode(' ', $report->warnings()));
    }

    public function testDryRunWritesNothing(): void
    {
        $report = $this->sync(new DofusdbReplay(), [...self::DATA, DofusdbSynchronizer::IMAGES], true);

        $this->assertSame(580, $report->get('dofus_achievement', SyncReport::CREATED));
        $this->assertSame(0, $this->countSql('SELECT COUNT(*) FROM dofus_job'));
        $this->assertSame(0, $this->countSql('SELECT COUNT(*) FROM dofus_achievement'));
        $this->assertDirectoryDoesNotExist($this->imagesDir);
    }

    public function testImagesAreCopiedIntoTheFrontOnce(): void
    {
        $this->sync(new DofusdbReplay());
        $replay = new DofusdbReplay();
        $report = $this->sync($replay, [DofusdbSynchronizer::IMAGES]);

        $this->assertSame(['téléchargées' => 20, 'déjà là' => 0, 'introuvables' => 0], $report->images()['metiers']);
        // 131 donjons avec un boss, mais Guerre est le boss du Trône de Sang et de la Tempête de
        // l'Eliocalypse : 130 images différentes.
        $this->assertSame(130, $report->images()['donjons']['téléchargées']);
        $this->assertFileExists($this->imagesDir . '/metiers/63.png', 'Nommée par l\'id du métier.');
        $this->assertContains('img/jobs/37.png', $replay->calls, 'Lue par son iconId, en .png.');
        $this->assertFileExists($this->imagesDir . '/donjons/74.png', 'Nommée par le gfxId du boss.');

        $again = $this->sync(new DofusdbReplay(), [DofusdbSynchronizer::IMAGES]);
        $this->assertSame(20, $again->images()['metiers']['déjà là']);
        $this->assertSame(0, $again->images()['donjons']['téléchargées']);
    }

    public function testAchievementsNeedTheDungeons(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('--only=dungeons');
        $this->sync(new DofusdbReplay(), [DofusdbSynchronizer::ACHIEVEMENTS]);
    }
}
