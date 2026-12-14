<?php

namespace App\Dofusdb;

use App\Dofus\DofusAssets;
use App\Entity\Referential\DofusAchievement;
use App\Entity\Referential\DofusArea;
use App\Entity\Referential\DofusDungeon;
use App\Entity\Referential\DofusJob;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Copie les référentiels de dofusdb dans notre base, et les images dans le front
 * (spec 08, § 1). Idempotente : un upsert par id dofusdb, et ce qui disparaît de dofusdb est
 * désactivé (`is_active = false`), jamais supprimé. `syncedAt` ne bouge que si la ligne change.
 */
class DofusdbSynchronizer
{
    public const JOBS = 'jobs';
    public const DUNGEONS = 'dungeons';
    public const ACHIEVEMENTS = 'achievements';
    public const IMAGES = 'images';
    // La Taverne (lot 10) : bestiaire, classes et sorts, objets (panoplies, recettes), ornements.
    public const BESTIARY = 'bestiary';
    public const BREEDS = 'breeds';
    public const ITEMS = 'items';
    public const ORNAMENTS = 'ornaments';
    public const PARTS = [self::JOBS, self::DUNGEONS, self::ACHIEVEMENTS, self::BESTIARY, self::BREEDS, self::ITEMS, self::ORNAMENTS, self::IMAGES];

    /** @var array<array<string, mixed>>|null donjons bruts, lus une fois par exécution */
    private ?array $rawDungeons = null;

    private \DateTimeImmutable $now;

    public function __construct(
        private EntityManagerInterface $em,
        private DofusdbClient $client,
        private DofusAssets $assets,
        private TaverneReferentials $taverne,
    ) {
    }

    /**
     * @param string[] $parts     parmi PARTS, dans n'importe quel ordre
     * @param bool     $dryRun    tout calculer et compter, sans rien écrire (ni base ni images)
     * @param string   $imagesDir dossier `public/img` du front (sous-dossiers metiers/ et donjons/)
     */
    public function run(array $parts, bool $dryRun, string $imagesDir): SyncReport
    {
        $report = new SyncReport();
        $this->now = new \DateTimeImmutable();
        $this->rawDungeons = null;
        $parts = array_values(array_intersect(self::PARTS, $parts));

        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            if (in_array(self::JOBS, $parts, true)) {
                $this->syncJobs($report);
            }
            if (in_array(self::DUNGEONS, $parts, true)) {
                $this->syncDungeons($report);
            }
            if (in_array(self::ACHIEVEMENTS, $parts, true)) {
                $this->syncAchievements($report);
            }
            $this->em->flush();
            // Les référentiels de la Taverne s'écrivent en lot (DBAL), après les donjons.
            if (in_array(self::BESTIARY, $parts, true)) {
                $this->taverne->bestiary($report, $this->now, $this->rawDungeons());
            }
            if (in_array(self::BREEDS, $parts, true)) {
                $this->taverne->breeds($report, $this->now);
            }
            if (in_array(self::ITEMS, $parts, true)) {
                $this->taverne->items($report, $this->now);
            }
            if (in_array(self::ORNAMENTS, $parts, true)) {
                $this->taverne->ornaments($report, $this->now);
            }
            $dryRun ? $connection->rollBack() : $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            $this->em->clear();
            throw $e;
        }
        if ($dryRun) {
            $this->em->clear();
        }

        if (in_array(self::IMAGES, $parts, true)) {
            $dryRun
                ? $report->warn('Images : rien n\'est téléchargé avec --dry-run.')
                : $this->syncImages($report, $imagesDir);
        }

