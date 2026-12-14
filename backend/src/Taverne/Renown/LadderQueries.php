<?php

namespace App\Taverne\Renown;

use App\Taverne\ParisDay;
use Doctrine\DBAL\Connection;

/**
 * Les classements de la Renommée : des sommes SQL sur `renown_entry` (index ladder, season,
 * user_id), jamais un compteur. Seuls les membres actifs (principal non archivé) y figurent.
 * À égalité, le premier arrivé au total passe devant.
 */
final class LadderQueries
{
    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @param string|null $season « YYYY-MM », ou null pour « depuis toujours »
     * @return array<array{userId: int, points: int, rank: int}>
     */
    public function top(string $ladder, ?string $season, int $limit): array
    {
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT e.user_id, sum(e.points) AS points, max(e.created_at) AS reached_at
            FROM renown_entry e
            JOIN "user" u ON u.id = e.user_id
            JOIN characters c ON c.id = u.character_id AND c.is_archived = false
            WHERE e.ladder = :ladder AND (CAST(:season AS varchar) IS NULL OR e.season = :season)
            GROUP BY e.user_id
            ORDER BY points DESC, reached_at ASC, e.user_id ASC
            LIMIT :limit
            SQL, ['ladder' => $ladder, 'season' => $season, 'limit' => $limit]);

        $out = [];
        foreach ($rows as $i => $row) {
            $out[] = ['userId' => (int) $row['user_id'], 'points' => (int) $row['points'], 'rank' => $i + 1];
        }

        return $out;
    }

    /** La Renommée totale d'un membre (une saison, ou depuis toujours). */
    public function total(int $userId, string $ladder, ?string $season = null): int
    {
        return (int) $this->db->fetchOne(
            'SELECT COALESCE(sum(points), 0) FROM renown_entry WHERE user_id = ? AND ladder = ? AND (CAST(? AS varchar) IS NULL OR season = ?)',
            [$userId, $ladder, $season, $season],
        );
    }

    /** La Renommée d'un jour de Paris. */
    public function ofDay(int $userId, string $ladder, \DateTimeInterface $day): int
    {
        return (int) $this->db->fetchOne(
            'SELECT COALESCE(sum(points), 0) FROM renown_entry WHERE user_id = ? AND ladder = ? AND day = ?',
            [$userId, $ladder, ParisDay::format($day)],
        );
    }
}
