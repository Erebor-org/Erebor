<?php

namespace App\Taverne\Season;

use App\Entity\Characters;
use App\Taverne\Appearance\AppearanceService;
use App\Taverne\ParisDay;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Les champions du mois (spec 10.1, § 11) : seule l'Ascension en fait ; la Précision ne donne ni
 * titre, ni ornement, ni couronne.
 *
 * - **La couronne** : pendant tout le mois qui suit leur podium (du 1er au dernier jour, heure de
 *   Paris), les 3 champions du mois d'avant portent une couronne or, argent ou bronze à côté de
 *   leur pseudo. `crowns()` : une seule requête, en cache sous la saison ; les réponses qui
 *   renvoient un membre y lisent `crown: { rank, season }` sans requête de plus.
 * - **Le palmarès** de la fiche : une ligne par podium, pour toujours.
 * - **Le Panthéon** : une ligne par mois clos, les 3 champions.
 */
final class ChampionService
{
    public const CROWN_TTL = 600;
    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** @var array<int, array{rank: int, season: string}>|null */
    private ?array $crowns = null;
    private ?string $crownsSeason = null;

    public function __construct(
        private readonly Connection $db,
        private readonly ParisDay $paris,
        private readonly AppearanceService $appearance,
        #[Autowire(service: 'taverne.cache')] private readonly CacheInterface $cache,
    ) {
    }

    /** « 2026-11 » → « novembre » (ou « novembre 2026 »). */
    public static function monthName(string $season, bool $withYear = false): string
    {
        [$y, $m] = explode('-', $season);

        return self::MONTHS[(int) $m - 1] . ($withYear ? ' ' . $y : '');
    }

    /** La saison dont les champions portent la couronne aujourd'hui : le mois d'avant. */
    public function crownSeason(): string
    {
        return ParisDay::previousSeason(ParisDay::season($this->paris->today()));
    }

    public static function cacheKey(string $season): string
    {
        return 'champion_crowns_' . $season;
    }

    /**
     * Les couronnes du moment, par personnage principal (celui du compte aujourd'hui).
     *
     * @return array<int, array{rank: int, season: string}>
     */
    public function crowns(): array
    {
        $season = $this->crownSeason();
        if ($this->crowns === null || $this->crownsSeason !== $season) {
            $this->crownsSeason = $season;
            $this->crowns = $this->cache->get(self::cacheKey($season), function (ItemInterface $item) use ($season): array {
                $item->expiresAfter(self::CROWN_TTL);
                $out = [];
                foreach ($this->db->fetchAllAssociative(<<<'SQL'
                    SELECT sc.rank, coalesce(u.character_id, sc.character_id) AS character_id
                    FROM season_champion sc LEFT JOIN "user" u ON u.id = sc.user_id
                    WHERE sc.season = ?
                    SQL, [$season]) as $r) {
                    if ($r['character_id'] !== null) {
                        $out[(int) $r['character_id']] = ['rank' => (int) $r['rank'], 'season' => $season];
                    }
                }

                return $out;
            });
        }

        return $this->crowns;
    }

    /** @return array{rank: int, season: string}|null */
    public function crownOf(?int $characterId): ?array
    {
        return $characterId !== null ? ($this->crowns()[$characterId] ?? null) : null;
    }

    /**
     * Les champions d'une saison close, dans l'ordre (la ligne « Champions de novembre » de
     * l'accueil) : la Renommée du mois figée à la clôture.
     *
     * @return array<array{userId: int, rank: int, renown: int}>
     */
    public function ofSeason(string $season): array
    {
        return array_map(fn (array $r) => ['userId' => (int) $r['user_id'], 'rank' => (int) $r['rank'], 'renown' => (int) $r['renown']], $this->db->fetchAllAssociative(
            'SELECT user_id, rank, renown FROM season_champion WHERE season = ? AND user_id IS NOT NULL ORDER BY rank',
            [$season],
        ));
    }

    /** La saison vient d'être close : les couronnes changent tout de suite. */
    public function forget(string $season): void
    {
        $this->cache->delete(self::cacheKey($season));
        $this->crowns = null;
    }

