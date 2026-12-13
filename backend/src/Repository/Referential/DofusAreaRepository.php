<?php

namespace App\Repository\Referential;

use App\Entity\Referential\DofusArea;
use App\Entity\Referential\DofusDungeon;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DofusArea>
 */
class DofusAreaRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DofusArea::class);
    }

    /**
     * Les zones qui ont au moins un donjon classique actif, avec leur nombre de donjons.
     *
     * @return array<array{id: int, name: string, dungeonCount: int}>
     */
    public function findWithClassicDungeons(): array
    {
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('a.id AS id', 'a.name AS name', 'COUNT(d.id) AS dungeonCount')
            ->from(DofusArea::class, 'a')
            ->join(DofusDungeon::class, 'd', 'ON', 'd.area = a AND d.kind = :kind AND d.isActive = true')
            ->setParameter('kind', DofusDungeon::CLASSIQUE)
            ->groupBy('a.id', 'a.name')
            ->orderBy('a.name', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'dungeonCount' => (int) $r['dungeonCount'],
        ], $rows);
    }
}
