<?php

namespace App\Taverne\Reward;

use App\Taverne\Appearance\AppearanceService;
use App\Taverne\ParisDay;
use App\Taverne\Renown\LadderQueries;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\Connection;

/**
 * Les récompenses telles que les pages les montrent (spec 10, § 6 et § 8) :
 * - le catalogue avec l'état du membre (obtenue, progression « 6 240 / 8 000 »), la rareté
 *   réelle, et les récompenses cachées en « ??? » tant qu'elles ne sont pas obtenues ;
 * - la progression du membre (courbes, prochaine récompense de chaque série) ;
 * - l'onglet Taverne de la fiche publique (apparence, Renommée, récompenses, courbe).
 */
final class RewardView
{
    public const MYSTERY = '???';
    private const CURVE_DAYS = 365;
    private const PROGRESS_SERIES = [RewardCatalog::SCORE, RewardCatalog::OMEGA, RewardCatalog::SONGEUR, RewardCatalog::ENTRAIDE, RewardCatalog::RANG];

    public function __construct(
        private readonly Connection $db,
        private readonly RewardRules $rules,
        private readonly LadderQueries $ladders,
        private readonly AppearanceService $appearance,
        private readonly ParisDay $paris,
    ) {
    }

    /** GET /rewards : tout le catalogue, avec l'état du membre. */
    public function catalog(int $userId): array
    {
        $owned = $this->owned($userId);
        $stats = $this->rules->stats([$userId])[$userId] ?? null;
        $rarity = $this->rarities();
        $rankDays = $this->rankDays();
        $feats = $this->featsCount($owned);

        $items = [];
        foreach (RewardCatalog::all() as $code => $r) {
            $mine = $owned[$code] ?? null;
            $secret = $r['hidden'] && $mine === null;
            $progress = $mine === null && !$secret && $stats !== null ? $this->progress($r['condition'], $stats, $rankDays, $feats) : null;
            $items[] = [
                'code' => $code,
                'series' => $r['series'],
                'category' => RewardCatalog::CATEGORIES[$r['series']] ?? null,
                'tier' => $r['tier'],
                'titleM' => $secret ? self::MYSTERY : $r['m'],
                'titleF' => $secret ? self::MYSTERY : ($r['f'] ?? $r['m']),
                'hasTitle' => $r['m'] !== null || $r['f'] !== null,
                'ornament' => $secret ? null : $r['asset'],
                'rarity' => $r['rarity'],
                'rarityLabel' => V::RARITY_LABELS[$r['rarity']],
                'hidden' => $r['hidden'],
                'secret' => $secret,
                'seasonal' => $r['seasonal'],
                'condition' => $secret ? null : self::conditionLabel($r['condition']),
                'owned' => $mine !== null,
                'obtainedAt' => $mine['at'] ?? null,
                'seasons' => $mine['seasons'] ?? [],
                'pct' => $rarity[$code] ?? null,
                'pctLabel' => isset($rarity[$code]) ? RarityService::label($rarity[$code]) : null,
                'progress' => $progress,
            ];
        }

        return ['items' => $items, 'categories' => array_values(array_unique(RewardCatalog::CATEGORIES))];
    }

    /** GET /me/taverne/progress */
    public function progressOf(int $userId): array
    {
        $owned = $this->owned($userId);
        $stats = $this->rules->stats([$userId])[$userId] ?? throw TaverneError::inactive();
        $rankDays = $this->rankDays();
        $feats = $this->featsCount($owned);
        $season = ParisDay::season($this->paris->today());

        $series = [];
        foreach (self::PROGRESS_SERIES as $s) {
            $tiers = array_values(array_filter(RewardCatalog::all(), fn (array $r) => $r['series'] === $s));
            usort($tiers, fn ($a, $b) => $a['tier'] <=> $b['tier']);
            $next = null;
            foreach ($tiers as $r) {
                if (!isset($owned[$r['code']])) {
                    $next = $r;
                    break;
                }
            }
            $series[] = [
                'series' => $s,
                'owned' => count(array_filter($tiers, fn ($r) => isset($owned[$r['code']]))),
                'total' => count($tiers),
                'next' => $next === null ? null : [
                    'code' => $next['code'], 'title' => $next['m'] ?? $next['f'], 'ornament' => $next['asset'], 'rarity' => $next['rarity'],
                    'condition' => self::conditionLabel($next['condition']),
                    'progress' => $this->progress($next['condition'], $stats, $rankDays, $feats),
                ],
            ];
        }

        return [
            'renown' => [
                'games' => $this->ladders->total($userId, V::LADDER_GAMES),
                'gamesSeason' => $this->ladders->total($userId, V::LADDER_GAMES, $season),
                'gamesToday' => $this->ladders->ofDay($userId, V::LADDER_GAMES, $this->paris->today()),
                'help' => $this->ladders->total($userId, V::LADDER_HELP),
            ],
            'daysPlayed' => $stats['daysPlayed'],
            'bestStreak' => $stats['bestStreak'],
            'streak' => $this->streak($userId),
            'rewardsCount' => count($owned),
            'series' => $series,
            'curve' => $this->curve($userId),
        ];
    }

