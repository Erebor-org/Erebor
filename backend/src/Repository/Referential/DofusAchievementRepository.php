<?php

namespace App\Repository\Referential;

use App\Entity\Referential\DofusAchievement;
use App\Entity\Referential\DofusDungeon;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DofusAchievement>
 */
class DofusAchievementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DofusAchievement::class);
    }

    /** @return DofusAchievement[] les succès actifs d'un donjon, dans l'ordre de dofusdb */
    public function findActiveForDungeon(DofusDungeon $dungeon): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.dungeon = :dungeon')->setParameter('dungeon', $dungeon)
            ->andWhere('s.isActive = true')
            ->orderBy('s.position', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
