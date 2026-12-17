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
            'SELECT e.id, e.slug, e.type, e.title, e.illustration, e.starts_at, e.skin_vote_ends_at, r.status, r.team_id'
            . ' FROM community_event_registration r JOIN community_event e ON e.id = r.event_id'
            . ' WHERE r.user_id = :user AND r.status IN (:statuses) AND e.status = :published'
            . ' ORDER BY e.starts_at NULLS LAST, e.id',
            ['user' => $userId, 'statuses' => [V::REGISTERED, V::WAITLIST], 'published' => V::PUBLISHED],
            ['statuses' => ArrayParameterType::STRING],
        );

        $teams = $this->teams(array_column($rows, 'team_id'), 'SELECT r.team_id, r.user_id, c.pseudo FROM community_event_registration r LEFT JOIN characters c ON c.id = r.character_id WHERE r.team_id IN (:ids) AND r.status = \'' . V::REGISTERED . '\' ORDER BY r.registered_at, r.id');

        return array_map(fn (array $r) => $this->event($r) + ['status' => $r['status'], 'team' => $this->team($teams, $r['team_id'], $userId)], $rows);
    }

    /** Les événements clos où il était présent (un résultat) ou inscrit puis pointé absent. */
    private function history(int $userId): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT e.id, e.slug, e.type, e.title, e.illustration, e.starts_at, e.skin_vote_ends_at, e.counts_for_season, e.season,'
            . ' res.place, res.points, res.kamas_won, res.items_won, res.team_id,'
            . ' (SELECT count(*) FROM community_event_result x WHERE x.event_id = e.id) AS participants'
            . ' FROM community_event e'
            . ' LEFT JOIN community_event_result res ON res.event_id = e.id AND res.user_id = :user'
            . ' LEFT JOIN community_event_registration reg ON reg.event_id = e.id AND reg.user_id = :user AND reg.status = :registered'
            . ' WHERE e.status = :closed AND (res.id IS NOT NULL OR reg.present = false)'
            . ' ORDER BY COALESCE(e.starts_at, e.skin_vote_ends_at) DESC NULLS LAST, e.id DESC',
            ['user' => $userId, 'registered' => V::REGISTERED, 'closed' => V::CLOSED],
        );

        $teams = $this->teams(array_column($rows, 'team_id'), 'SELECT res.team_id, res.user_id, c.pseudo FROM community_event_result res LEFT JOIN characters c ON c.id = res.character_id WHERE res.team_id IN (:ids) ORDER BY res.id');

        return array_map(fn (array $r) => $this->event($r) + [
            'team' => $this->team($teams, $r['team_id'], $userId),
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

    /**
     * Les équipes (lot 12.1) : leur nom et leurs membres (le pseudo du personnage inscrit).
     *
     * @param list<mixed> $teamIds
     * @return array<int, array{name: string, members: list<array{userId: ?int, pseudo: ?string}>}>
     */
    private function teams(array $teamIds, string $membersSql): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($teamIds, fn ($id) => $id !== null))));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAllAssociative(
            'SELECT t.id, t.number, t.name, e.team_formation, cap.pseudo AS captain FROM community_event_team t JOIN community_event e ON e.id = t.event_id'
            . ' LEFT JOIN "user" u ON u.id = t.captain_user_id LEFT JOIN characters cap ON cap.id = u.character_id WHERE t.id IN (:ids)',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        ) as $t) {
            $out[(int) $t['id']] = ['name' => TeamRoster::labelOf($t['name'], (int) $t['number'], $t['team_formation'] === V::FREE, $t['captain']), 'members' => []];
        }
        foreach ($this->db->fetchAllAssociative($membersSql, ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]) as $m) {
            if (isset($out[(int) $m['team_id']])) {
                $out[(int) $m['team_id']]['members'][] = ['userId' => $m['user_id'] !== null ? (int) $m['user_id'] : null, 'pseudo' => $m['pseudo']];
            }
        }

        return $out;
    }

    /** @return ?array{name: string, teammates: list<string>} mon équipe et mes coéquipiers (« avec … ») */
    private function team(array $teams, mixed $teamId, int $userId): ?array
    {
        if ($teamId === null || !isset($teams[(int) $teamId])) {
            return null;
        }
        $team = $teams[(int) $teamId];
        $mates = array_values(array_filter($team['members'], fn ($m) => $m['userId'] !== $userId));

        return ['name' => $team['name'], 'teammates' => array_map(fn ($m) => $m['pseudo'] ?? 'Ancien membre', $mates)];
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
