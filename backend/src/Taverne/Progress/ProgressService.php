<?php

namespace App\Taverne\Progress;

use App\Taverne\ParisDay;
use Doctrine\DBAL\Connection;

/**
 * La progression (spec 10, § 4) : chaque nuit, une ligne `member_progress_day` par membre actif
 * avec ses cumuls à la fin du jour (Renommée des jeux et de l'entraide, jours joués,
 * récompenses). Idempotent : refaire un jour réécrit ses lignes.
 */
final class ProgressService
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return int les lignes écrites */
    public function snapshot(\DateTimeInterface $day): int
    {
        $d = ParisDay::format($day);
        $endOfDay = ParisDay::parse($d)->modify('+1 day')->format(DATE_ATOM);

        return $this->db->executeStatement(<<<'SQL'
            INSERT INTO member_progress_day (user_id, day, renown_games, renown_help, days_played, rewards_count)
            SELECT u.id, CAST(:day AS date),
                COALESCE((SELECT sum(points) FROM renown_entry e WHERE e.user_id = u.id AND e.ladder = 'JEUX' AND e.day <= CAST(:day AS date)), 0),
                COALESCE((SELECT sum(points) FROM renown_entry e WHERE e.user_id = u.id AND e.ladder = 'ENTRAIDE' AND e.day <= CAST(:day AS date)), 0),
                (SELECT count(DISTINCT z.day) FROM taverne_play p JOIN taverne_puzzle z ON z.id = p.puzzle_id
                    WHERE p.user_id = u.id AND p.mode = 'DAILY' AND p.status <> 'EN_COURS' AND z.day <= CAST(:day AS date)),
                (SELECT count(*) FROM member_reward m WHERE m.user_id = u.id AND m.obtained_at < CAST(:end AS timestamptz))
            FROM "user" u JOIN characters c ON c.id = u.character_id AND c.is_archived = false
            ON CONFLICT (user_id, day) DO UPDATE SET renown_games = EXCLUDED.renown_games, renown_help = EXCLUDED.renown_help,
                days_played = EXCLUDED.days_played, rewards_count = EXCLUDED.rewards_count
            SQL, ['day' => $d, 'end' => $endOfDay]);
    }
}
