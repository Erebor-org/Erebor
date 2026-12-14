<?php

namespace App\Dashboard;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Agrégations de la page d'accueil, en SQL natif (une requête par bloc).
 *
 * Conventions partagées :
 *  - « maintenant » est toujours passé en paramètre (testable, et cohérent dans une même réponse) ;
 *  - un personnage est actif à l'instant t s'il était recruté à t et pas encore parti :
 *    recruited_at <= t AND (NOT is_archived OR archived_at > t). Un archivé sans date
 *    (« départ antérieur au suivi ») est considéré parti depuis toujours ;
 *  - seuls les personnages principaux comptent (les mules sont à part) ;
 *  - rang d'ancienneté atteint à recruited_at + required_days (même règle que la création
 *    d'un personnage), en ne considérant que les rangs classiques (lead = false et
 *    required_days renseigné). Les membres portant un rang de fonction sont exclus des
 *    montées prévues et du fil.
 */
class HomeDashboardQueries
{
    /** Fil « Entrées & sorties » : arrivées (déduites), départs et retours (journal). */
    public const FEED_MOVEMENTS = ['joined', 'left', 'returned'];
    /** Fil « Montées de rang » : montées d'ancienneté (déduites) et changements faits sur le site. */
    public const FEED_PROMOTIONS = ['promoted', 'rank_changed'];

    private const CLASSIC_RANK = 'lead = false AND required_days IS NOT NULL';

    /** Toutes les entrées possibles des fils d'activité (voir activity()), sans filtre ni tri. */
    private const FEED_SQL = <<<'SQL'
        SELECT * FROM (
              SELECT 'joined' AS type, c.recruited_at AS occurred_at, c.id AS character_id,
                     c.pseudo AS character_pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END) AS sex, NULL AS mule_pseudo,
                     jsonb_build_object('recruiter', rec.pseudo) AS details
              FROM characters c
              LEFT JOIN characters rec ON rec.id = c.recruiter_id

              UNION ALL

