<?php

namespace App\Taverne\Renown;

use App\Taverne\Appearance\AppearanceService;
use App\Taverne\ParisDay;
use App\Taverne\Scoring;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Les deux classements des jeux (spec 10.1, § 8) :
 * - **l'Ascension** : la Renommée des jeux de la période, ×2 compris (`renown_entry`) ; elle fait
 *   les champions du mois ;
 * - **la Précision** : les points obtenus sur les points possibles des énigmes du jour terminées,
 *   lissés. Pour chaque membre, sur la période :
 *   E = énigmes terminées (trouvées, perdues, abandonnées ; Dofusdle Normal et Expert comptent
 *   pour deux), T = trouvées, P = points obtenus (sans le ×2, que `score` ne contient jamais),
 *   Pmax = points maximum de ces énigmes (50, ou 75 en Dofusdle Expert). Sur toute la guilde :
 *   m = ΣP ÷ ΣPmax et a = ΣPmax ÷ ΣE. Précision = (P + C·m·a) ÷ (Pmax + C·a) : chacun part avec
 *   C énigmes à la moyenne de la guilde ; classé à partir de `min` énigmes.
 *
 * Lot 16 : rien d'avant l'entrée en guilde ne compte (voir LadderQueries).
 *
 * Une seule requête : la Renommée et les parties de chaque membre actif, et les totaux de la
 * guilde ; le rang dans chaque classement en sort, donc la place dans l'autre aussi.
 * Le mot « ascension » est celui du code comme de l'écran ; jamais « brut » ni « pondéré ».
 */
final class GamesLadder
{
    public const ASCENSION = 'ascension';
    public const PRECISION = 'precision';
    public const LIST = 50;

    public function __construct(
        private readonly Connection $db,
        private readonly AppearanceService $appearance,
        private readonly ParisDay $paris,
        private readonly Scoring $scoring,
        #[Autowire('%app.taverne.precision_prior%')] private readonly int $prior = 10,
        #[Autowire('%app.taverne.precision_min%')] private readonly int $min = 10,
    ) {
    }

    public function prior(): int
    {
        return $this->prior;
    }

    public function min(): int
    {
        return $this->min;
    }

    /**
     * Les deux classements d'une période, pour tous les membres actifs qui y ont joué ou gagné
     * de la Renommée : par userId, avec le rang dans chacun (null : pas classé).
     *
     * @param string|null $season « AAAA-MM » (la saison), ou null
     * @param \DateTimeInterface|null $day un jour de Paris (« Aujourd'hui »), ou null
     *
     * @return array<int, array{userId: int, renown: int, played: int, found: int, points: int, pointsMax: int, precision: ?float, ranked: bool, ascension: ?int, precisionRank: ?int}>
     */
    public function standings(?string $season = null, ?\DateTimeInterface $day = null): array
    {
        $from = $to = null;
        if ($day !== null) {
            $from = ParisDay::format($day);
            $to = ParisDay::format(\DateTimeImmutable::createFromInterface($day)->modify('+1 day'));
        } elseif ($season !== null) {
            [$start, $end] = ParisDay::seasonBounds($season);
            [$from, $to] = [ParisDay::format($start), ParisDay::format($end)];
        }

        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            WITH r AS (
                SELECT e.user_id, sum(e.points) AS renown, max(e.created_at) AS reached_at
                FROM renown_entry e JOIN "user" eu ON eu.id = e.user_id JOIN characters c ON c.id = eu.character_id
                WHERE e.ladder = :ladder
                  AND (c.joined_guild_at IS NULL OR e.created_at >= c.joined_guild_at AT TIME ZONE 'UTC')
                  AND (CAST(:from AS date) IS NULL OR (e.day >= CAST(:from AS date) AND e.day < CAST(:to AS date)))
                GROUP BY e.user_id
            ), p AS (
                SELECT p.user_id, count(*) AS played, count(*) FILTER (WHERE p.status = 'GAGNEE') AS found,
                       sum(p.score) AS points,
                       sum(CASE WHEN z.game = 'DOFUSDLE' AND z.level = 'EXPERT' THEN CAST(:maxExpert AS int) ELSE CAST(:maxNormal AS int) END) AS points_max
                FROM taverne_play p JOIN taverne_puzzle z ON z.id = p.puzzle_id
                JOIN "user" pu ON pu.id = p.user_id JOIN characters c ON c.id = pu.character_id
                WHERE (c.joined_guild_at IS NULL OR p.started_at >= c.joined_guild_at AT TIME ZONE 'UTC')
                  AND p.mode = 'DAILY' AND p.status IN ('GAGNEE', 'PERDUE', 'ABANDON')
                  AND (CAST(:from AS date) IS NULL OR (z.day >= CAST(:from AS date) AND z.day < CAST(:to AS date)))
                GROUP BY p.user_id
            )
            SELECT u.id AS user_id, coalesce(r.renown, 0) AS renown, r.reached_at,
                   coalesce(p.played, 0) AS played, coalesce(p.found, 0) AS found,
                   coalesce(p.points, 0) AS points, coalesce(p.points_max, 0) AS points_max,
                   sum(coalesce(p.points, 0)) OVER () AS guild_points,
                   sum(coalesce(p.points_max, 0)) OVER () AS guild_max,
                   sum(coalesce(p.played, 0)) OVER () AS guild_played
            FROM "user" u
            JOIN characters c ON c.id = u.character_id AND c.is_archived = false
            LEFT JOIN r ON r.user_id = u.id
            LEFT JOIN p ON p.user_id = u.id
            WHERE r.user_id IS NOT NULL OR p.user_id IS NOT NULL
            ORDER BY renown DESC, r.reached_at ASC NULLS LAST, u.id ASC
            SQL, [
            'ladder' => V::LADDER_GAMES,
            'from' => $from,
            'to' => $to,
            'maxNormal' => $this->scoring->max(V::DOFUSDLE, V::LEVEL_NORMAL),
            'maxExpert' => $this->scoring->max(V::DOFUSDLE, V::LEVEL_EXPERT),
        ]);

