<?php

namespace App\Taverne\Reward;

use App\Taverne\ParisDay;
use App\Taverne\TaverneMembers;
use Doctrine\DBAL\Connection;

/**
 * La rareté réelle (spec 10, § 4) : chaque nuit, la part des membres actifs qui détiennent chaque
 * récompense. « Obtenu par 9 % de la guilde » (arrondi à l'unité, « moins de 1 % » sous 1).
 */
final class RarityService
{
    public function __construct(
        private readonly Connection $db,
        private readonly TaverneMembers $members,
        private readonly ParisDay $paris,
    ) {
    }

    /** @return int le nombre de récompenses recalculées */
    public function recompute(): int
    {
        $active = count($this->members->activeUserIds());

        return $this->db->executeStatement(<<<'SQL'
            INSERT INTO reward_rarity (reward_code, owners, active_members, pct, computed_at)
            SELECT r.code, count(DISTINCT a.user_id), CAST(:active AS int),
                   CASE WHEN CAST(:active AS int) = 0 THEN 0 ELSE 100.0 * count(DISTINCT a.user_id) / CAST(:active AS int) END, :now
            FROM reward r
            LEFT JOIN (
                SELECT m.user_id, m.reward_code FROM member_reward m
                JOIN "user" u ON u.id = m.user_id JOIN characters c ON c.id = u.character_id AND c.is_archived = false
            ) a ON a.reward_code = r.code
            GROUP BY r.code
            ON CONFLICT (reward_code) DO UPDATE SET owners = EXCLUDED.owners, active_members = EXCLUDED.active_members,
                pct = EXCLUDED.pct, computed_at = EXCLUDED.computed_at
            SQL, ['active' => $active, 'now' => $this->paris->now()->format(DATE_ATOM)]);
    }

    /** Le libellé affiché : « 9 % », « moins de 1 % », « 0 % ». */
    public static function label(float $pct): string
    {
        return match (true) {
            $pct <= 0 => '0 %',
            $pct < 1 => 'moins de 1 %',
            default => sprintf('%d %%', (int) round($pct)),
        };
    }
}
