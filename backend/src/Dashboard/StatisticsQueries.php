<?php

namespace App\Dashboard;

use Doctrine\DBAL\Connection;

/**
 * Agrégations de la page Statistiques (« Le recensement d'Erebor »), en SQL natif et groupé.
 *
 * Périmètre de base : les personnages principaux actifs (archivés exclus). Les filtres
 * (rang, recruteur, période d'arrivée) se combinent ; chaque requête partage le même
 * fragment WHERE (voir where()).
 *
 * Exceptions voulues (décisions du 10 décembre 2026, spec 07) :
 *  - activeMembersTotal ignore tous les filtres (« Filtré : n membres sur 152 ») ;
 *  - flows compte aussi les archivés (une arrivée reste une arrivée), n'applique que le filtre
 *    recruteur (aux arrivées et aux départs) et couvre toujours les 12 derniers mois.
 *
 * @phpstan-type Filters array{roleId: ?int, recruiterId: ?int, start: ?\DateTimeImmutable, end: ?\DateTimeImmutable}
 */
class StatisticsQueries
{
    public const FLOW_MONTHS = 12;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Les clés historiques de GET /statistics, plus la médiane, les figures et le total sans filtre.
     *
     * @param Filters $filters
     */
    public function overview(array $filters, \DateTimeImmutable $now): array
    {
        [$where, $params] = $this->where($filters);

        // Une ligne par personnage filtré, avec son nombre de mules actives : base de tous les blocs.
        $base = <<<SQL
            WITH f AS (
              SELECT c.id, c.pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END) AS sex, c.recruited_at, c.rank_id, c.recruiter_id,
                     (SELECT COUNT(*) FROM mules m WHERE m.main_character_id = c.id AND NOT m.is_archived) AS mules
              FROM characters c
              WHERE {$where}
            )
        SQL;

        $totals = $this->connection->fetchAssociative($base . <<<'SQL'
            SELECT COUNT(*) AS members,
                   COALESCE(SUM(f.mules), 0) AS mules,
                   percentile_cont(0.5) WITHIN GROUP (
                     ORDER BY GREATEST(1, CAST(:today AS date) - f.recruited_at::date)
                   ) AS median_days
            FROM f
        SQL, $params + ['today' => $now->format('Y-m-d')]);

        $totalCharacters = (int) $totals['members'];

        $bootyCounts = [];
        foreach ($this->connection->fetchAllAssociative($base . 'SELECT f.mules, COUNT(*) AS n FROM f GROUP BY f.mules', $params) as $r) {
            $bootyCounts['B' . ((int) $r['mules'] + 1)] = (int) $r['n'];
        }
        ksort($bootyCounts);

        $classCounts = [];
        foreach ($this->connection->fetchAllAssociative($base . 'SELECT f.class, COUNT(*) AS n FROM f GROUP BY f.class', $params) as $r) {
            $classCounts[$r['class']] = (int) $r['n'];
        }
        ksort($classCounts);
        $classDistribution = $classCounts;
        if ($totalCharacters > 0) {
            foreach ($classDistribution as $class => $count) {
                $classDistribution[$class] = round(($count / $totalCharacters) * 100);
            }
        }

        $recruiterPerformance = [];
        $rows = $this->connection->fetchAllAssociative($base . <<<'SQL'
            SELECT rec.id, rec.pseudo, rec.class, COALESCE(rec.sex, CASE WHEN rec.id % 2 = 1 THEN 0 ELSE 1 END) AS sex, COUNT(*) AS n
            FROM f
            JOIN characters rec ON rec.id = f.recruiter_id
            GROUP BY rec.id, rec.pseudo, rec.class, rec.sex
            ORDER BY n DESC, rec.pseudo, rec.id
        SQL, $params);
        foreach ($rows as $r) {
            // Indexé par pseudo comme avant ; deux recruteurs homonymes se cumulent comme avant.
            if (isset($recruiterPerformance[$r['pseudo']])) {
                $recruiterPerformance[$r['pseudo']]['count'] += (int) $r['n'];
                continue;
            }
            $recruiterPerformance[$r['pseudo']] = ['count' => (int) $r['n'], 'class' => $r['class'], 'sex' => $r['sex'], 'id' => (int) $r['id']];
        }
        uasort($recruiterPerformance, fn (array $a, array $b) => $b['count'] - $a['count']);

        $memberRolesDistribution = [];
        $rows = $this->connection->fetchAllAssociative($base . <<<'SQL'
            SELECT r.name, COUNT(*) AS n
            FROM f
            JOIN ranks r ON r.id = f.rank_id
            GROUP BY r.name
            ORDER BY n DESC, r.name
        SQL, $params);
        foreach ($rows as $r) {
            $memberRolesDistribution[$r['name']] = (int) $r['n'];
        }

