<?php

namespace App\Repository\Referential;

use App\Entity\Referential\DofusAchievement;
use App\Entity\Referential\DofusDungeon;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DofusDungeon>
 */
class DofusDungeonRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DofusDungeon::class);
    }

    /**
     * Les donjons actifs d'un type, avec leur zone et leur nombre de succès actifs.
     * Filtres facultatifs : niveau optimal (bornes incluses), zone, texte (nom, zone ou boss).
     *
     * @return array<array{dungeon: DofusDungeon, achievementCount: int}>
     */
    public function search(string $kind, ?int $minLevel, ?int $maxLevel, ?int $areaId, ?string $q): array
    {
        $qb = $this->createQueryBuilder('d')
            ->select('d AS dungeon', 'a', 'COUNT(s.id) AS achievementCount')
            ->leftJoin('d.area', 'a')
            ->leftJoin(DofusAchievement::class, 's', 'ON', 's.dungeon = d AND s.isActive = true')
            ->where('d.kind = :kind')->setParameter('kind', $kind)
            ->andWhere('d.isActive = true')
            ->groupBy('d.id', 'a.id')
            ->orderBy('d.optimalLevel', 'ASC')
            ->addOrderBy('d.name', 'ASC');

        if ($minLevel !== null) {
            $qb->andWhere('d.optimalLevel >= :minLevel')->setParameter('minLevel', $minLevel);
        }
        if ($maxLevel !== null) {
            $qb->andWhere('d.optimalLevel <= :maxLevel')->setParameter('maxLevel', $maxLevel);
        }
        if ($areaId !== null) {
            $qb->andWhere('a.id = :areaId')->setParameter('areaId', $areaId);
        }
        if ($q !== null && trim($q) !== '') {
            // unaccent n'est pas garanti sur la base : on compare en minuscules, le front
            // filtre aussi sans accents sur la liste déjà chargée.
            $qb->andWhere('LOWER(d.name) LIKE :q OR LOWER(a.name) LIKE :q OR LOWER(d.bossName) LIKE :q')
                ->setParameter('q', '%' . mb_strtolower(trim($q)) . '%');
        }

        return array_map(fn (array $row) => [
            'dungeon' => $row['dungeon'],
            'achievementCount' => (int) $row['achievementCount'],
        ], $qb->getQuery()->getResult());
    }

    public function lastSyncedAt(): ?\DateTimeImmutable
    {
        $em = $this->getEntityManager();
        $values = [
            $this->createQueryBuilder('d')->select('MAX(d.syncedAt)')->getQuery()->getSingleScalarResult(),
            $em->createQueryBuilder()->select('MAX(s.syncedAt)')->from(DofusAchievement::class, 's')->getQuery()->getSingleScalarResult(),
            $em->createQueryBuilder()->select('MAX(z.syncedAt)')->from(\App\Entity\Referential\DofusArea::class, 'z')->getQuery()->getSingleScalarResult(),
        ];
        $values = array_filter($values);

        return $values ? new \DateTimeImmutable(max($values)) : null;
    }
}
