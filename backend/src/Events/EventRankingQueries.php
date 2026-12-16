<?php

namespace App\Events;

use App\Events\EventVocabulary as V;
use Doctrine\DBAL\Connection;

/**
 * Le classement des événements (spec 12, § 5) : les points figés des événements clos qui comptent
 * pour la saison (ou de tous les temps), triés par EventRanking.
 */
final class EventRankingQueries
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array{userId: int, rank: int, points: int, wins: int, podiums: int, participations: int, kamas: int, places: array<int, int>}> */
    public function ranking(?int $season): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT r.user_id, r.place, r.points, r.kamas_won FROM community_event_result r JOIN community_event e ON e.id = r.event_id'
            . ' WHERE e.status = :closed AND e.counts_for_season AND r.user_id IS NOT NULL' . ($season !== null ? ' AND e.season = :season' : ''),
            ['closed' => V::CLOSED] + ($season !== null ? ['season' => $season] : []),
        );

        return EventRanking::rank($rows);
    }
}