        return [
            'totalCharacters' => $totalCharacters,
            'totalCharactersIncludingMules' => $totalCharacters + (int) $totals['mules'],
            'bootyCounts' => $bootyCounts,
            'classDistribution' => $classDistribution,
            'classCounts' => $classCounts,
            'recruiterPerformance' => $recruiterPerformance,
            'memberRolesDistribution' => $memberRolesDistribution,
            'medianSeniorityDays' => $totals['median_days'] === null ? null : (int) round((float) $totals['median_days']),
            'records' => $this->records($base, $params),
            'activeMembersTotal' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM characters WHERE NOT is_archived'),
        ];
    }

    /**
     * Les figures de la guilde, dans le périmètre filtré : le doyen, la dernière recrue et la plus
     * grande équipe (null s'il n'y a personne, ou si personne n'a de mule).
     */
    private function records(string $base, array $params): array
    {
        $elder = $this->connection->fetchAssociative($base . <<<'SQL'
            SELECT f.id, f.pseudo, f.class, f.sex, f.recruited_at::date AS recruited_on
            FROM f ORDER BY f.recruited_at, f.id LIMIT 1
        SQL, $params);

        $newest = $this->connection->fetchAssociative($base . <<<'SQL'
            SELECT f.id, f.pseudo, f.class, f.sex, f.recruited_at::date AS recruited_on, rec.pseudo AS recruiter
            FROM f LEFT JOIN characters rec ON rec.id = f.recruiter_id
            ORDER BY f.recruited_at DESC, f.id DESC LIMIT 1
        SQL, $params);

        $team = $this->connection->fetchAssociative($base . <<<'SQL'
            SELECT f.id, f.pseudo, f.class, f.sex, f.mules
            FROM f WHERE f.mules > 0
            ORDER BY f.mules DESC, f.recruited_at, f.id LIMIT 1
        SQL, $params);

        return [
            'elder' => $elder ? [
                'id' => (int) $elder['id'],
                'pseudo' => $elder['pseudo'],
                'class' => $elder['class'],
                'sex' => $elder['sex'],
                'recruitedAt' => $elder['recruited_on'],
            ] : null,
            'newest' => $newest ? [
                'id' => (int) $newest['id'],
                'pseudo' => $newest['pseudo'],
                'class' => $newest['class'],
                'sex' => $newest['sex'],
                'recruitedAt' => $newest['recruited_on'],
                'recruiter' => $newest['recruiter'],
            ] : null,
            'biggestTeam' => $team ? [
                'id' => (int) $team['id'],
                'pseudo' => $team['pseudo'],
                'class' => $team['class'],
                'sex' => $team['sex'],
                'mules' => (int) $team['mules'],
            ] : null,
        ];
    }

    /**
     * Arrivées et départs par mois calendaire, sur les 12 derniers mois (mois courant inclus).
     *
     * - Arrivées : personnages principaux selon recruited_at, archivés compris.
     * - Départs : événements « left » du journal, un personnage compté une fois par mois. Un mois
     *   qui se termine avant l'ouverture du journal vaut null (« pas encore suivi »).
     * - $recruiterId restreint les deux aux recrues de ce recruteur.
     *
     * @return array{months: list<array{month: string, arrivals: int, departures: ?int}>, departuresTrackedSince: ?string}
     */
    public function flows(\DateTimeImmutable $now, ?int $recruiterId): array
    {
        $trackedSince = $this->connection->fetchOne('SELECT MIN(occurred_at)::date FROM guild_event');

        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            WITH months AS (
              SELECT generate_series(
                date_trunc('month', CAST(:now AS timestamp)) - make_interval(months => CAST(:span AS int) - 1),
                date_trunc('month', CAST(:now AS timestamp)),
                INTERVAL '1 month'
              ) AS m
            ),
            arrivals AS (
              SELECT date_trunc('month', c.recruited_at) AS m, COUNT(*) AS n
              FROM characters c
              WHERE c.recruited_at <= CAST(:now AS timestamp)
                AND (CAST(:rid AS int) IS NULL OR c.recruiter_id = CAST(:rid AS int))
              GROUP BY 1
            ),
            departures AS (
              SELECT date_trunc('month', e.occurred_at) AS m,
                     COUNT(DISTINCT COALESCE(CAST(e.character_id AS text), 'event-' || e.id)) AS n
              FROM guild_event e
              LEFT JOIN characters c ON c.id = e.character_id
              WHERE e.type = 'left'
                AND e.occurred_at <= CAST(:now AS timestamp)
                AND (CAST(:rid AS int) IS NULL OR c.recruiter_id = CAST(:rid AS int))
              GROUP BY 1
            )
            SELECT to_char(months.m, 'YYYY-MM') AS month,
                   COALESCE(a.n, 0) AS arrivals,
                   COALESCE(d.n, 0) AS departures,
                   (CAST(:tracked AS date) IS NOT NULL
                    AND months.m + INTERVAL '1 month' > CAST(:tracked AS date)) AS tracked
            FROM months
            LEFT JOIN arrivals a ON a.m = months.m
            LEFT JOIN departures d ON d.m = months.m
            ORDER BY months.m
        SQL, [
            'now' => $now->format('Y-m-d H:i:s'),
            'span' => self::FLOW_MONTHS,
            'rid' => $recruiterId,
            'tracked' => $trackedSince ?: null,
        ]);

        return [
            'months' => array_map(fn (array $r) => [
                'month' => $r['month'],
                'arrivals' => (int) $r['arrivals'],
                'departures' => $r['tracked'] ? (int) $r['departures'] : null,
            ], $rows),
            'departuresTrackedSince' => $trackedSince ?: null,
        ];
    }

    /**
     * Fragment WHERE commun : personnages actifs, puis chaque filtre fourni.
     *
     * @param Filters $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function where(array $filters): array
    {
        $sql = ['NOT c.is_archived'];
        $params = [];
        if ($filters['roleId'] !== null) {
            $sql[] = 'c.rank_id = :roleId';
            $params['roleId'] = $filters['roleId'];
        }
        if ($filters['recruiterId'] !== null) {
            $sql[] = 'c.recruiter_id = :recruiterId';
            $params['recruiterId'] = $filters['recruiterId'];
        }
        if ($filters['start'] !== null) {
            $sql[] = 'c.recruited_at >= CAST(:start AS timestamp)';
            $params['start'] = $filters['start']->setTime(0, 0, 0)->format('Y-m-d H:i:s');
        }
        if ($filters['end'] !== null) {
            $sql[] = 'c.recruited_at <= CAST(:end AS timestamp)';
            $params['end'] = $filters['end']->setTime(23, 59, 59)->format('Y-m-d H:i:s');
        }

        return [implode(' AND ', $sql), $params];
    }
}
