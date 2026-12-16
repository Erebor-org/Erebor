<?php

namespace App\Events;

use App\Events\EventVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Les événements d'un membre, pour son profil : sa place au classement de la saison et de toujours,
 * ses inscriptions à venir et ses participations passées (place, points, gains), absences comprises.
 *
 * Rien de secret : les résultats et les inscrits sont déjà visibles de tous les membres (fiche,
 * classement). Les brouillons et les événements annulés n'y figurent pas.
 */
final class EventHistory
{
    public function __construct(
        private readonly Connection $db,
        private readonly EventRankingQueries $ranking,
        private readonly EventIllustrations $illustrations,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array<string, mixed> */
    public function of(int $userId): array
    {
        $season = EventSeason::of($this->clock->now());

        return [
            'season' => $season,
            'standing' => $this->standing($this->ranking->ranking($season), $userId),
            'allTime' => $this->standing($this->ranking->ranking(null), $userId),
            'upcoming' => $this->upcoming($userId),
            'history' => $this->history($userId),
        ];
    }

    /** @param list<array{userId: int, rank: int, points: int, wins: int, podiums: int, participations: int, kamas: int}> $rows */
    private function standing(array $rows, int $userId): ?array
    {
        foreach ($rows as $row) {
            if ($row['userId'] === $userId) {
                return [
                    'rank' => $row['rank'],
                    'of' => count($rows),
                    'points' => $row['points'],
                    'wins' => $row['wins'],
                    'podiums' => $row['podiums'],
                    'participations' => $row['participations'],
                    'kamas' => $row['kamas'],
                ];
            }
        }

        return null;
    }

    /** Inscrit ou en liste d'attente sur un événement publié, pas encore clos. */
    private function upcoming(int $userId): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT e.id, e.slug, e.type, e.title, e.illustration, e.starts_at, e.skin_vote_ends_at, r.status'
            . ' FROM community_event_registration r JOIN community_event e ON e.id = r.event_id'
            . ' WHERE r.user_id = :user AND r.status IN (:statuses) AND e.status = :published'
            . ' ORDER BY e.starts_at NULLS LAST, e.id',
            ['user' => $userId, 'statuses' => [V::REGISTERED, V::WAITLIST], 'published' => V::PUBLISHED],
            ['statuses' => ArrayParameterType::STRING],
        );

        return array_map(fn (array $r) => $this->event($r) + ['status' => $r['status']], $rows);
    }

    /** Les événements clos où il était présent (un résultat) ou inscrit puis pointé absent. */
    private function history(int $userId): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT e.id, e.slug, e.type, e.title, e.illustration, e.starts_at, e.skin_vote_ends_at, e.counts_for_season, e.season,'
            . ' res.place, res.points, res.kamas_won, res.items_won,'
            . ' (SELECT count(*) FROM community_event_result x WHERE x.event_id = e.id) AS participants'
            . ' FROM community_event e'
            . ' LEFT JOIN community_event_result res ON res.event_id = e.id AND res.user_id = :user'
            . ' LEFT JOIN community_event_registration reg ON reg.event_id = e.id AND reg.user_id = :user AND reg.status = :registered'
            . ' WHERE e.status = :closed AND (res.id IS NOT NULL OR reg.present = false)'
            . ' ORDER BY COALESCE(e.starts_at, e.skin_vote_ends_at) DESC NULLS LAST, e.id DESC',
            ['user' => $userId, 'registered' => V::REGISTERED, 'closed' => V::CLOSED],
        );

        return array_map(fn (array $r) => $this->event($r) + [
            'season' => $r['season'] !== null ? (int) $r['season'] : null,
            'countsForSeason' => (bool) $r['counts_for_season'],
            'present' => $r['points'] !== null,
            'place' => $r['place'] !== null ? (int) $r['place'] : null,
            'points' => $r['points'] !== null ? (int) $r['points'] : null,
            'kamasWon' => $r['kamas_won'] !== null ? (int) $r['kamas_won'] : null,
            'itemsWon' => $r['items_won'],
            'participants' => (int) $r['participants'],
        ], $rows);
    }

    private function event(array $r): array
    {
        $startsAt = $r['starts_at'] ?? $r['skin_vote_ends_at'] ?? null;

        return [
            'id' => (int) $r['id'],
            'slug' => $r['slug'],
            'type' => $r['type'],
            'typeLabel' => V::TYPES[$r['type']] ?? $r['type'],
            'title' => $r['title'],
            'illustration' => $this->illustrations->view($r['illustration']),
            'startsAt' => $startsAt !== null ? (new \DateTimeImmutable($startsAt))->format(DATE_ATOM) : null,
        ];
    }
}