    /**
     * Le palmarès d'un membre (onglet Taverne de la fiche) : ses podiums de l'Ascension, du plus
     * récent au plus ancien. « Championne de novembre 2026 » (1ʳᵉ place) ou « 3ᵉ de septembre 2026 ».
     *
     * @return array<array{season: string, rank: int, renown: int, label: string}>
     */
    public function palmares(int $userId, int $sex): array
    {
        return array_map(function (array $r) use ($sex): array {
            $month = self::monthName((string) $r['season'], true);
            $rank = (int) $r['rank'];

            return [
                'season' => (string) $r['season'],
                'rank' => $rank,
                'renown' => (int) $r['renown'],
                'label' => $rank === 1 ? sprintf('%s de %s', $sex === 1 ? 'Championne' : 'Champion', $month) : sprintf('%dᵉ de %s', $rank, $month),
            ];
        }, $this->db->fetchAllAssociative('SELECT season, rank, renown FROM season_champion WHERE user_id = ? ORDER BY season DESC, rank ASC', [$userId]));
    }

    /**
     * Le Panthéon (onglet Records de /classements) : le mois en cours, puis chaque mois clos avec
     * ses 3 champions ; le plus couronné et le nombre de champions différents.
     */
    public function pantheon(int $viewerId): array
    {
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT sc.season, sc.rank, sc.renown, sc.user_id FROM season_champion sc ORDER BY sc.season DESC, sc.rank ASC
            SQL);
        $cards = $this->appearance->cards(array_values(array_unique(array_filter(array_map(fn (array $r) => $r['user_id'] !== null ? (int) $r['user_id'] : null, $rows)))));
        $seasons = [];
        $count = [];
        foreach ($rows as $r) {
            $userId = $r['user_id'] !== null ? (int) $r['user_id'] : null;
            $card = $userId !== null ? ($cards[$userId] ?? null) : null;
            $seasons[$r['season']][] = [
                'rank' => (int) $r['rank'],
                'renown' => (int) $r['renown'],
                'crown' => ['rank' => (int) $r['rank'], 'season' => (string) $r['season']],
            ] + ($card !== null ? AppearanceService::forLadder($card, $userId === $viewerId) : ['userId' => null, 'characterId' => null, 'pseudo' => 'Un ancien membre', 'class' => null, 'breedId' => null, 'sex' => 0, 'title' => null, 'ornament' => null, 'skin' => null, 'hidden' => true]);
            if ($userId !== null) {
                $count[$userId] = ($count[$userId] ?? 0) + 1;
            }
        }
        arsort($count);
        $top = array_key_first($count);
        $current = ParisDay::season($this->paris->today());
        $topCard = $top !== null && isset($cards[$top]) ? AppearanceService::forLadder($cards[$top], $top === $viewerId) : null;

        return [
            'current' => ['season' => $current, 'decidesOn' => ParisDay::format(ParisDay::seasonBounds($current)[1])],
            'seasons' => array_map(fn (string $s, array $champions) => ['season' => $s, 'champions' => $champions], array_keys($seasons), array_values($seasons)),
            'mostCrowned' => $topCard !== null ? ['pseudo' => $topCard['pseudo'], 'characterId' => $topCard['characterId'], 'count' => $count[$top]] : null,
            'distinct' => count($count),
        ];
    }

    /** La phrase de la cloche pour un champion (spec 10.1, § 11). */
    public static function bellText(int $rank, string $season, int $sex, string $until): string
    {
        $place = $rank === 1 ? ($sex === 1 ? '1ʳᵉ' : '1ᵉʳ') : $rank . 'ᵉ';

        return sprintf('Tu finis %s de l\'Ascension en %s : l\'ornement Gargandyas #%d et la couronne sont à toi jusqu\'au %s.', $place, self::monthName($season), $rank, $until);
    }

    /** « 31 décembre » : le dernier jour du mois qui suit la saison. */
    public static function crownUntil(string $season): string
    {
        $next = ParisDay::seasonBounds(ParisDay::season(ParisDay::seasonBounds($season)[1]))[1]->modify('-1 day');

        return sprintf('%d %s', (int) $next->format('j'), self::MONTHS[(int) $next->format('n') - 1]);
    }

    public static function displaySex(?int $sex, int $characterId): int
    {
        return Characters::displaySexOf($sex, $characterId);
    }
}
