<?php

namespace App\Taverne\Renown;

use App\Taverne\Appearance\AppearanceService;
use App\Taverne\ParisDay;
use App\Taverne\Season\ChampionService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Le podium du mois de l'accueil (spec 10.1, § 9) : les trois premiers de l'Ascension et de la
 * Précision, en un seul appel.
 *
 * - **La saison vient du serveur** : `ParisDay::season($paris->today())`, la même que la page
 *   Classements et que la clôture du 1er. Le navigateur n'envoie aucune date.
 * - **Début de mois** : tant qu'un classement n'a pas 3 classés dans la saison en cours, il montre
 *   le podium final de la saison précédente (`fallback`) ; si celle-ci est vide aussi, les premiers
 *   de la saison en cours, places libres comprises. Chaque classement bascule seul.
 * - **Les champions du mois d'avant** : les 3 premiers de l'Ascension de la saison précédente ; la
 *   ligne est vide pendant que l'Ascension montre encore leur podium en grand.
 * - **Cache** : `taverne.cache`, 5 minutes, la saison dans la clé. Les cartes sont mises en forme
 *   après le cache, pour le membre qui regarde (un pseudo masqué reste visible pour lui-même).
 */
final class MonthPodium
{
    public const TTL = 300;

    public function __construct(
        private readonly GamesLadder $ladder,
        private readonly AppearanceService $appearance,
        private readonly ParisDay $paris,
        #[Autowire(service: 'taverne.cache')] private readonly CacheInterface $cache,
        private readonly ChampionService $champions,
    ) {
    }

    /** La clé du cache : elle change avec la saison (spec 10.1, § 9). */
    public static function cacheKey(string $season): string
    {
        return 'home_podium_' . $season;
    }

    /** GET /taverne/ladders/podium */
    public function show(int $userId): array
    {
        $season = ParisDay::season($this->paris->today());
        $data = $this->cache->get(self::cacheKey($season), function (ItemInterface $item) use ($season): array {
            $item->expiresAfter(self::TTL);

            return $this->build($season);
        });

        $ids = [];
        foreach ([$data['ascension']['top3'], $data['precision']['top3'], $data['champions']['top3']] as $list) {
            $ids = [...$ids, ...array_column($list, 'userId')];
        }
        $cards = $this->appearance->cards(array_values(array_unique($ids)));
        $dress = fn (array $list) => array_map(fn (array $r) => $r + AppearanceService::forLadder($cards[$r['userId']] ?? null, $r['userId'] === $userId), $list);
        foreach (['ascension', 'precision', 'champions'] as $k) {
            $data[$k]['top3'] = $dress($data[$k]['top3']);
        }
        $mine = $data['ranks'][$userId] ?? [null, null];
        unset($data['ranks']);

        return $data + ['me' => ['ascension' => $mine[0], 'precision' => $mine[1]]];
    }

    /** Le podium d'une saison, sans les cartes (mises en forme par membre après le cache). */
    private function build(string $season): array
    {
        $previous = ParisDay::previousSeason($season);
        $current = $this->ladder->standings($season);
        $before = $this->ladder->standings($previous);

        $ascension = $this->top3($current, GamesLadder::ASCENSION);
        $precision = $this->top3($current, GamesLadder::PRECISION);
        $previousAscension = $this->top3($before, GamesLadder::ASCENSION);
        $previousPrecision = $this->top3($before, GamesLadder::PRECISION);
        // Le repli ne vaut que s'il y a un podium à montrer : si le mois précédent est vide aussi,
        // on montre déjà les premiers du mois en cours, avec des places libres (décision du
        // 15 décembre : « Toi : 1ᵉʳ » et un podium vide se contredisaient).
        $ascFallback = count($ascension) < 3 && $previousAscension !== [];
        $precFallback = count($precision) < 3 && $previousPrecision !== [];

        $ranks = [];
        foreach ($current as $id => $r) {
            $ranks[$id] = [$r['ascension'], $r['precisionRank']];
        }

        return [
            'season' => $season,
            'ascension' => ['season' => $ascFallback ? $previous : $season, 'fallback' => $ascFallback, 'top3' => $ascFallback ? $previousAscension : $ascension],
            'precision' => ['season' => $precFallback ? $previous : $season, 'fallback' => $precFallback, 'top3' => $precFallback ? $previousPrecision : $precision],
            // La ligne des champions du mois d'avant (season_champion, écrite par la clôture du 1er) :
            // masquée quand leur podium est déjà en grand.
            'champions' => ['season' => $previous, 'top3' => $ascFallback ? [] : $this->champions->ofSeason($previous)],
            'ranks' => $ranks,
        ];
    }

    /** @return array<array{userId: int, rank: int, renown: int, precision: ?float, played: int, found: int}> */
    private function top3(array $standings, string $mode): array
    {
        $key = $mode === GamesLadder::ASCENSION ? 'ascension' : 'precisionRank';
        $rows = array_filter($standings, fn (array $r) => $r[$key] !== null && $r[$key] <= 3);
        usort($rows, fn (array $a, array $b) => $a[$key] <=> $b[$key]);

        return array_map(fn (array $r) => [
            'userId' => $r['userId'],
            'rank' => $r[$key],
            'renown' => $r['renown'],
            'precision' => $r['precision'] !== null ? round($r['precision'], 4) : null,
            'played' => $r['played'],
            'found' => $r['found'],
        ], array_values($rows));
    }
}
