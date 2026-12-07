<?php

namespace App\Repository;

use App\Entity\Blacklist;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Blacklist>
 *
 * @method Blacklist|null find($id, $lockMode = null, $lockVersion = null)
 * @method Blacklist|null findOneBy(array $criteria, array $orderBy = null)
 * @method Blacklist[]    findAll()
 * @method Blacklist[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class BlacklistRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Blacklist::class);
    }

    /**
     * Toutes les entrées avec leurs personnages associés, en une seule requête.
     *
     * @return Blacklist[]
     */
    public function findAllWithCharacters(): array
    {
        return $this->createQueryBuilder('b')
            ->leftJoin('b.associatedCharacters', 'ac')
            ->addSelect('ac')
            ->orderBy('b.id', 'ASC')
            ->addOrderBy('ac.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** Même règle que le front (utils/blacklist.js) : entrée principale ou personnage associé, casse ignorée. */
    public function matchesPseudo(string $pseudo): bool
    {
        return $this->matchesField('pseudo', $pseudo);
    }

    public function matchesAnkamaPseudo(string $ankamaPseudo): bool
    {
        return $this->matchesField('ankamaPseudo', $ankamaPseudo);
    }

    private function matchesField(string $field, string $value): bool
    {
        $count = $this->createQueryBuilder('b')
            ->select('COUNT(DISTINCT b.id)')
            ->leftJoin('b.associatedCharacters', 'ac')
            ->where(sprintf('LOWER(TRIM(b.%1$s)) = :v OR LOWER(TRIM(ac.%1$s)) = :v', $field))
            ->setParameter('v', mb_strtolower(trim($value)))
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count > 0;
    }

    public function save(Blacklist $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Blacklist $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}