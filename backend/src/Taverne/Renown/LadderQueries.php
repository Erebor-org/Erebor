<?php

namespace App\Taverne\Renown;

use App\Taverne\ParisDay;
use Doctrine\DBAL\Connection;

/**
 * Les classements de la Renommée : des sommes SQL sur `renown_entry` (index ladder, season,
 * user_id), jamais un compteur. Seuls les membres actifs (principal non archivé) y figurent.
 * À égalité, le premier arrivé au total passe devant.
 *
 * Lot 16 : ce qu'un membre a gagné en voyageur, avant d'entrer dans la guilde (joined_guild_at, en
 * UTC ; vide pour les autres), reste à lui mais ne compte dans aucun classement.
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
              AND (c.joined_guild_at IS NULL OR e.created_at >= c.joined_guild_at AT TIME ZONE 'UTC')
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

    /**
     * Un classement de Renommée complet (membres actifs), rangé : pour une saison, un jour ou
     * depuis toujours. Ex aequo : le premier arrivé au total passe devant.
     *
     * @return array<array{userId: int, points: int, rank: int}>
     */
    public function ranking(string $ladder, ?string $season = null, ?\DateTimeInterface $day = null): array
    {
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT e.user_id, sum(e.points) AS points, max(e.created_at) AS reached_at
            FROM renown_entry e
            JOIN "user" u ON u.id = e.user_id
            JOIN characters c ON c.id = u.character_id AND c.is_archived = false
            WHERE e.ladder = :ladder
              AND (CAST(:season AS varchar) IS NULL OR e.season = :season)
              AND (CAST(:day AS date) IS NULL OR e.day = CAST(:day AS date))
              AND (c.joined_guild_at IS NULL OR e.created_at >= c.joined_guild_at AT TIME ZONE 'UTC')
            GROUP BY e.user_id
            HAVING sum(e.points) > 0
            ORDER BY points DESC, reached_at ASC, e.user_id ASC
            SQL, ['ladder' => $ladder, 'season' => $season, 'day' => $day ? ParisDay::format($day) : null]);

        $out = [];
        foreach ($rows as $i => $row) {
            $out[] = ['userId' => (int) $row['user_id'], 'points' => (int) $row['points'], 'rank' => $i + 1];
        }

        return $out;
    }

    /**
     * Les records du mode libre d'un jeu et d'une difficulté : la meilleure partie de chaque
     * membre actif (bonnes réponses, puis le moins d'essais, puis la plus courte), parties finies
     * seulement.
     *
     * @param array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|null $bounds début et fin (exclue) de la saison
     * @return array<array{userId: int, points: int, tries: ?int, durationMs: int, rank: int}>
     */
    public function freeRecords(string $game, string $difficulty, ?array $bounds = null): array
    {
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT p.user_id, p.score, p.tries, COALESCE(p.duration_ms, 90000) AS duration_ms FROM (
                SELECT DISTINCT ON (p.user_id) p.user_id, p.score, CAST(p.state->>'tries' AS int) AS tries, p.duration_ms, p.finished_at
                FROM taverne_play p
                JOIN "user" u ON u.id = p.user_id
                JOIN characters c ON c.id = u.character_id AND c.is_archived = false
                WHERE p.mode = 'FREE' AND p.game = :game AND p.difficulty = :difficulty AND p.status <> 'EN_COURS' AND p.score > 0
                  AND (c.joined_guild_at IS NULL OR p.started_at >= c.joined_guild_at AT TIME ZONE 'UTC')
                  AND (CAST(:from AS timestamptz) IS NULL OR (p.started_at >= CAST(:from AS timestamptz) AND p.started_at < CAST(:to AS timestamptz)))
                ORDER BY p.user_id, p.score DESC, CAST(p.state->>'tries' AS int) ASC NULLS LAST, p.duration_ms ASC, p.finished_at ASC
            ) p
            ORDER BY p.score DESC, p.tries ASC NULLS LAST, duration_ms ASC, p.finished_at ASC, p.user_id ASC
            SQL, ['game' => $game, 'difficulty' => $difficulty, 'from' => $bounds ? $bounds[0]->format(DATE_ATOM) : null, 'to' => $bounds ? $bounds[1]->format(DATE_ATOM) : null]);

        $out = [];
        foreach ($rows as $i => $row) {
            $out[] = ['userId' => (int) $row['user_id'], 'points' => (int) $row['score'], 'tries' => $row['tries'] !== null ? (int) $row['tries'] : null, 'durationMs' => (int) $row['duration_ms'], 'rank' => $i + 1];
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
