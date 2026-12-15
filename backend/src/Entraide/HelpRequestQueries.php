<?php

namespace App\Entraide;

use App\Entity\Entraide\HelpRequest;
use App\Entity\Entraide\HelpRequestMember;
use App\Entity\User;
use App\Entraide\EntraideVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Psr\Clock\ClockInterface;

/**
 * Les listes de demandes (tableau, Mes demandes, annuaire). Chaque requête charge d'un coup la
 * demande, son donjon et sa zone, son métier et son auteur : la vue n'ouvre plus aucune relation
 * demande par demande.
 */
final class HelpRequestQueries
{
    public const WHEN_FILTERS = ['ALL', 'TODAY', 'WEEK', 'ASAP'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Le tableau : demandes ouvertes et complètes des autres membres, datées d'abord (par heure),
     * puis « dès que possible » (par date de création). Avec $includeMine, les miennes aussi
     * (les sorties du jour de l'accueil, spec 10.1, § 9).
     *
     * @return HelpRequest[]
     */
    public function board(User $viewer, ?string $type, string $when, ?string $search, bool $includeMine = false): array
    {
        $qb = $this->base()
            ->where('r.status IN (:active)')
            ->setParameter('active', V::ACTIVE_STATUSES);
        if (!$includeMine) {
            $qb->andWhere('r.author <> :viewer')->setParameter('viewer', $viewer);
        }
        if ($type !== null) {
            $qb->andWhere('r.type = :type')->setParameter('type', $type);
        }
        $now = $this->now();
        $todayStart = ParisTime::local($now)->setTime(0, 0)->setTimezone(new \DateTimeZone('UTC'));
        match ($when) {
            'TODAY' => $qb->andWhere('r.startsAt >= :from AND r.startsAt < :to')
                ->setParameter('from', $todayStart)->setParameter('to', $todayStart->modify('+1 day')),
            'WEEK' => $qb->andWhere('r.startsAt >= :from AND r.startsAt < :to')
                ->setParameter('from', $todayStart)->setParameter('to', $todayStart->modify('+7 days')),
            'ASAP' => $qb->andWhere('r.whenMode = :asap')->setParameter('asap', V::WHEN_ASAP),
            default => null,
        };
        $search = $search !== null ? trim($search) : '';
        if ($search !== '') {
            $qb->andWhere('LOWER(d.name) LIKE :q OR LOWER(d.bossName) LIKE :q OR LOWER(j.name) LIKE :q OR LOWER(r.objective) LIKE :q')
                ->setParameter('q', '%' . mb_strtolower(addcslashes($search, '%_\\')) . '%');
        }

        return $qb->orderBy('r.startsAt', 'ASC')->addOrderBy('r.createdAt', 'ASC')->getQuery()->getResult();
    }

    /** @return HelpRequest[] mes demandes ouvertes et complètes */
    public function mine(User $author): array
    {
        return $this->base()
            ->where('r.author = :author AND r.status IN (:active)')
            ->setParameter('author', $author)->setParameter('active', V::ACTIVE_STATUSES)
            ->orderBy('r.startsAt', 'ASC')->addOrderBy('r.createdAt', 'ASC')
            ->getQuery()->getResult();
    }

    /**
     * Mes participations aux demandes encore actives, aux statuts donnés.
     *
     * @param string[] $statuses
     * @return HelpRequestMember[]
     */
    public function participations(User $member, array $statuses): array
    {
        return $this->em->createQueryBuilder()
            ->select('m', 'r', 'd', 'a', 'j', 'au')
            ->from(HelpRequestMember::class, 'm')
            ->join('m.request', 'r')
            ->leftJoin('r.dungeon', 'd')->leftJoin('d.area', 'a')->leftJoin('r.job', 'j')->join('r.author', 'au')
            ->where('m.user = :member AND m.status IN (:statuses) AND r.status IN (:active)')
            ->setParameter('member', $member)->setParameter('statuses', $statuses)->setParameter('active', V::ACTIVE_STATUSES)
            ->orderBy('r.startsAt', 'ASC')->addOrderBy('r.createdAt', 'ASC')
            ->getQuery()->getResult();
    }

    /**
     * Terminées : mes demandes et celles où j'étais accepté, closes ou expirées depuis moins de
     * 30 jours (date de clôture, ou d'échéance pour une expirée).
     *
     * @return HelpRequest[]
     */
    public function done(User $user): array
    {
        $since = $this->now()->modify(sprintf('-%d days', V::DONE_VISIBLE_DAYS));

        return $this->base()
            ->leftJoin(HelpRequestMember::class, 'm', 'ON', 'm.request = r AND m.user = :user AND m.status = :accepted')
            ->where('r.status IN (:ended) AND (r.author = :user OR m.user IS NOT NULL)')
            ->andWhere('COALESCE(r.closedAt, r.expiresAt) >= :since')
            ->setParameter('user', $user)->setParameter('accepted', V::MEMBER_ACCEPTED)
            ->setParameter('ended', [V::STATUS_CLOSED, V::STATUS_EXPIRED])->setParameter('since', $since)
            ->orderBy('r.expiresAt', 'DESC')
            ->getQuery()->getResult();
    }

    /** @return HelpRequest[] les demandes actives d'un donjon (le lien « demande déjà ouverte » de l'annuaire) */
    public function activeForDungeon(int $dungeonId, ?int $achievementId = null): array
    {
        $qb = $this->base()
            ->where('r.status IN (:active) AND r.type = :donjon AND d.id = :dungeon')
            ->setParameter('active', V::ACTIVE_STATUSES)->setParameter('donjon', V::DONJON)->setParameter('dungeon', $dungeonId);
        if ($achievementId !== null) {
            $qb->join('r.achievements', 's', 'WITH', 's.id = :achievement')->setParameter('achievement', $achievementId);
        }

        return $qb->orderBy('r.startsAt', 'ASC')->addOrderBy('r.createdAt', 'ASC')->getQuery()->getResult();
    }

    /**
     * Les demandes datées et actives dont le membre est l'auteur, à moins de $window minutes de
     * $startsAt : l'écran l'avertit s'il s'inscrit ailleurs au même moment (spec § 3).
     *
     * @return HelpRequest[]
     */
    public function authoredSameSlot(User $author, HelpRequest $except, \DateTimeImmutable $startsAt, int $window): array
    {
        return $this->base()
            ->where('r.author = :author AND r.id <> :except AND r.status IN (:active) AND r.whenMode = :dated')
            ->andWhere('r.startsAt > :from AND r.startsAt < :to')
            ->setParameter('author', $author)->setParameter('except', $except->getId())
            ->setParameter('active', V::ACTIVE_STATUSES)->setParameter('dated', V::WHEN_DATE)
            ->setParameter('from', $startsAt->modify(sprintf('-%d minutes', $window)))
            ->setParameter('to', $startsAt->modify(sprintf('+%d minutes', $window)))
            ->getQuery()->getResult();
    }

    /** @return array<int, int> nombre d'inscriptions en attente, par demande */
    public function pendingCounts(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }
        $rows = $this->em->createQueryBuilder()
            ->select('IDENTITY(m.request) AS id', 'COUNT(m.user) AS n')
            ->from(HelpRequestMember::class, 'm')
            ->where('m.request IN (:ids) AND m.status = :pending')
            ->setParameter('ids', $requestIds)->setParameter('pending', V::MEMBER_PENDING)
            ->groupBy('m.request')
            ->getQuery()->getArrayResult();

        return array_column(array_map(fn ($r) => ['id' => (int) $r['id'], 'n' => (int) $r['n']], $rows), 'n', 'id');
    }

    private function base(): QueryBuilder
    {
        return $this->em->createQueryBuilder()
            ->select('r', 'd', 'a', 'j', 'au')
            ->from(HelpRequest::class, 'r')
            ->leftJoin('r.dungeon', 'd')
            ->leftJoin('d.area', 'a')
            ->leftJoin('r.job', 'j')
            ->join('r.author', 'au');
    }

    private function now(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
    }
}
