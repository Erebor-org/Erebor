<?php

namespace App\Taverne\Season;

use App\Dofus\DofusAssets;
use App\Taverne\ParisDay;
use App\Taverne\Renown\LadderQueries;
use App\Taverne\Reward\RewardService;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\Connection;

/**
 * La clôture d'une saison (spec 10, § 4) : le 1er du mois, par `app:taverne:minuit`.
 * - les champions du mois : les 3 premiers de l'Ascension (la Renommée des jeux du mois), dans
 *   `season_champion`, avec Gargandyas #1, #2, #3 et une cloche à chacun (spec 10.1, § 11) ;
 * - Légende au n°1 de chaque duel (cote de la saison, au moins un duel joué : PR 10c) ;
 * - la cote Elo repart de 1 200 d'elle-même : une ligne `duel_rating` par saison.
 * La Renommée « depuis toujours » ne se remet jamais à zéro. Idempotent : une récompense de
 * saison ne se donne qu'une fois par saison.
 */
final class SeasonService
{
    public const PODIUM = ['GARG_1', 'GARG_2', 'GARG_3'];
    /** Les ornements Gargandyas #1, #2, #3 (RewardCatalog). */
    private const ORNAMENTS = [170, 169, 168];
    public const BELL_TYPE = 'CHAMPION';

    public function __construct(
        private readonly Connection $db,
        private readonly LadderQueries $ladders,
        private readonly RewardService $rewards,
        private readonly ChampionService $champions,
        private readonly ParisDay $paris,
        private readonly DofusAssets $assets,
    ) {
    }

    /**
     * @return array{podium: array<array{userId: int, points: int, rank: int}>, granted: array<array{userId: int, code: string, season: string}>}
     */
    public function close(string $season): array
    {
        $granted = [];
        $podium = array_values(array_filter($this->ladders->top(V::LADDER_GAMES, $season, 3), fn (array $r) => $r['points'] > 0));
        $until = ChampionService::crownUntil($season);
        foreach ($podium as $row) {
            // Les champions du mois (spec 10.1, § 11) : une ligne par saison et par rang, la
            // Renommée figée. Une clôture rejouée n'écrit rien de plus, ne donne rien deux fois et
            // ne sonne pas deux fois.
            $member = $this->db->fetchAssociative('SELECT u.character_id, c.sex FROM "user" u LEFT JOIN characters c ON c.id = u.character_id WHERE u.id = ?', [$row['userId']]) ?: ['character_id' => null, 'sex' => null];
            $inserted = $this->db->executeStatement(
                'INSERT INTO season_champion (season, rank, user_id, character_id, renown, closed_at) VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT (season, rank) DO NOTHING',
                [$season, $row['rank'], $row['userId'], $member['character_id'], $row['points'], $this->paris->now()->format(DATE_ATOM)],
            );
            if ($inserted !== 1) {
                continue;
            }
            $code = self::PODIUM[$row['rank'] - 1];
            if ($this->rewards->grant($row['userId'], $code, $season)) {
                $granted[] = ['userId' => $row['userId'], 'code' => $code, 'season' => $season];
            }
            // La cloche, aux trois champions et à eux seuls ; rien ne s'impose ailleurs.
            $sex = $member['character_id'] !== null ? ChampionService::displaySex($member['sex'] !== null ? (int) $member['sex'] : null, (int) $member['character_id']) : 0;
            $this->db->insert('member_notification', [
                'user_id' => $row['userId'],
                'type' => self::BELL_TYPE,
                'payload' => json_encode(['text' => ChampionService::bellText($row['rank'], $season, $sex, $until), 'image' => $this->assets->path(sprintf('ornaments/%d/top.webp', self::ORNAMENTS[$row['rank'] - 1])), 'rewards' => [$code]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'link' => '/classements?tab=libre',
                'created_at' => $this->paris->now()->format(DATE_ATOM),
            ]);
        }
        $this->champions->forget($season);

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
