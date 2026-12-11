<?php

namespace App\Repository\Referential;

use App\Entity\Referential\DofusJob;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DofusJob>
 */
class DofusJobRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DofusJob::class);
    }

    /** @return DofusJob[] les métiers actifs, par catégorie puis dans l'ordre du catalogue */
    public function findActive(): array
    {
        return $this->createQueryBuilder('j')
            ->leftJoin('j.craftJob', 'c')->addSelect('c')
            ->where('j.isActive = true')
            ->orderBy('j.position', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function lastSyncedAt(): ?\DateTimeImmutable
    {
        $value = $this->createQueryBuilder('j')->select('MAX(j.syncedAt)')->getQuery()->getSingleScalarResult();

        return $value ? new \DateTimeImmutable($value) : null;
    }
}
