<?php

namespace App\Taverne\Reward;

use App\Taverne\Appearance\AppearanceService;
use App\Taverne\ParisDay;
use App\Taverne\Renown\LadderQueries;
use App\Taverne\Season\ChampionService;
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
    public const SECRET_HOW_TO = 'Un haut fait de la Taverne : il se révèle quand tu l\'obtiens.';
    private const CURVE_DAYS = 365;
    private const PROGRESS_SERIES = [RewardCatalog::SCORE, RewardCatalog::OMEGA, RewardCatalog::SONGEUR, RewardCatalog::ENTRAIDE, RewardCatalog::RANG];

    public function __construct(
        private readonly Connection $db,
        private readonly RewardRules $rules,
        private readonly LadderQueries $ladders,
        private readonly AppearanceService $appearance,
        private readonly ParisDay $paris,
        private readonly ChampionService $champions,
        private readonly SeniorityRanks $seniority,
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
        $best = $this->bestPlays($userId);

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
                // Comment la débloquer (spec 10.1, § 7) : pour une récompense pas encore obtenue.
                'howTo' => $mine !== null ? null : ($secret ? self::SECRET_HOW_TO : self::howTo($r['condition'])),
                'rarityPct' => $rarity[$code] ?? null,
                'cta' => $mine !== null || $secret ? null : self::cta($r['condition']),
                'best' => $mine !== null || $secret ? null : ($best[$r['condition']['type']] ?? null),
            ];
        }

        return ['items' => $items, 'categories' => array_values(array_unique(RewardCatalog::CATEGORIES))];
    }

    /**
     * GET /me/taverne/progress. En bref (`$brief`, pour GET /taverne/today, qui n'en lit que la
     * Renommée du jour et de la saison, les séries de jours et la prochaine récompense) : sans la
     * courbe ni les totaux de toujours, trois requêtes de moins à chaque visite.
     */
    public function progressOf(int $userId, bool $brief = false): array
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
                'games' => $brief ? null : $this->ladders->total($userId, V::LADDER_GAMES),
                'gamesSeason' => $this->ladders->total($userId, V::LADDER_GAMES, $season),
                'gamesToday' => $this->ladders->ofDay($userId, V::LADDER_GAMES, $this->paris->today()),
                'help' => $brief ? null : $this->ladders->total($userId, V::LADDER_HELP),
            ],
            'daysPlayed' => $stats['daysPlayed'],
            'bestStreak' => $stats['bestStreak'],
            'streak' => $this->streak($userId),
            'rewardsCount' => count($owned),
            'series' => $series,
            'curve' => $brief ? [] : $this->curve($userId),
        ];
    }

    /** GET /members/{characterId}/taverne : l'onglet Taverne de la fiche publique. */
    public function memberTab(int $characterId): array
    {
        $userId = $this->db->fetchOne('SELECT id FROM "user" WHERE character_id = ?', [$characterId]);
        if ($userId === false) {
            return ['card' => null, 'renown' => null, 'rewards' => [], 'curve' => [], 'palmares' => []];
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
            // Le palmarès : une ligne par podium de l'Ascension, pour toujours (spec 10.1, § 11).
            'palmares' => $this->champions->palmares($userId, (int) ($card['sex'] ?? 0)),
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
        // Les rangs atteints sont débloqués par l'ancienneté, même sans avoir joué (pas de date :
        // ils seront donnés pour de bon à la prochaine évaluation des récompenses).
        foreach ($this->seniority->reachedCodesOf($userId) as $code) {
            $out[$code] ??= ['at' => null, 'seasons' => []];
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

        // `have` et `need` (spec 10.1, § 7) ; `value` et `target` restent pour les pages existantes.
        return $target === null ? null : ['value' => min($value, $target), 'target' => $target, 'have' => min($value, $target), 'need' => $target];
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

    /**
     * La meilleure partie du membre, pour les récompenses qui en dépendent (spec 10.1, § 7) :
     * Draconiros, le Dofusdle Expert du jour trouvé au premier essai. Le moins d'essais, puis le
     * plus récent : « Ta meilleure partie : 3 essais, le 12 déc. ».
     *
     * @return array<string, string>
     */
    private function bestPlays(int $userId): array
    {
        $row = $this->db->fetchAssociative(<<<'SQL'
            SELECT jsonb_array_length(p.guesses) AS tries, z.day
            FROM taverne_play p JOIN taverne_puzzle z ON z.id = p.puzzle_id
            WHERE p.user_id = ? AND p.mode = 'DAILY' AND p.status = 'GAGNEE' AND z.game = 'DOFUSDLE' AND z.level = 'EXPERT'
            ORDER BY jsonb_array_length(p.guesses) ASC, z.day DESC
            LIMIT 1
            SQL, [$userId]);
        if ($row === false) {
            return [];
        }
        $tries = (int) $row['tries'];
        $months = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
        [, $m, $d] = explode('-', substr((string) $row['day'], 0, 10));

        return [RewardCatalog::C_DRACONIROS => sprintf('Ta meilleure partie : %d essai%s, le %d %s', $tries, $tries > 1 ? 's' : '', (int) $d, $months[(int) $m - 1])];
    }

    /** Comment débloquer une récompense, en une phrase claire (spec 10.1, § 7). */
    public static function howTo(array $c): string
    {
        $n = fn (int $v) => number_format($v, 0, ',', "\u{202F}");

        return match ($c['type']) {
            RewardCatalog::C_RENOWN_GAMES => sprintf('Atteindre %s de Renommée des jeux (cumulée, jamais remise à zéro).', $n($c['min'])),
            RewardCatalog::C_DUELS_PLAYED => 'Jouer un premier duel (les duels arrivent bientôt).',
            RewardCatalog::C_ELO_PEAK => sprintf('Atteindre une cote de %s en duel.', $n($c['min'])),
            RewardCatalog::C_SEASON_PODIUM => $c['place'] === 1
                ? 'Finir 1ᵉʳ de l\'Ascension d\'un mois (la Renommée des jeux du mois).'
                : sprintf('Finir %dᵉ de l\'Ascension d\'un mois (la Renommée des jeux du mois).', $c['place']),
            RewardCatalog::C_SEASON_DUEL_FIRST => 'Finir 1ᵉʳ d\'un classement de duel un mois.',
            RewardCatalog::C_DAYS_PLAYED => sprintf('Jouer au moins une énigme du jour pendant %s jours.', $n($c['min'])),
            RewardCatalog::C_STREAK => sprintf('Jouer au moins une énigme du jour %s jours d\'affilée.', $n($c['min'])),
            RewardCatalog::C_HELP_OUTINGS => $c['min'] === 1 ? 'Aider lors d\'une sortie d\'entraide.' : sprintf('Aider lors de %s sorties d\'entraide.', $n($c['min'])),
            RewardCatalog::C_SIX_DOFUS => 'Réussir les 7 jeux du jour le même jour.',
            RewardCatalog::C_DRACONIROS => 'Trouver le Dofusdle Expert du jour au premier essai, sans indice.',
            RewardCatalog::C_BEAT_TOP_ELO => 'Battre le n°1 d\'un classement de duel.',
            RewardCatalog::C_FREE_RANK => $c['top'] === 1 ? 'Détenir le record d\'un mode libre.' : sprintf('Entrer dans le top %d d\'un mode libre.', $c['top']),
            RewardCatalog::C_FEATS => $c['min'] === 1 ? 'Obtenir un autre haut fait de la Taverne.' : sprintf('Obtenir %d autres hauts faits de la Taverne.', $c['min']),
            RewardCatalog::C_EVENT => 'Jouer les énigmes spéciales de l\'événement, quand il revient.',
            RewardCatalog::C_RANK => sprintf('Atteindre le rang %s par l\'ancienneté dans la guilde.', $c['rank']),
            RewardCatalog::C_EVENT_SEASON_PLACE => $c['place'] === 1
                ? sprintf('Finir 1ᵉʳ du classement des événements %d.', $c['season'])
                : sprintf('Finir %dᵉ du classement des événements %d.', $c['place'], $c['season']),
            RewardCatalog::C_EVENT_PARTICIPATIONS => sprintf('Participer à %d événements de guilde dans une même saison.', $c['min']),
            default => self::conditionLabel($c),
        };
    }

    /**
     * Où aller pour la débloquer (spec 10.1, § 7), ou null quand rien ne s'y joue encore (duels,
     * événements) ou que seul le temps compte (rangs).
     *
     * @return array{label: string, to: string}|null
     */
    public static function cta(array $c): ?array
    {
        return match ($c['type']) {
            RewardCatalog::C_DRACONIROS => ['label' => 'Jouer le Dofusdle Expert', 'to' => '/taverne/dofusdle?niveau=expert'],
            RewardCatalog::C_RENOWN_GAMES, RewardCatalog::C_DAYS_PLAYED, RewardCatalog::C_STREAK, RewardCatalog::C_SIX_DOFUS, RewardCatalog::C_FEATS => ['label' => 'Aller à la Taverne', 'to' => '/taverne'],
            RewardCatalog::C_SEASON_PODIUM => ['label' => 'Voir l\'Ascension', 'to' => '/classements?classement=ascension'],
            RewardCatalog::C_FREE_RANK => ['label' => 'Jouer en mode libre', 'to' => '/taverne/dofusdle?mode=libre'],
            RewardCatalog::C_HELP_OUTINGS => ['label' => 'Voir l\'entraide', 'to' => '/entraide'],
            RewardCatalog::C_EVENT_SEASON_PLACE, RewardCatalog::C_EVENT_PARTICIPATIONS => ['label' => 'Voir les événements', 'to' => '/evenements'],
            default => null,
        };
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
            RewardCatalog::C_EVENT_SEASON_PLACE => sprintf('Finir n°%d de la saison %d des événements', $c['place'], $c['season']),
            RewardCatalog::C_EVENT_PARTICIPATIONS => sprintf('%d événements dans une saison', $c['min']),
            default => '',
        };
    }
}