        $out = [];
        $rank = 0;
        foreach ($rows as $row) {
            $renown = (int) $row['renown'];
            $out[(int) $row['user_id']] = [
                'userId' => (int) $row['user_id'],
                'renown' => $renown,
                'played' => (int) $row['played'],
                'found' => (int) $row['found'],
                'points' => (int) $row['points'],
                'pointsMax' => (int) $row['points_max'],
                'precision' => $day === null ? self::precision((int) $row['points'], (int) $row['points_max'], (int) $row['guild_points'], (int) $row['guild_max'], (int) $row['guild_played'], $this->prior) : null,
                'ranked' => false,
                // Ascension : la Renommée de la période ; à égalité, le premier arrivé au total.
                'ascension' => $renown > 0 ? ++$rank : null,
                'precisionRank' => null,
            ];
        }

        // Précision : classé à partir de `min` énigmes ; à égalité, celui qui a le plus joué.
        if ($day === null) {
            $ranked = array_filter($out, fn (array $r) => $r['played'] >= $this->min && $r['precision'] !== null);
            uasort($ranked, fn (array $a, array $b) => [$b['precision'], $b['played'], $a['userId']] <=> [$a['precision'], $a['played'], $b['userId']]);
            $n = 0;
            foreach (array_keys($ranked) as $id) {
                $out[$id]['ranked'] = true;
                $out[$id]['precisionRank'] = ++$n;
            }
        }