    /** GET /members/{characterId}/taverne : l'onglet Taverne de la fiche publique. */
    public function memberTab(int $characterId): array
    {
        $userId = $this->db->fetchOne('SELECT id FROM "user" WHERE character_id = ?', [$characterId]);
        if ($userId === false) {
            return ['card' => null, 'renown' => null, 'rewards' => [], 'curve' => []];
        }
        $userId = (int) $userId;
        $card = $this->appearance->cards([$userId])[$userId] ?? null;
        if ($card !== null) {
            unset($card['ladderHidden']);
        }
        $rarity = $this->rarities();
        $all = RewardCatalog::all();
        $gender = $this->db->fetchOne('SELECT title_gender FROM member_appearance WHERE user_id = ?', [$userId]) ?: (($card['sex'] ?? 0) === 1 ? 'F' : 'M');
        $female = $gender === 'F';
        $rewards = [];
        foreach ($this->owned($userId) as $code => $mine) {
            $r = $all[$code] ?? null;
            if ($r === null) {
                continue;
            }
            $rewards[] = [
                'code' => $code, 'series' => $r['series'], 'category' => RewardCatalog::CATEGORIES[$r['series']] ?? null,
                'title' => $female ? ($r['f'] ?? $r['m']) : ($r['m'] ?? $r['f']), 'ornament' => $r['asset'],
                'rarity' => $r['rarity'], 'rarityLabel' => V::RARITY_LABELS[$r['rarity']],
                'obtainedAt' => $mine['at'], 'seasons' => $mine['seasons'],
                'pct' => $rarity[$code] ?? null, 'pctLabel' => isset($rarity[$code]) ? RarityService::label($rarity[$code]) : null,
            ];
        }
        usort($rewards, fn ($a, $b) => [array_search($b['rarity'], V::RARITIES, true), $b['obtainedAt']] <=> [array_search($a['rarity'], V::RARITIES, true), $a['obtainedAt']]);

        return [
            'card' => $card,
            'renown' => [
                'games' => $this->ladders->total($userId, V::LADDER_GAMES),
                'gamesSeason' => $this->ladders->total($userId, V::LADDER_GAMES, ParisDay::season($this->paris->today())),
                'help' => $this->ladders->total($userId, V::LADDER_HELP),
            ],
            'daysPlayed' => count($this->daysPlayed($userId)),
            'streak' => $this->streak($userId),
            'rewards' => $rewards,
            'rewardsTotal' => count($all),
            'curve' => $this->curve($userId),
        ];
    }

    /** @return string[] les jours où le membre a fini au moins une partie du jour */
    private function daysPlayed(int $userId): array
    {
        return $this->db->fetchFirstColumn(<<<'SQL'
            SELECT DISTINCT z.day FROM taverne_play p JOIN taverne_puzzle z ON z.id = p.puzzle_id
            WHERE p.user_id = ? AND p.mode = 'DAILY' AND p.status <> 'EN_COURS' ORDER BY z.day
            SQL, [$userId]);
    }

    /** La série en cours (jours joués d'affilée jusqu'à aujourd'hui ou hier). */
    private function streak(int $userId): int
    {
        return RewardRules::currentStreak(array_map('strval', $this->daysPlayed($userId)), $this->paris->today());
    }

    /**
     * Les récompenses qu'une action vient de donner, telles que la page les annonce.
     *
     * @param array<array{code: string}> $new ce que rend RewardService::evaluate
     */
    public static function brief(array $new): array
    {
        $all = RewardCatalog::all();
        $out = [];
        foreach ($new as $n) {
            $r = $all[$n['code']] ?? null;
            if ($r !== null) {
                $out[] = ['code' => $n['code'], 'title' => $r['m'] ?? $r['f'], 'ornament' => $r['asset'], 'rarity' => $r['rarity'], 'rarityLabel' => V::RARITY_LABELS[$r['rarity']]];
            }
        }

        return $out;
    }

