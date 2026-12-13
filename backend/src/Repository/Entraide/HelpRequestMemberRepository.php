<?php

namespace App\Repository\Entraide;

use App\Entity\Entraide\HelpRequest;
use App\Entity\Entraide\HelpRequestMember;
use App\Entity\User;
use App\Entraide\EntraideVocabulary as V;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<HelpRequestMember>
 */
class HelpRequestMemberRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HelpRequestMember::class);
    }

    public function findOne(HelpRequest $request, User $user): ?HelpRequestMember
    {
        return $this->findOneBy(['request' => $request, 'user' => $user]);
    }

    public function countAccepted(HelpRequest $request): int
    {
        return $this->countByStatus($request, [V::MEMBER_ACCEPTED]);
    }

    /** @param string[] $statuses */
    public function countByStatus(HelpRequest $request, array $statuses): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.user)')
            ->where('m.request = :request AND m.status IN (:statuses)')
            ->setParameter('request', $request)
            ->setParameter('statuses', $statuses)
            ->getQuery()->getSingleScalarResult();
    }

    /**
     * @param string[] $statuses
     * @return HelpRequestMember[]
     */
    public function findByRequest(HelpRequest $request, array $statuses): array
    {
        return $this->createQueryBuilder('m')
            ->addSelect('u')
            ->join('m.user', 'u')
            ->where('m.request = :request AND m.status IN (:statuses)')
            ->setParameter('request', $request)
            ->setParameter('statuses', $statuses)
            ->orderBy('m.createdAt', 'ASC')
            ->getQuery()->getResult();
    }

    /**
     * Les participations actives (invité, en attente, accepté) du membre sur d'autres demandes
     * datées, ouvertes ou complètes, à moins de $windowMinutes de $startsAt : le même créneau
     * (spec § 3). Les demandes dont il est l'auteur n'ont pas de ligne : jamais concernées.
     *
     * @return HelpRequestMember[]
     */
    public function sameSlot(User $user, HelpRequest $except, \DateTimeImmutable $startsAt, int $windowMinutes): array
    {
        $window = sprintf('%d minutes', $windowMinutes);

        return $this->createQueryBuilder('m')
            ->addSelect('r')
            ->join('m.request', 'r')
            ->where('m.user = :user AND r.id <> :except')
            ->andWhere('m.status IN (:memberStatuses) AND r.status IN (:requestStatuses)')
            ->andWhere('r.whenMode = :dated AND r.startsAt > :from AND r.startsAt < :to')
            ->setParameter('user', $user)
            ->setParameter('except', $except->getId())
            ->setParameter('memberStatuses', V::MEMBER_ACTIVE_STATUSES)
            ->setParameter('requestStatuses', V::ACTIVE_STATUSES)
            ->setParameter('dated', V::WHEN_DATE)
            ->setParameter('from', $startsAt->modify('-' . $window))
            ->setParameter('to', $startsAt->modify('+' . $window))
            ->orderBy('r.id', 'ASC')
            ->getQuery()->getResult();
    }
}