        return $out;
    }

    /**
     * La Précision lissée (voir la classe), entre 0 et 1, ou null sans aucune énigme jouée dans la
     * guilde. Sans partie, un membre vaut la moyenne de la guilde.
     */
    public static function precision(int $points, int $pointsMax, int $guildPoints, int $guildMax, int $guildPlayed, int $prior): ?float
    {
        if ($guildPlayed === 0 || $guildMax === 0) {
            return null;
        }
        $m = $guildPoints / $guildMax;
        $a = $guildMax / $guildPlayed;

        return ($points + $prior * $m * $a) / ($pointsMax + $prior * $a);
    }

    /**
     * GET /taverne/ladders/jeux?period=JOUR|SAISON|TOUJOURS&mode=ascension|precision : la liste du
     * classement choisi (50), son podium, et « Mon classement », toujours présent.
     */
    public function show(int $userId, ?string $period, ?string $mode, ?string $season = null): array
    {
        $period ??= V::PERIOD_SEASON;
        $mode ??= self::ASCENSION;
        if (!in_array($period, [V::PERIOD_DAY, V::PERIOD_SEASON, V::PERIOD_ALL], true)) {
            throw TaverneError::invalid('Période : JOUR, SAISON ou TOUJOURS.');
        }
        if (!in_array($mode, [self::ASCENSION, self::PRECISION], true)) {
            throw TaverneError::invalid('Classement : ascension ou precision.');
        }
        if ($season !== null && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $season)) {
            throw TaverneError::invalid('Saison : AAAA-MM.');
        }
        $today = $this->paris->today();
        $current = ParisDay::season($today);
        $season = $period === V::PERIOD_SEASON ? ($season ?? $current) : null;
        $standings = $this->standings($season, $period === V::PERIOD_DAY ? $today : null);

        $list = $this->ordered($standings, $mode);
        $shown = array_slice($list, 0, self::LIST);
        $mine = $standings[$userId] ?? ['userId' => $userId, 'renown' => 0, 'played' => 0, 'found' => 0, 'points' => 0, 'pointsMax' => 0, 'precision' => null, 'ranked' => false, 'ascension' => null, 'precisionRank' => null];
        $cards = $this->appearance->cards(array_values(array_unique(array_merge(array_column($shown, 'userId'), [$userId]))));
        $line = fn (array $r) => $this->line($r, $mode, $cards[$r['userId']] ?? null, $r['userId'] === $userId);
        $items = array_map($line, $shown);
        $ranked = array_values(array_filter($items, fn (array $i) => $i['rank'] !== null));

        return [
            'ladder' => V::LADDER_GAMES,
            'mode' => $mode,
            'period' => $period,
            'season' => $season,
            'day' => $period === V::PERIOD_DAY ? ParisDay::format($today) : null,
            // Le jour de Paris (le compte à rebours de la saison : le navigateur ne calcule pas le mois).
            'today' => ParisDay::format($today),
            'currentSeason' => $current,
            // La Précision n'a pas de sens sur un jour (7 à 8 énigmes au plus).
            'precisionAvailable' => $period !== V::PERIOD_DAY,
            'precisionMin' => $this->min,
            'precisionPrior' => $this->prior,
            'seasonEndsAt' => ParisDay::format(ParisDay::seasonBounds($current)[1]),
            'podium' => array_slice($ranked, 0, 3),
            'items' => $items,
            'me' => $line($mine),
            'total' => count(array_filter($list, fn (array $r) => ($mode === self::ASCENSION ? $r['ascension'] : $r['precisionRank']) !== null)),
        ];
    }

    /**
     * Les lignes du classement choisi : les classés dans l'ordre ; en Précision, puis les non
     * classés (moins de `min` énigmes), du plus joueur au moins joueur.
     *
     * @return array<int, array<string, mixed>>
     */
    public function ordered(array $standings, string $mode): array
    {
        if ($mode === self::ASCENSION) {
            $rows = array_filter($standings, fn (array $r) => $r['ascension'] !== null);
            usort($rows, fn (array $a, array $b) => $a['ascension'] <=> $b['ascension']);

            return $rows;
        }
        $ranked = array_filter($standings, fn (array $r) => $r['precisionRank'] !== null);
        usort($ranked, fn (array $a, array $b) => $a['precisionRank'] <=> $b['precisionRank']);
        $rest = array_filter($standings, fn (array $r) => $r['precisionRank'] === null && $r['played'] > 0);
        usort($rest, fn (array $a, array $b) => [$b['played'], $a['userId']] <=> [$a['played'], $b['userId']]);

        return [...$ranked, ...$rest];
    }

    /** Une ligne : le rang dans ce classement, la place dans l'autre, les chiffres, la carte. */
    public function line(array $r, string $mode, ?array $card, bool $isMe): array
    {
        $asc = $mode === self::ASCENSION;

        return [
            'rank' => $asc ? $r['ascension'] : $r['precisionRank'],
            'otherRank' => $asc ? $r['precisionRank'] : $r['ascension'],
            'renown' => $r['renown'],
            'played' => $r['played'],
            'found' => $r['found'],
            'points' => $r['points'],
            'pointsMax' => $r['pointsMax'],
            'precision' => $r['precision'] !== null ? round($r['precision'], 4) : null,
            'ranked' => $r['ranked'],
            'me' => $isMe,
        ] + AppearanceService::forLadder($card, $isMe);
    }
}
