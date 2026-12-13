<?php

namespace App\Repository\Entraide;

use App\Entity\Entraide\HelpRequest;
use App\Entity\User;
use App\Entraide\EntraideVocabulary as V;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<HelpRequest>
 */
class HelpRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HelpRequest::class);
    }

    /** Demandes ouvertes ou complètes de l'auteur (limite de 5, spec § 3). */
    public function countActiveByAuthor(User $author): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.author = :author AND r.status IN (:statuses)')
            ->setParameter('author', $author)
            ->setParameter('statuses', V::ACTIVE_STATUSES)
            ->getQuery()->getSingleScalarResult();
    }

    /**
     * Verrouille les demandes (SELECT … FOR UPDATE) par id croissant, pour que deux transactions
     * qui touchent les mêmes demandes les prennent dans le même ordre (pas d'interblocage), puis
     * relit leur état. À appeler dans une transaction.
     *
     * @param int[] $ids
     * @return array<int, HelpRequest> par id
     */
    public function lock(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        $locked = [];
        foreach ($ids as $id) {
            $request = $this->getEntityManager()->find(HelpRequest::class, $id, LockMode::PESSIMISTIC_WRITE);
            if ($request instanceof HelpRequest) {
                $this->getEntityManager()->refresh($request);
                $locked[$id] = $request;
            }
        }

        return $locked;
    }
}