              SELECT 'promoted', CAST(c.recruited_at::date + r.required_days AS timestamp), c.id,
                     c.pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END), NULL,
                     jsonb_build_object('rank', r.name, 'requiredDays', r.required_days)
              FROM characters c
              JOIN ranks cur ON cur.id = c.rank_id AND cur.lead = false AND cur.required_days IS NOT NULL
              JOIN ranks r ON r.lead = false AND r.required_days IS NOT NULL
                        AND r.required_days > (SELECT MIN(required_days) FROM ranks WHERE lead = false AND required_days IS NOT NULL)
              -- encore membre à la date de la montée
              WHERE NOT (c.is_archived AND (c.archived_at IS NULL OR c.archived_at < c.recruited_at::date + r.required_days))

              UNION ALL

              SELECT e.type, e.occurred_at, e.character_id, e.character_pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END), e.mule_pseudo, e.payload
              FROM guild_event e
              LEFT JOIN characters c ON c.id = e.character_id
        ) feed
        WHERE occurred_at <= CAST(:now AS timestamp)
    SQL;

    /**
     * @param string $retentionSince date (Y-m-d) à partir de laquelle une recrue compte dans la
     *                               fidélité (voir RecruitmentQueries::RETENTION_SINCE)
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly string $retentionSince = RecruitmentQueries::RETENTION_SINCE,
    ) {
    }

    /**
     * Compteurs actifs / archivés / recrutés par moi, leurs valeurs il y a 30 jours,
     * et le flux entrées / sorties sur 30 jours.
     */
    public function counters(\DateTimeImmutable $now, ?int $myCharacterId): array
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT
              COUNT(*) FILTER (WHERE NOT is_archived)                                                 AS active,
              COUNT(*) FILTER (WHERE recruited_at <= :ago AND (NOT is_archived OR archived_at > :ago)) AS active_ago,
              COUNT(*) FILTER (WHERE is_archived)                                                     AS archived,
              COUNT(*) FILTER (WHERE is_archived AND (archived_at IS NULL OR archived_at <= :ago))    AS archived_ago,
              COUNT(*) FILTER (WHERE is_archived AND archived_at IS NULL)                             AS undated_departures,
              COUNT(*) FILTER (WHERE recruiter_id = :me)                                              AS recruited_by_me,
              COUNT(*) FILTER (WHERE recruiter_id = :me AND recruited_at > :ago AND recruited_at <= :now) AS recruited_by_me_30,
              COUNT(*) FILTER (WHERE recruited_at > :ago AND recruited_at <= :now)                    AS entries_30,
              COUNT(*) FILTER (WHERE archived_at > :ago AND archived_at <= :now)                      AS exits_30
            FROM characters
        SQL, [
            'now' => $this->ts($now),
            'ago' => $this->ts($now->modify('-30 days')),
            'me' => $myCharacterId,
        ]);

        $row = array_map('intval', $row);

        return [
            'active' => ['value' => $row['active'], 'delta30' => $row['active'] - $row['active_ago']],
            'archived' => ['value' => $row['archived'], 'delta30' => $row['archived'] - $row['archived_ago']],
            'recruitedByMe' => ['value' => $row['recruited_by_me'], 'delta30' => $row['recruited_by_me_30']],
            'flow30' => [
                'entries' => $row['entries_30'],
                'exits' => $row['exits_30'],
                'net' => $row['entries_30'] - $row['exits_30'],
            ],
            'undatedDepartures' => $row['undated_departures'],
        ];
    }

    /**
     * Fidélité à J+61 : part des recrues encore présentes 61 jours après leur arrivée.
     *
     * Seules les cohortes matures comptent (recrues arrivées il y a au moins 61 jours), sur
     * les $cohortMonths mois de recrutement précédents, et seulement depuis le début du suivi
     * des départs (avant, les recrues déjà parties n'ont pas de date de départ : il ne resterait
     * que celles qui sont restées). Les départs non datés sont exclus et comptés à part.
     * L'évolution compare au même indicateur calculé il y a 30 jours, en points.
     */
    public function retention61(\DateTimeImmutable $now, int $cohortMonths = 6): array
    {
        ['current' => $current, 'previous' => $previous] = $this->retentionAt([
            'current' => $now,
            'previous' => $now->modify('-30 days'),
        ], 61, $cohortMonths);

        return $current + [
            'cohortMonths' => $cohortMonths,
            'deltaPoints' => ($current['rate'] !== null && $previous['rate'] !== null)
                ? $current['rate'] - $previous['rate']
                : null,
        ];
    }

    /**
     * Fidélité à J+$days pour plusieurs dates de référence, en une seule requête (une ligne
     * par date).
     *
     * @param array<string, \DateTimeImmutable> $dates clé => date de référence
     * @return array<string, array{rate: ?int, retained: int, n: int, excluded: int}>
     */
    private function retentionAt(array $dates, int $days, int $cohortMonths): array
    {
        $values = [];
        $params = ['days' => $days, 'months' => $cohortMonths, 'tracked_since' => $this->retentionSince];
        foreach (array_values($dates) as $i => $at) {
            $values[] = sprintf('(%1$d, CAST(:at%1$d AS timestamp))', $i);
            $params["at$i"] = $this->ts($at);
        }

        $rows = $this->connection->fetchAllAssociativeIndexed(sprintf(<<<'SQL'
            SELECT w.k,
              COUNT(c.id) FILTER (WHERE NOT (c.is_archived AND c.archived_at IS NULL)) AS n,
              COUNT(c.id) FILTER (WHERE NOT c.is_archived
                                     OR c.archived_at >= c.recruited_at + make_interval(days => CAST(:days AS int))) AS retained,
              COUNT(c.id) FILTER (WHERE c.is_archived AND c.archived_at IS NULL) AS excluded
            FROM (VALUES %s) AS w(k, at)
            LEFT JOIN characters c
              ON c.recruited_at <= w.at - make_interval(days => CAST(:days AS int))
             AND c.recruited_at >  w.at - make_interval(days => CAST(:days AS int))
                                        - make_interval(months => CAST(:months AS int))
             AND c.recruited_at >= CAST(:tracked_since AS timestamp)
            GROUP BY w.k
        SQL, implode(', ', $values)), $params);

        $result = [];
        foreach (array_keys($dates) as $i => $key) {
            $n = (int) $rows[$i]['n'];
            $retained = (int) $rows[$i]['retained'];
            $result[$key] = [
                'rate' => $n > 0 ? (int) round(100 * $retained / $n) : null,
                'retained' => $retained,
                'n' => $n,
                'excluded' => (int) $rows[$i]['excluded'],
            ];
        }

        return $result;
    }

    /**
     * Position du personnage parmi les membres actifs, du plus ancien au plus récent.
     * Arrivés le même jour = même position (1 + nombre de membres arrivés avant lui).
     * placesGained : places gagnées depuis 30 jours (départs de plus anciens que lui).
     * Null si pas de personnage lié ou si le personnage est archivé.
     */
    public function mySeniorityRank(\DateTimeImmutable $now, ?int $myCharacterId): ?array
    {
        if ($myCharacterId === null) {
            return null;
        }

        $row = $this->connection->fetchAssociative(<<<'SQL'
            WITH me AS (
              SELECT recruited_at::date AS d, is_archived FROM characters WHERE id = :me
            ),
            active_now AS (
              SELECT recruited_at::date AS d FROM characters WHERE NOT is_archived
            ),
            active_ago AS (
              SELECT recruited_at::date AS d FROM characters
              WHERE recruited_at <= CAST(:ago AS timestamp)
                AND (NOT is_archived OR archived_at > CAST(:ago AS timestamp))
            )
            SELECT me.is_archived,
                   me.d <= CAST(:ago AS date)                              AS was_member,
                   (SELECT COUNT(*) FROM active_now)                       AS total,
                   1 + (SELECT COUNT(*) FROM active_now a WHERE a.d < me.d) AS position,
                   1 + (SELECT COUNT(*) FROM active_ago a WHERE a.d < me.d) AS position_ago
            FROM me
        SQL, ['me' => $myCharacterId, 'ago' => $this->ts($now->modify('-30 days'))]);

        if (!$row || $row['is_archived']) {
            return null;
        }

        $total = (int) $row['total'];
        $position = (int) $row['position'];

        return [
            'position' => $position,
            'total' => $total,
            'topPercent' => $total > 0 ? (int) ceil(100 * $position / $total) : null,
            'placesGained' => $row['was_member'] ? (int) $row['position_ago'] - $position : null,
        ];
    }

    /** Entrées / sorties / solde par mois calendaire, sur les 12 derniers mois (mois courant inclus). */
    public function monthlyFlow(\DateTimeImmutable $now): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            WITH months AS (
              SELECT generate_series(
                date_trunc('month', CAST(:now AS timestamp)) - INTERVAL '11 months',
                date_trunc('month', CAST(:now AS timestamp)),
                INTERVAL '1 month'
              ) AS m
            )
            SELECT to_char(months.m, 'YYYY-MM') AS month,
                   COUNT(DISTINCT e.id) AS entries,
                   COUNT(DISTINCT x.id) AS exits
            FROM months
            LEFT JOIN characters e ON e.recruited_at >= months.m AND e.recruited_at < months.m + INTERVAL '1 month'
                                  AND e.recruited_at <= CAST(:now AS timestamp)
            LEFT JOIN characters x ON x.archived_at >= months.m AND x.archived_at < months.m + INTERVAL '1 month'
                                  AND x.archived_at <= CAST(:now AS timestamp)
            GROUP BY months.m
            ORDER BY months.m
        SQL, ['now' => $this->ts($now)]);

        return array_map(fn (array $r) => [
            'month' => $r['month'],
            'entries' => (int) $r['entries'],
            'exits' => (int) $r['exits'],
            'net' => (int) $r['entries'] - (int) $r['exits'],
        ], $rows);
    }

    /** Répartition des classes des membres actifs (personnages principaux). */
    public function classDistribution(): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT class, COUNT(*) AS count
            FROM characters
            WHERE NOT is_archived
            GROUP BY class
            ORDER BY count DESC, class
        SQL);

        return array_map(fn (array $r) => ['class' => $r['class'], 'count' => (int) $r['count']], $rows);
    }

    /** Montées d'ancienneté qui tombent entre aujourd'hui et aujourd'hui + $days (inclus). */
    public function upcomingPromotions(\DateTimeImmutable $now, int $days = 7): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT c.id, c.pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END) AS sex, r.name AS rank, r.required_days,
                   (c.recruited_at::date + r.required_days) AS reached_on
            FROM characters c
            JOIN ranks cur ON cur.id = c.rank_id AND cur.lead = false AND cur.required_days IS NOT NULL
            JOIN ranks r ON r.lead = false AND r.required_days IS NOT NULL
                        AND r.required_days > (SELECT MIN(required_days) FROM ranks WHERE lead = false AND required_days IS NOT NULL)
            WHERE NOT c.is_archived
              AND (c.recruited_at::date + r.required_days) BETWEEN CAST(:today AS date) AND CAST(:today AS date) + CAST(:days AS int)
            ORDER BY reached_on, c.pseudo
        SQL, [
            'today' => $now->format('Y-m-d'),
            'days' => $days,
        ]);

        return array_map(fn (array $r) => [
            'characterId' => (int) $r['id'],
            'pseudo' => $r['pseudo'],
            'class' => $r['class'],
            'sex' => $r['sex'],
            'rank' => $r['rank'],
            'requiredDays' => (int) $r['required_days'],
            'date' => $r['reached_on'],
        ], $rows);
    }

    /**
     * Anniversaires d'ancienneté (1 an, 2 ans…) du mois courant, passés compris. Un membre
     * arrivé un 29 février fête son anniversaire le 28 les années non bissextiles.
     */
    public function anniversaries(\DateTimeImmutable $now): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            WITH p AS (SELECT CAST(:today AS date) AS today)
            SELECT c.id, c.pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END) AS sex, c.recruited_at::date AS recruited_on,
                   (EXTRACT(YEAR FROM p.today) - EXTRACT(YEAR FROM c.recruited_at))::int AS years,
                   make_date(
                     EXTRACT(YEAR FROM p.today)::int,
                     EXTRACT(MONTH FROM c.recruited_at)::int,
                     LEAST(
                       EXTRACT(DAY FROM c.recruited_at)::int,
                       EXTRACT(DAY FROM date_trunc('month', p.today) + INTERVAL '1 month - 1 day')::int
                     )
                   ) AS anniversary_on
            FROM characters c, p
            WHERE NOT c.is_archived
              AND EXTRACT(MONTH FROM c.recruited_at) = EXTRACT(MONTH FROM p.today)
              AND EXTRACT(YEAR FROM c.recruited_at) < EXTRACT(YEAR FROM p.today)
            ORDER BY anniversary_on, c.pseudo
        SQL, ['today' => $now->format('Y-m-d')]);

        $today = $now->format('Y-m-d');

        return array_map(fn (array $r) => [
            'characterId' => (int) $r['id'],
            'pseudo' => $r['pseudo'],
            'class' => $r['class'],
            'sex' => $r['sex'],
            'years' => (int) $r['years'],
            'date' => $r['anniversary_on'],
            'isPast' => $r['anniversary_on'] < $today,
        ], $rows);
    }

    /** Progression du personnage vers son prochain rang d'ancienneté ; null si pas de personnage lié. */
    public function myProgress(\DateTimeImmutable $now, ?int $myCharacterId): ?array
    {
        if ($myCharacterId === null) {
            return null;
        }

        $row = $this->connection->fetchAssociative(sprintf(<<<'SQL'
            SELECT c.id, c.pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id %% 2 = 1 THEN 0 ELSE 1 END) AS sex, c.recruited_at::date AS recruited_on,
                   st.name AS stored_rank, (st.lead OR st.required_days IS NULL) AS stored_rank_special,
                   d.days,
                   cur.name AS current_rank, cur.required_days AS current_days,
                   nxt.name AS next_rank, nxt.required_days AS next_days
            FROM characters c
            JOIN ranks st ON st.id = c.rank_id
            CROSS JOIN LATERAL (SELECT (CAST(:today AS date) - c.recruited_at::date) AS days) d
            LEFT JOIN LATERAL (
              SELECT name, required_days FROM ranks
              WHERE %1$s AND required_days <= GREATEST(d.days, 1)
              ORDER BY required_days DESC LIMIT 1
            ) cur ON true
            LEFT JOIN LATERAL (
              SELECT name, required_days FROM ranks
              WHERE %1$s AND required_days > GREATEST(d.days, 1)
              ORDER BY required_days LIMIT 1
            ) nxt ON true
            WHERE c.id = :me
        SQL, self::CLASSIC_RANK), [
            'today' => $now->format('Y-m-d'),
            'me' => $myCharacterId,
        ]);

        if (!$row) {
            return null;
        }

        $days = (int) $row['days'];
        $currentDays = $row['current_days'] !== null ? (int) $row['current_days'] : null;
        $nextDays = $row['next_days'] !== null ? (int) $row['next_days'] : null;

        return [
            'characterId' => (int) $row['id'],
            'pseudo' => $row['pseudo'],
            'class' => $row['class'],
            'sex' => $row['sex'],
            'recruitedAt' => $row['recruited_on'],
            'seniorityDays' => $days,
            'storedRank' => $row['stored_rank'],
            'storedRankIsSpecial' => (bool) $row['stored_rank_special'],
            'seniorityRank' => $row['current_rank'] ? ['name' => $row['current_rank'], 'requiredDays' => $currentDays] : null,
            'nextRank' => $row['next_rank'] ? [
                'name' => $row['next_rank'],
                'requiredDays' => $nextDays,
                'daysLeft' => $nextDays - $days,
                'date' => (new \DateTimeImmutable($row['recruited_on']))->modify("+$nextDays days")->format('Y-m-d'),
            ] : null,
            'progressPercent' => ($nextDays !== null && $currentDays !== null && $nextDays > $currentDays)
                ? (int) floor(100 * max(0, $days - $currentDays) / ($nextDays - $currentDays))
                : 100,
        ];
    }

    /**
     * Échelle des rangs d'ancienneté (la montagne et l'escalier de l'accueil), en une requête.
     *
     * Pour chaque rang classique, trié par seuil : le nombre de personnages principaux actifs
     * dont le rang d'ancienneté calculé (même règle que myProgress, au moins 1 jour le jour de
     * l'arrivée) est ce rang, et les $sampleSize plus anciens d'entre eux. Un membre qui porte
     * un rang de fonction est compté à son rang d'ancienneté. Les mules (table à part) et les
     * archivés ne comptent pas.
     *
     * @return list<array{id: int, name: string, requiredDays: int, description: string, memberCount: int, sample: list<string>}>
     */
    public function ranksLadder(\DateTimeImmutable $now, int $sampleSize = 3): array
    {
        // Rang classique (voir CLASSIC_RANK), ici avec l'alias r.
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            WITH seniority AS (
              SELECT c.id, c.pseudo, c.recruited_at,
                     (SELECT r.id FROM ranks r
                       WHERE r.lead = false AND r.required_days IS NOT NULL
                         AND r.required_days <= GREATEST(CAST(:today AS date) - c.recruited_at::date, 1)
                       ORDER BY r.required_days DESC LIMIT 1) AS rank_id
              FROM characters c
              WHERE NOT c.is_archived
            ),
            ranked AS (
              SELECT rank_id, pseudo,
                     ROW_NUMBER() OVER (PARTITION BY rank_id ORDER BY recruited_at, pseudo, id) AS rn,
                     COUNT(*) OVER (PARTITION BY rank_id) AS n
              FROM seniority
              WHERE rank_id IS NOT NULL
            )
            SELECT r.id, r.name, r.required_days, r.description,
                   COALESCE(MAX(k.n), 0) AS member_count,
                   COALESCE(json_agg(k.pseudo ORDER BY k.rn) FILTER (WHERE k.rn <= CAST(:sample AS int)), '[]') AS sample
            FROM ranks r
            LEFT JOIN ranked k ON k.rank_id = r.id
            WHERE r.lead = false AND r.required_days IS NOT NULL
            GROUP BY r.id
            ORDER BY r.required_days, r.id
        SQL, [
            'today' => $now->format('Y-m-d'),
            'sample' => $sampleSize,
        ]);

        return array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'requiredDays' => (int) $r['required_days'],
            'description' => $r['description'],
            'memberCount' => (int) $r['member_count'],
            'sample' => json_decode($r['sample'], true),
        ], $rows);
    }

    /**
     * La table ronde (clé d'API « council ») : les personnages actifs dont le rang enregistré
     * est un rang `lead`, groupés par rang. Ordre : Vieux roi, Main du roi, Conseiller, puis
     * les autres rangs lead par nom. Enrôleur et Troubadour n'y siègent pas (décision de
     * Damien, 8 décembre 2026). Pseudo et classe seulement.
     *
     * @return list<array{rank: string, lead: bool, recruiter: bool, members: list<array{characterId: int, pseudo: string, class: ?string, sex: int}>}>
     */
    public function council(): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT r.id AS rank_id, r.name AS rank_name, r.lead, r.recruiter,
                   c.id, c.pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END) AS sex
            FROM characters c
            JOIN ranks r ON r.id = c.rank_id
            WHERE NOT c.is_archived
              AND r.lead
            ORDER BY CASE r.name
                       WHEN 'Vieux roi' THEN 1 WHEN 'Main du roi' THEN 2 WHEN 'Conseiller' THEN 3 ELSE 4
                     END,
                     r.name, r.id, c.pseudo, c.id
        SQL);

        $groups = [];
        foreach ($rows as $r) {
            $id = (int) $r['rank_id'];
            $groups[$id] ??= [
                'rank' => $r['rank_name'],
                'lead' => (bool) $r['lead'],
                'recruiter' => (bool) $r['recruiter'],
                'members' => [],
            ];
            $groups[$id]['members'][] = [
                'characterId' => (int) $r['id'],
                'pseudo' => $r['pseudo'],
                'class' => $r['class'],
                'sex' => $r['sex'],
            ];
        }

        return array_values($groups);
    }

    /**
     * Fil d'activité, du plus récent au plus ancien, limité aux types demandés (voir
     * FEED_MOVEMENTS et FEED_PROMOTIONS) : arrivées (recruited_at), montées d'ancienneté
     * (calculées) et événements du journal.
     *
     * @param list<string> $types
     */
    public function activity(\DateTimeImmutable $now, array $types, int $limit = 20, int $offset = 0): array
    {
        $rows = $this->connection->fetchAllAssociative(self::FEED_SQL . <<<'SQL'
              AND type IN (:types)
            ORDER BY occurred_at DESC, character_pseudo, character_id
            LIMIT CAST(:limit AS int) OFFSET CAST(:offset AS int)
        SQL, [
            'now' => $this->ts($now),
            'types' => $types,
            'limit' => $limit,
            'offset' => $offset,
        ], [
            'types' => ArrayParameterType::STRING,
        ]);

        return array_map(fn (array $r) => $this->feedEntry($r), $rows);
    }

    /**
     * Premières pages de plusieurs fils en une seule requête : même résultat que
     * activity($now, $types, $limit) pour chaque fil.
     *
     * @param array<string, array{0: list<string>, 1: int}> $feeds clé => [types, limite]
     * @return array<string, list<array>>
     */
    public function activityFeeds(\DateTimeImmutable $now, array $feeds): array
    {
        $cases = [];
        $limits = [];
        $params = ['now' => $this->ts($now)];
        $types = [];
        foreach (array_values($feeds) as $i => [$feedTypes, $limit]) {
            $cases[] = "WHEN type IN (:types$i) THEN $i";
            $limits[] = "WHEN $i THEN CAST(:limit$i AS int)";
            $params["types$i"] = $feedTypes;
            $params["limit$i"] = $limit;
            $types["types$i"] = ArrayParameterType::STRING;
        }

        // Un type appartient à un seul fil (FEED_MOVEMENTS et FEED_PROMOTIONS sont disjoints).
        $rows = $this->connection->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT * FROM (
              SELECT f.*, ROW_NUMBER() OVER (PARTITION BY f.feed_idx ORDER BY f.occurred_at DESC, f.character_pseudo, f.character_id) AS rn
              FROM (SELECT e.*, CASE %s END AS feed_idx FROM (%s) e) f
              WHERE f.feed_idx IS NOT NULL
            ) ranked
            WHERE rn <= CASE feed_idx %s END
            ORDER BY feed_idx, rn
        SQL, implode(' ', $cases), self::FEED_SQL, implode(' ', $limits)), $params, $types);

        $keys = array_keys($feeds);
        $result = array_fill_keys($keys, []);
        foreach ($rows as $r) {
            $result[$keys[(int) $r['feed_idx']]][] = $this->feedEntry($r);
        }

        return $result;
    }

    private function feedEntry(array $r): array
    {
        return [
            'type' => $r['type'],
            'occurredAt' => $r['occurred_at'],
            'characterId' => $r['character_id'] !== null ? (int) $r['character_id'] : null,
            'pseudo' => $r['character_pseudo'],
            'class' => $r['class'],
            'sex' => $r['sex'],
            'mulePseudo' => $r['mule_pseudo'],
            'details' => json_decode($r['details'] ?? '{}', true) ?: [],
        ];
    }

    /** Recrues actives arrivées il y a moins de $days jours, avec leurs signaux d'alerte. */
    public function freshRecruits(\DateTimeImmutable $now, int $days = 30): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT c.id, c.pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END) AS sex, c.recruited_at::date AS recruited_on,
                   (CAST(:today AS date) - c.recruited_at::date) AS days,
                   rec.pseudo AS recruiter,
                   (SELECT COUNT(*) FROM warnings w WHERE w.character_id = c.id) AS warnings,
                   (SELECT COUNT(*) FROM ghost_vote v JOIN ghost_round gr ON gr.id = v.round_id
                     WHERE v.character_id = c.id AND gr.closed_at IS NULL) AS ghost_votes
            FROM characters c
            LEFT JOIN characters rec ON rec.id = c.recruiter_id
            WHERE NOT c.is_archived
              AND c.recruited_at::date > CAST(:today AS date) - CAST(:days AS int)
              AND c.recruited_at <= CAST(:now AS timestamp)
            ORDER BY c.recruited_at DESC, c.pseudo
        SQL, [
            'today' => $now->format('Y-m-d'),
            'now' => $this->ts($now),
            'days' => $days,
        ]);

        return array_map(fn (array $r) => [
            'characterId' => (int) $r['id'],
            'pseudo' => $r['pseudo'],
            'class' => $r['class'],
            'sex' => $r['sex'],
            'recruitedAt' => $r['recruited_on'],
            'days' => (int) $r['days'],
            'recruiter' => $r['recruiter'],
            'warnings' => (int) $r['warnings'],
            'ghostVotes' => (int) $r['ghost_votes'],
        ], $rows);
    }

    private function ts(\DateTimeImmutable $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}
