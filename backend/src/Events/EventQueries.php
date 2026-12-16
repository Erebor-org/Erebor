<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Les listes d'événements (spec 12, § 9.1). Le moment se calcule en PHP : avec une douzaine
 * d'événements par an, on charge les événements visibles et on les range par groupe.
 */
final class EventQueries
{
    public const LAUREL_DAYS = 30;
    public const DONE_PAGE = 12;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /** L'événement d'une adresse ; un brouillon n'existe que pour les gestionnaires (404 sinon). */
    public function bySlug(string $slug, bool $canManage): CommunityEvent
    {
        $event = $this->em->getRepository(CommunityEvent::class)->findOneBy(['slug' => $slug]);
        if ($event === null || ($event->isDraft() && !$canManage)) {
            throw EventError::notFound('Événement introuvable.');
        }

        return $event;
    }

    /**
     * Les événements visibles des membres, rangés par groupe : à venir et en cours par date
     * croissante, terminés du plus récent au plus ancien.
     *
     * @return array<string, list<CommunityEvent>>
     */
    public function grouped(): array
    {
        $now = $this->clock->now();
        $groups = [V::G_UPCOMING => [], V::G_LIVE => [], V::G_DONE => []];
        $events = $this->em->createQuery('SELECT e FROM ' . CommunityEvent::class . ' e WHERE e.status <> :draft')
            ->setParameter('draft', V::DRAFT)->getResult();
        foreach ($events as $event) {
            $group = EventMoment::group(EventMoment::of($event, $now));
            if ($group !== null) {
                $groups[$group][] = $event;
            }
        }
        $key = fn (CommunityEvent $e) => ($e->getStartsAt() ?? $e->getPollClosesAt() ?? $e->getCreatedAt())->getTimestamp();
        usort($groups[V::G_UPCOMING], fn ($a, $b) => [$key($a), $a->getId()] <=> [$key($b), $b->getId()]);
        usort($groups[V::G_LIVE], fn ($a, $b) => [$key($a), $a->getId()] <=> [$key($b), $b->getId()]);
        $doneKey = fn (CommunityEvent $e) => ($e->getEndsAt() ?? $e->getCancelledAt() ?? $e->getStartsAt() ?? $e->getCreatedAt())->getTimestamp();
        usort($groups[V::G_DONE], fn ($a, $b) => [$doneKey($b), $b->getId()] <=> [$doneKey($a), $a->getId()]);

        return $groups;
    }

    /**
     * Le laurier (décision du 16 décembre 2026) : les comptes qui ont gagné un événement clos dans
     * les 30 derniers jours (1ʳᵉ place), affiché à côté du pseudo sur les pages Événements et
     * l'accueil seulement.
     *
     * @return list<int>
     */
    public function laurels(): array
    {
        return array_map('intval', $this->em->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT r.user_id FROM community_event_result r JOIN community_event e ON e.id = r.event_id
             WHERE e.status = :closed AND r.place = 1 AND r.user_id IS NOT NULL AND e.closed_at >= :since ORDER BY r.user_id',
            ['closed' => V::CLOSED, 'since' => $this->clock->now()->modify('-' . self::LAUREL_DAYS . ' days')->format('Y-m-d H:i:sP')],
        ));
    }

    /** @return list<CommunityEvent> tous, brouillons compris, les plus récents d'abord */
    public function all(): array
    {
        return $this->em->getRepository(CommunityEvent::class)->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }
}
