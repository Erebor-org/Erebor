<?php

namespace App\Taverne\Season;

use App\Taverne\Renown\LadderQueries;
use App\Taverne\Reward\RewardService;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\Connection;

/**
 * La clôture d'une saison (spec 10, § 4) : le 1er du mois, par `app:taverne:minuit`.
 * - Gargandyas #1, #2, #3 au podium du classement des jeux du mois ;
 * - Légende au n°1 de chaque duel (cote de la saison, au moins un duel joué : PR 10c) ;
 * - la cote Elo repart de 1 200 d'elle-même : une ligne `duel_rating` par saison.
 * La Renommée « depuis toujours » ne se remet jamais à zéro. Idempotent : une récompense de
 * saison ne se donne qu'une fois par saison.
 */
final class SeasonService
{
    public const PODIUM = ['GARG_1', 'GARG_2', 'GARG_3'];

    public function __construct(
        private readonly Connection $db,
        private readonly LadderQueries $ladders,
        private readonly RewardService $rewards,
    ) {
    }

    /**
     * @return array{podium: array<array{userId: int, points: int, rank: int}>, granted: array<array{userId: int, code: string, season: string}>}
     */
    public function close(string $season): array
    {
        $granted = [];
        $podium = array_values(array_filter($this->ladders->top(V::LADDER_GAMES, $season, 3), fn (array $r) => $r['points'] > 0));
        foreach ($podium as $row) {
            $code = self::PODIUM[$row['rank'] - 1];
            if ($this->rewards->grant($row['userId'], $code, $season)) {
                $granted[] = ['userId' => $row['userId'], 'code' => $code, 'season' => $season];
            }
        }

        foreach (V::DUEL_GAMES as $game) {
            $first = $this->db->fetchOne(<<<'SQL'
                SELECT r.user_id FROM duel_rating r
                JOIN "user" u ON u.id = r.user_id JOIN characters c ON c.id = u.character_id AND c.is_archived = false
                WHERE r.game = ? AND r.season = ? AND r.wins + r.losses > 0
                ORDER BY r.elo DESC, r.peak DESC, r.user_id ASC LIMIT 1
                SQL, [$game, $season]);
            if ($first !== false && $this->rewards->grant((int) $first, 'KOLI_LEGENDE', $season)) {
                $granted[] = ['userId' => (int) $first, 'code' => 'KOLI_LEGENDE', 'season' => $season];
            }
        }

        return ['podium' => $podium, 'granted' => $granted];
    }
}