    /** @return array<string, array{at: string, seasons: string[]}> */
    private function owned(int $userId): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative('SELECT reward_code, season, obtained_at FROM member_reward WHERE user_id = ? ORDER BY obtained_at', [$userId]) as $r) {
            $code = $r['reward_code'];
            $out[$code] ??= ['at' => (new \DateTimeImmutable((string) $r['obtained_at']))->format(DATE_ATOM), 'seasons' => []];
            if ($r['season'] !== '') {
                $out[$code]['seasons'][] = $r['season'];
            }
        }

        return $out;
    }

    /** @return array<string, float> */
    private function rarities(): array
    {
        return array_map('floatval', $this->db->fetchAllKeyValue('SELECT reward_code, pct FROM reward_rarity'));
    }

    /** @return array<string, int> */
    private function rankDays(): array
    {
        return array_map('intval', $this->db->fetchAllKeyValue('SELECT name, required_days FROM ranks WHERE required_days IS NOT NULL'));
    }

    private function featsCount(array $owned): int
    {
        $n = 0;
        foreach (RewardCatalog::all() as $code => $r) {
            if ($r['series'] === RewardCatalog::HAUTS_FAITS && $r['condition']['type'] !== RewardCatalog::C_FEATS && isset($owned[$code])) {
                $n++;
            }
        }

        return $n;
    }

    /** @return array{value: int, target: int}|null */
    private function progress(array $c, array $stats, array $rankDays, int $feats): ?array
    {
        $value = match ($c['type']) {
            RewardCatalog::C_RENOWN_GAMES => $stats['renownGames'],
            RewardCatalog::C_DAYS_PLAYED => $stats['daysPlayed'],
            RewardCatalog::C_STREAK => $stats['bestStreak'],
            RewardCatalog::C_HELP_OUTINGS => $stats['helpOutings'],
            RewardCatalog::C_ELO_PEAK => $stats['eloPeak'],
            RewardCatalog::C_DUELS_PLAYED => $stats['duelsPlayed'],
            RewardCatalog::C_FEATS => $feats,
            RewardCatalog::C_RANK => max(0, $stats['seniorityDays']),
            default => null,
        };
        if ($value === null) {
            return null;
        }
        $target = $c['type'] === RewardCatalog::C_RANK ? ($rankDays[$c['rank']] ?? null) : ($c['min'] ?? null);

        return $target === null ? null : ['value' => min($value, $target), 'target' => $target];
    }

    /** @return array<array<string, mixed>> */
    private function curve(int $userId): array
    {
        $since = ParisDay::format($this->paris->today()->modify(sprintf('-%d days', self::CURVE_DAYS)));

        return array_map(fn (array $r) => [
            'day' => (string) $r['day'], 'renownGames' => (int) $r['renown_games'], 'renownHelp' => (int) $r['renown_help'],
            'daysPlayed' => (int) $r['days_played'], 'rewardsCount' => (int) $r['rewards_count'],
        ], $this->db->fetchAllAssociative('SELECT day, renown_games, renown_help, days_played, rewards_count FROM member_progress_day WHERE user_id = ? AND day >= ? ORDER BY day', [$userId, $since]));
    }

    /** La condition d'une récompense, en clair. */
    public static function conditionLabel(array $c): string
    {
        $n = fn (int $v) => number_format($v, 0, ',', "\u{202F}");

        return match ($c['type']) {
            RewardCatalog::C_RENOWN_GAMES => sprintf('%s de Renommée des jeux', $n($c['min'])),
            RewardCatalog::C_DUELS_PLAYED => 'Jouer un premier duel',
            RewardCatalog::C_ELO_PEAK => sprintf('Atteindre une cote de %s en duel', $n($c['min'])),
            RewardCatalog::C_SEASON_PODIUM => sprintf('Finir le mois n°%d du classement des jeux', $c['place']),
            RewardCatalog::C_SEASON_DUEL_FIRST => 'Finir le mois n°1 d\'un duel',
            RewardCatalog::C_DAYS_PLAYED => sprintf('%s jours joués', $n($c['min'])),
            RewardCatalog::C_STREAK => sprintf('%s jours joués d\'affilée', $n($c['min'])),
            RewardCatalog::C_HELP_OUTINGS => $c['min'] === 1 ? 'Une sortie d\'entraide en aidant' : sprintf('%s sorties d\'entraide en aidant', $n($c['min'])),
            RewardCatalog::C_SIX_DOFUS => 'Réussir les 7 jeux du jour le même jour',
            RewardCatalog::C_DRACONIROS => 'Trouver le Dofusdle Expert du jour au premier essai',
            RewardCatalog::C_BEAT_TOP_ELO => 'Battre le n°1 d\'un duel',
            RewardCatalog::C_FREE_RANK => $c['top'] === 1 ? 'Détenir le record d\'un mode libre' : sprintf('Entrer dans le top %d d\'un mode libre', $c['top']),
            RewardCatalog::C_FEATS => $c['min'] === 1 ? 'Obtenir un autre haut fait' : sprintf('Obtenir %d autres hauts faits', $c['min']),
            RewardCatalog::C_EVENT => 'Jouer les énigmes spéciales de l\'événement',
            RewardCatalog::C_RANK => sprintf('Atteindre le rang %s', $c['rank']),
            default => '',
        };
    }
}