        return $report;
    }

    private function syncJobs(SyncReport $report): void
    {
        /** @var array<int, DofusJob> $jobs */
        $jobs = [];
        foreach ($this->em->getRepository(DofusJob::class)->findAll() as $job) {
            $jobs[$job->getId()] = $job;
        }

        $raw = $this->client->all('jobs');
        $status = [];
        foreach ($raw as $item) {
            $id = (int) $item['id'];
            if (JobCatalog::isExcluded($id)) {
                continue;
            }
            $entry = JobCatalog::entry($id);
            $name = trim((string) ($item['name']['fr'] ?? ''));
            if ($entry === null) {
                $report->warn(sprintf('Métier inconnu du catalogue : %d « %s ». Enregistré inactif : à classer dans JobCatalog.', $id, $name));
            }

            $isNew = !isset($jobs[$id]);
            if ($isNew) {
                $jobs[$id] = new DofusJob($id);
                $this->em->persist($jobs[$id]);
            }
            $job = $jobs[$id];
            $changed = $this->apply($isNew, [
                [fn () => $job->getName(), $name, fn ($v) => $job->setName($v)],
                [fn () => $job->getCategory(), $entry['category'] ?? null, fn ($v) => $job->setCategory($v)],
                [fn () => $job->getIconId(), isset($item['iconId']) ? (int) $item['iconId'] : null, fn ($v) => $job->setIconId($v)],
                [fn () => $job->getPosition(), $entry['position'] ?? 100, fn ($v) => $job->setPosition($v)],
                [fn () => $job->isActive(), $entry !== null, fn ($v) => $job->setIsActive($v)],
            ]);
            $status[$id] = $isNew ? SyncReport::CREATED : ($changed ? SyncReport::UPDATED : SyncReport::UNCHANGED);
        }

        // Le métier d'artisanat lié, une fois tous les métiers connus.
        foreach ($status as $id => $state) {
            $job = $jobs[$id];
            $craftId = JobCatalog::entry($id)['craftJobId'] ?? null;
            $craft = $craftId !== null ? ($jobs[$craftId] ?? null) : null;
            if ($job->getCraftJob()?->getId() !== $craft?->getId()) {
                $job->setCraftJob($craft);
                if ($state === SyncReport::UNCHANGED) {
                    $status[$id] = SyncReport::UPDATED;
                }
            }
        }

        foreach ($status as $id => $state) {
            if ($state !== SyncReport::UNCHANGED) {
                $jobs[$id]->setSyncedAt($this->now);
            }
            $report->count('dofus_job', $state);
        }
        foreach ($jobs as $id => $job) {
            if (!isset($status[$id]) && $job->isActive()) {
                $job->setIsActive(false)->setSyncedAt($this->now);
                $report->count('dofus_job', SyncReport::DEACTIVATED);
            }
        }

        $report->fact('Métiers actifs', count(array_filter($jobs, fn (DofusJob $j) => $j->isActive())));
    }

    private function syncDungeons(SyncReport $report): void
    {
        $raw = $this->rawDungeons();
        $kinds = DungeonClassifier::classify($raw);

        // Zones : sous-zone du donjon → zone.
        $subareas = $this->client->byIds('subareas', array_filter(array_column($raw, 'subarea'), fn ($v) => $v !== null), ['areaId']);
        $areasRaw = $this->client->byIds('areas', array_column($subareas, 'areaId'), ['name']);
        /** @var array<int, DofusArea> $areas */
        $areas = [];
        foreach ($this->em->getRepository(DofusArea::class)->findAll() as $area) {
            $areas[$area->getId()] = $area;
        }
        foreach ($areasRaw as $id => $item) {
            $isNew = !isset($areas[$id]);
            if ($isNew) {
                $areas[$id] = new DofusArea($id);
                $this->em->persist($areas[$id]);
            }
            $area = $areas[$id];
            $changed = $this->apply($isNew, [
                [fn () => $area->getName(), trim((string) ($item['name']['fr'] ?? '')), fn ($v) => $area->setName($v)],
            ]);
            if ($isNew || $changed) {
                $area->setSyncedAt($this->now);
            }
            $report->count('dofus_area', $isNew ? SyncReport::CREATED : ($changed ? SyncReport::UPDATED : SyncReport::UNCHANGED));
        }

        // Boss : le premier de la liste, son nom et son image.
        $bossIds = array_filter(array_map(fn (array $d) => $d['bosses'][0] ?? null, $raw), fn ($v) => $v !== null);
        $monsters = $this->client->byIds('monsters', $bossIds, ['name', 'gfxId']);

        /** @var array<int, DofusDungeon> $dungeons */
        $dungeons = [];
        foreach ($this->em->getRepository(DofusDungeon::class)->findAll() as $dungeon) {
            $dungeons[$dungeon->getId()] = $dungeon;
        }

        $status = [];
        foreach ($raw as $item) {
            $id = (int) $item['id'];
            $kind = $kinds[$id];
            $areaId = isset($item['subarea']) ? ($subareas[(int) $item['subarea']]['areaId'] ?? null) : null;
            $area = $areaId !== null ? ($areas[(int) $areaId] ?? null) : null;
            $bossId = isset($item['bosses'][0]) ? (int) $item['bosses'][0] : null;
            $boss = $bossId !== null ? ($monsters[$bossId] ?? null) : null;

            $isNew = !isset($dungeons[$id]);
            if ($isNew) {
                $dungeons[$id] = new DofusDungeon($id);
                $this->em->persist($dungeons[$id]);
            }
            $d = $dungeons[$id];
            $changed = $this->apply($isNew, [
                [fn () => $d->getName(), DungeonClassifier::name($item), fn ($v) => $d->setName($v)],
                [fn () => $d->getSlug(), $item['slug']['fr'] ?? null, fn ($v) => $d->setSlug($v)],
                [fn () => $d->getOptimalLevel(), isset($item['optimalPlayerLevel']) ? (int) $item['optimalPlayerLevel'] : null, fn ($v) => $d->setOptimalLevel($v)],
                [fn () => $d->getMinLevel(), isset($item['minLevel']) ? (int) $item['minLevel'] : null, fn ($v) => $d->setMinLevel($v)],
                [fn () => $d->getArea()?->getId(), $area?->getId(), fn () => $d->setArea($area)],
                [fn () => $d->getKind(), $kind['kind'], fn ($v) => $d->setKind($v)],
                [fn () => $d->hasExpedition(), $kind['hasExpedition'], fn ($v) => $d->setHasExpedition($v)],
                [fn () => $d->getBossMonsterId(), $boss !== null ? $bossId : null, fn ($v) => $d->setBossMonsterId($v)],
                [fn () => $d->getBossName(), $boss !== null ? trim((string) ($boss['name']['fr'] ?? '')) : null, fn ($v) => $d->setBossName($v)],
                [fn () => $d->getBossGfxId(), isset($boss['gfxId']) ? (int) $boss['gfxId'] : null, fn ($v) => $d->setBossGfxId($v)],
                [fn () => $d->isActive(), true, fn ($v) => $d->setIsActive($v)],
            ]);
            $status[$id] = $isNew ? SyncReport::CREATED : ($changed ? SyncReport::UPDATED : SyncReport::UNCHANGED);
        }

        // Le donjon de base des Expéditions et des donjons « (Aventure) ».
        foreach ($status as $id => $state) {
            $baseId = $kinds[$id]['baseId'];
            $base = $baseId !== null ? ($dungeons[$baseId] ?? null) : null;
            if ($dungeons[$id]->getBaseDungeon()?->getId() !== $base?->getId()) {
                $dungeons[$id]->setBaseDungeon($base);
                if ($state === SyncReport::UNCHANGED) {
                    $status[$id] = SyncReport::UPDATED;
                }
            }
        }

        foreach ($status as $id => $state) {
            if ($state !== SyncReport::UNCHANGED) {
                $dungeons[$id]->setSyncedAt($this->now);
            }
            $report->count('dofus_dungeon', $state);
        }
        foreach ($dungeons as $id => $d) {
            if (!isset($status[$id]) && $d->isActive()) {
                $d->setIsActive(false)->setSyncedAt($this->now);
                $report->count('dofus_dungeon', SyncReport::DEACTIVATED);
            }
        }

        $classic = array_filter($dungeons, fn (DofusDungeon $d) => $d->isActive() && $d->getKind() === DofusDungeon::CLASSIQUE);
        $report->fact('Donjons classiques', count($classic));
        $report->fact('… dont avec Expédition', count(array_filter($classic, fn (DofusDungeon $d) => $d->hasExpedition())));
        $report->fact('… dont avec un boss', count(array_filter($classic, fn (DofusDungeon $d) => $d->getBossGfxId() !== null)));
    }

    private function syncAchievements(SyncReport $report): void
    {
        $raw = $this->rawDungeons();
        $kinds = DungeonClassifier::classify($raw);
        $lists = [];
        foreach ($raw as $item) {
            if ($kinds[(int) $item['id']]['kind'] === DofusDungeon::CLASSIQUE) {
                $lists[(int) $item['id']] = array_map('intval', $item['achievements'] ?? []);
            }
        }

        // Les donjons doivent déjà être en base (lancés dans la même exécution ou avant).
        $this->em->flush();
        /** @var array<int, DofusDungeon> $dungeons */
        $dungeons = [];
        foreach ($this->em->getRepository(DofusDungeon::class)->findBy(['id' => array_keys($lists)]) as $dungeon) {
            $dungeons[$dungeon->getId()] = $dungeon;
        }
        if (count($dungeons) < count($lists)) {
            throw new \RuntimeException('Des donjons classiques manquent en base : lancer d\'abord la synchronisation des donjons (--only=dungeons).');
        }

        $rawAchievements = $this->client->byIds('achievements', array_merge(...array_values($lists)), ['name', 'description', 'points', 'order', 'iconId']);
        $kept = AchievementRules::assign($lists, $rawAchievements);

        $challengeIds = [];
        foreach ($kept as $ids) {
            foreach ($ids as $id) {
                $cid = AchievementRules::challengeId($rawAchievements[$id]['description']['fr'] ?? null);
                if ($cid !== null) {
                    $challengeIds[] = $cid;
                }
            }
        }
        $challenges = $this->client->byIds('challenges', $challengeIds, ['name', 'description', 'targetMonsterId', 'completionCriterion']);
        $targets = array_filter(array_column($challenges, 'targetMonsterId'), fn ($v) => $v !== null);
        $monsterNames = array_map(
            fn (array $m) => trim((string) ($m['name']['fr'] ?? '')),
            $this->client->byIds('monsters', $targets, ['name'])
        );

        /** @var array<int, DofusAchievement> $achievements */
        $achievements = [];
        foreach ($this->em->getRepository(DofusAchievement::class)->findAll() as $achievement) {
            $achievements[$achievement->getId()] = $achievement;
        }

        $seen = [];
        $empty = 0;
        foreach ($kept as $dungeonId => $ids) {
            if ($ids === []) {
                $empty++;
                continue;
            }
            $dungeon = $dungeons[$dungeonId];
            $names = AchievementRules::displayNames(array_intersect_key($rawAchievements, array_flip($ids)));
            foreach ($ids as $position => $id) {
                $item = $rawAchievements[$id];
                $achievementDescription = $item['description']['fr'] ?? null;
                $challengeId = AchievementRules::challengeId($achievementDescription);
                $challenge = $challengeId !== null ? ($challenges[$challengeId] ?? null) : null;
                $description = AchievementRules::description($achievementDescription, $challenge, $monsterNames);

                $isNew = !isset($achievements[$id]);
                if ($isNew) {
                    $achievements[$id] = new DofusAchievement($id, $dungeon);
                    $this->em->persist($achievements[$id]);
                }
                $a = $achievements[$id];
                $changed = $this->apply($isNew, [
                    [fn () => $a->getDungeon()->getId(), $dungeonId, fn () => $a->setDungeon($dungeon)],
                    [fn () => $a->getName(), AchievementRules::frName($item), fn ($v) => $a->setName($v)],
                    [fn () => $a->getShortName(), $names[$id], fn ($v) => $a->setShortName($v)],
                    [fn () => $a->getDescription(), $description, fn ($v) => $a->setDescription($v)],
                    [fn () => $a->getChallengeId(), $challenge !== null ? $challengeId : null, fn ($v) => $a->setChallengeId($v)],
                    [fn () => $a->getPoints(), (int) ($item['points'] ?? 0), fn ($v) => $a->setPoints($v)],
                    [fn () => $a->getIconId(), isset($item['iconId']) ? (int) $item['iconId'] : null, fn ($v) => $a->setIconId($v)],
                    [fn () => $a->getPosition(), $position + 1, fn ($v) => $a->setPosition($v)],
                    [fn () => $a->isActive(), true, fn ($v) => $a->setIsActive($v)],
                ]);
                if ($isNew || $changed) {
                    $a->setSyncedAt($this->now);
                }
                $seen[$id] = true;
                $report->count('dofus_achievement', $isNew ? SyncReport::CREATED : ($changed ? SyncReport::UPDATED : SyncReport::UNCHANGED));
            }
        }

        foreach ($achievements as $id => $a) {
            if (!isset($seen[$id]) && $a->isActive()) {
                $a->setIsActive(false)->setSyncedAt($this->now);
                $report->count('dofus_achievement', SyncReport::DEACTIVATED);
            }
        }

        $report->fact('Succès gardés', count($seen));
        $report->fact('Donjons classiques sans succès', $empty);
    }

    /**
     * Images de secours (lot 10) : les visuels viennent du pack dofus-assets. On ne télécharge
     * depuis dofusdb que ce qui manque au pack (nouveau métier, nouveau boss), dans public/img.
     */
    private function syncImages(SyncReport $report, string $imagesDir): void
    {
        if ($this->assets->version() === null) {
            $report->warn('Pack des visuels du jeu absent (make dofus-assets) : toutes les images de secours sont vérifiées.');
        }
        $jobs = $this->em->getRepository(DofusJob::class)->findBy(['isActive' => true]);
        foreach ($jobs as $job) {
            if ($job->getIconId() !== null && $this->assets->has(sprintf('images/jobs/%d.webp', $job->getIconId()))) {
                $report->image('metiers', 'dans le pack');
            } elseif ($job->getIconId() !== null) {
                $this->download($report, 'metiers', sprintf('jobs/%d.png', $job->getIconId()), $imagesDir, sprintf('%d.png', $job->getId()));
            }
        }

        $dungeons = $this->em->getRepository(DofusDungeon::class)->findBy(['isActive' => true, 'kind' => DofusDungeon::CLASSIQUE]);
        $gfxIds = array_unique(array_filter(array_map(fn (DofusDungeon $d) => $d->getBossGfxId(), $dungeons)));
        sort($gfxIds);
        foreach ($gfxIds as $gfxId) {
            if ($this->assets->has(sprintf('images/monsters/%d.webp', $gfxId))) {
                $report->image('donjons', 'dans le pack');
                continue;
            }
            $this->download($report, 'donjons', sprintf('monsters/%d.png', $gfxId), $imagesDir, sprintf('%d.png', $gfxId));
        }
    }

    private function download(SyncReport $report, string $folder, string $source, string $imagesDir, string $file): void
    {
        $dir = rtrim($imagesDir, '/') . '/' . $folder;
        $target = $dir . '/' . $file;
        if (is_file($target) && filesize($target) > 0) {
            $report->image($folder, 'déjà là');

            return;
        }
        $content = $this->client->image($source);
        if ($content === null) {
            $report->image($folder, 'introuvables');
            $report->warn(sprintf('Image introuvable sur dofusdb : img/%s', $source));

            return;
        }
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException(sprintf('Impossible de créer le dossier %s', $dir));
        }
        file_put_contents($target, $content);
        $report->image($folder, 'téléchargées');
    }

    /** @return array<array<string, mixed>> */
    private function rawDungeons(): array
    {
        return $this->rawDungeons ??= $this->client->all('dungeons');
    }

    /**
     * Applique les valeurs voulues et dit si quelque chose a changé. Pour une ligne nouvelle,
     * tout est appliqué sans lire l'existant.
     *
     * @param array<array{0: callable(): mixed, 1: mixed, 2: callable(mixed): mixed}> $fields
     */
    private function apply(bool $isNew, array $fields): bool
    {
        $changed = false;
        foreach ($fields as [$current, $wanted, $set]) {
            if ($isNew || $current() !== $wanted) {
                $set($wanted);
                $changed = true;
            }
        }

        return $changed;
    }
}
