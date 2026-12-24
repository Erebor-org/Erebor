<?php

namespace App\Ghost;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Lectures du vote fantômes en requêtes groupées (une requête par type de donnée, quel que
 * soit le nombre de membres signalés ou de votants).
 *
 * Signalements retenus d'un membre sur une manche = votes − « vu actif » (jamais négatif).
 * Il est retenu comme fantôme si ce nombre atteint le seuil de la manche.
 */
class GhostBoard
{
    /** Signalements par (manche, membre), « vu actif » déduits. */
    private const TALLY = <<<'SQL'
        tally AS (
          SELECT v.round_id, v.character_id,
                 COUNT(*) AS votes,
                 COALESCE(MAX(s.seen), 0) AS seen,
                 GREATEST(COUNT(*) - COALESCE(MAX(s.seen), 0), 0) AS retained,
                 r.threshold, r.closed_at,
                 GREATEST(COUNT(*) - COALESCE(MAX(s.seen), 0), 0) >= r.threshold AS reached
          FROM ghost_vote v
          JOIN ghost_round r ON r.id = v.round_id
          LEFT JOIN (
            SELECT round_id, character_id, COUNT(DISTINCT author_id) AS seen
            FROM ghost_comment WHERE kind = 'seen_active'
            GROUP BY round_id, character_id
          ) s ON s.round_id = v.round_id AND s.character_id = v.character_id
          GROUP BY v.round_id, v.character_id, r.threshold, r.closed_at
        )
    SQL;

    /** Identifiants des RECENT_ROUNDS dernières manches closes, en sous-requête. */
    private const RECENT_CLOSED_ROUNDS = '(SELECT id FROM ghost_round WHERE closed_at IS NOT NULL'
        . ' ORDER BY closed_at DESC, id DESC LIMIT ' . GhostRules::RECENT_ROUNDS . ')';

    /** Colonnes de bilan d'un membre sur ses lignes de tally (voir flagsFromRow()). */
    private const FLAG_COLUMNS = <<<'SQL'
        COUNT(*) FILTER (WHERE t.closed_at IS NOT NULL AND t.reached)                AS flags_total,
        COUNT(*) FILTER (WHERE t.closed_at IS NOT NULL AND t.reached
                           AND t.round_id IN %s)                                     AS flags_recent,
        MAX(t.closed_at) FILTER (WHERE t.closed_at IS NOT NULL AND t.reached)        AS last_flagged
    SQL;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Membres signalés dans la manche (hors archivés), avec le fil complet (motifs des votes,
     * réponses, « vu actif ») et leur bilan sur les dernières manches closes.
     */
    public function nominees(int $roundId, int $userId): array
    {
        $votes = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT v.id, v.character_id, v.voter_id, v.reason, v.created_at,
                   COALESCE(vc.pseudo, u.username) AS author, vc.id AS author_character_id, vc.class AS author_class, COALESCE(vc.sex, CASE WHEN vc.id % 2 = 1 THEN 0 ELSE 1 END) AS author_sex
            FROM ghost_vote v
            JOIN characters c ON c.id = v.character_id AND NOT c.is_archived
            JOIN "user" u ON u.id = v.voter_id
            LEFT JOIN characters vc ON vc.id = u.character_id
            WHERE v.round_id = :round
            ORDER BY v.created_at, v.id
        SQL, ['round' => $roundId]);

        if ($votes === []) {
            return [];
        }
        $characterIds = array_values(array_unique(array_map(fn ($v) => (int) $v['character_id'], $votes)));

        $comments = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT m.id, m.character_id, m.author_id, m.kind, m.body, m.created_at,
                   COALESCE(ac.pseudo, u.username) AS author, ac.id AS author_character_id, ac.class AS author_class, COALESCE(ac.sex, CASE WHEN ac.id % 2 = 1 THEN 0 ELSE 1 END) AS author_sex
            FROM ghost_comment m
            JOIN "user" u ON u.id = m.author_id
            LEFT JOIN characters ac ON ac.id = u.character_id
            WHERE m.round_id = :round AND m.character_id IN (:ids)
            ORDER BY m.created_at, m.id
        SQL, ['round' => $roundId, 'ids' => $characterIds], ['ids' => ArrayParameterType::INTEGER]);

        $characters = $this->connection->fetchAllAssociativeIndexed(<<<'SQL'
            SELECT c.id, c.pseudo, c.ankama_pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END) AS sex, c.recruited_at::date AS recruited_on,
                   r.id AS rank_id, r.name AS rank_name,
                   rec.id AS recruiter_id, rec.pseudo AS recruiter_pseudo,
                   (SELECT COUNT(*) FROM mules m WHERE m.main_character_id = c.id AND NOT m.is_archived) AS mules
            FROM characters c
            JOIN ranks r ON r.id = c.rank_id
            LEFT JOIN characters rec ON rec.id = c.recruiter_id
            WHERE c.id IN (:ids)
        SQL, ['ids' => $characterIds], ['ids' => ArrayParameterType::INTEGER]);

        $flags = $this->flagsByCharacter($characterIds);

        $result = [];
        foreach ($characterIds as $id) {
            $c = $characters[$id];
            $thread = [];
            $voters = [];
            $hasVoted = false;
            $mySeenActive = false;
            $seen = 0;
            foreach ($votes as $v) {
                if ((int) $v['character_id'] !== $id) {
                    continue;
                }
                $voters[] = ['id' => (int) $v['voter_id'], 'pseudo' => $v['author'], 'class' => $v['author_class'], 'sex' => $v['author_sex']];
                $hasVoted = $hasVoted || (int) $v['voter_id'] === $userId;
                $thread[] = $this->entry('vote', $v, (int) $v['voter_id'], $v['reason'], $userId);
            }
            foreach ($comments as $m) {
                if ((int) $m['character_id'] !== $id) {
                    continue;
                }
                if ($m['kind'] === 'seen_active') {
                    $seen++;
                    $mySeenActive = $mySeenActive || (int) $m['author_id'] === $userId;
                }
                $thread[] = $this->entry($m['kind'], $m, (int) $m['author_id'], $m['body'], $userId);
            }
            // Dates à la seconde : à égalité, le signalement précède les réponses qu'il suscite.
            usort($thread, fn ($a, $b) => strcmp($a['createdAt'], $b['createdAt'])
                ?: ($a['kind'] === 'vote' ? 0 : 1) <=> ($b['kind'] === 'vote' ? 0 : 1)
                ?: $a['id'] <=> $b['id']);

            $result[] = [
                'id' => $id,
                'pseudo' => $c['pseudo'],
                'ankamaPseudo' => $c['ankama_pseudo'],
                'class' => $c['class'],
                'sex' => $c['sex'],
                'recruitedAt' => $c['recruited_on'],
                'rank' => ['id' => (int) $c['rank_id'], 'name' => $c['rank_name']],
                'recruiter' => $c['recruiter_id'] ? ['id' => (int) $c['recruiter_id'], 'pseudo' => $c['recruiter_pseudo']] : null,
                'mulesCount' => (int) $c['mules'],
                'voteCount' => count($voters),
                'seenActiveCount' => $seen,
                'retained' => max(0, count($voters) - $seen),
                'voters' => $voters,
                'hasVoted' => $hasVoted,
                'hasSeenActive' => $mySeenActive,
                'thread' => $thread,
            ] + ($flags[$id] ?? $this->noFlags());
        }

        // Les plus proches du seuil d'abord.
        usort($result, fn ($a, $b) => $b['retained'] <=> $a['retained'] ?: strcmp($a['pseudo'], $b['pseudo']));

        return $result;
    }

    /**
     * Résumé de la manche pour l'accueil : qui est signalé (avec le dernier message de son
     * fil), qui attend encore mon avis, combien de leads ont participé, qui est à exclure.
     */
    public function homeSummary(int $roundId, int $threshold, int $userId): array
    {
        $nominees = array_map(function (array $n) use ($threshold) {
            $last = $n['thread'] === [] ? null : $n['thread'][count($n['thread']) - 1];
            $participated = $n['hasVoted'] || $n['hasSeenActive']
                || array_filter($n['thread'], fn ($e) => $e['mine']) !== [];

            return [
                'id' => $n['id'],
                'pseudo' => $n['pseudo'],
                'class' => $n['class'],
                'sex' => $n['sex'],
                'voteCount' => $n['voteCount'],
                'seenActiveCount' => $n['seenActiveCount'],
                'retained' => $n['retained'],
                'reached' => $n['retained'] >= $threshold,
                'messages' => count($n['thread']),
                'iVoted' => $n['hasVoted'],
                'iParticipated' => $participated,
                'eligibleExclusion' => $n['eligibleExclusion'],
                'lastEntry' => $last ? [
                    'kind' => $last['kind'],
                    'author' => $last['author']['pseudo'],
                    'text' => $last['text'],
                    'createdAt' => $last['createdAt'],
                ] : null,
            ];
        }, $this->nominees($roundId, $userId));

        $participants = (int) $this->connection->fetchOne(<<<'SQL'
            SELECT COUNT(DISTINCT u) FROM (
              SELECT voter_id AS u FROM ghost_vote WHERE round_id = :round
              UNION
              SELECT author_id FROM ghost_comment WHERE round_id = :round
            ) x
        SQL, ['round' => $roundId]);

        $toExclude = $this->toExclude($roundId);

        return [
            'nominees' => $nominees,
            'participants' => $participants,
            'myVotes' => count(array_filter($nominees, fn ($n) => $n['iVoted'])),
            'awaitingMyOpinion' => count(array_filter($nominees, fn ($n) => !$n['iParticipated'])),
            'retainedCount' => count(array_filter($nominees, fn ($n) => $n['reached'])),
            'toExclude' => $toExclude,
        ];
    }

    /** Membres encore dans la guilde et « à exclure » (retenus assez souvent ces derniers mois). */
    public function toExclude(int $currentRoundId): array
    {
        return array_values(array_map(
            fn ($e) => ['id' => $e['id'], 'pseudo' => $e['pseudo'], 'class' => $e['class'], 'sex' => $e['sex'], 'flagsRecent' => $e['flagsRecent']],
            array_filter($this->registry($currentRoundId), fn ($e) => $e['eligibleExclusion'] && !$e['isArchived'])
        ));
    }

    /** Bilan d'un seul membre (après un vote ou un message), même format que nominees(). */
    public function nominee(int $roundId, int $characterId, int $userId): ?array
    {
        foreach ($this->nominees($roundId, $userId) as $n) {
            if ($n['id'] === $characterId) {
                return $n;
            }
        }

        return null;
    }

    /**
     * Pour chaque membre : manches closes où il a été retenu (au total et parmi les dernières),
     * date de la dernière, et s'il est « à exclure ».
     *
     * @param list<int>|null $characterIds null = tous les membres déjà signalés
     */
    public function flagsByCharacter(?array $characterIds = null): array
    {
        $sql = 'WITH ' . self::TALLY . ' SELECT t.character_id, ' . $this->flagColumns() . ' FROM tally t'
            . ($characterIds !== null ? ' WHERE t.character_id IN (:ids)' : '') . ' GROUP BY t.character_id';

        $rows = $this->connection->fetchAllAssociative(
            $sql,
            ['ids' => $characterIds ?? []],
            ['ids' => ArrayParameterType::INTEGER]
        );

        $result = [];
        foreach ($rows as $r) {
            $result[(int) $r['character_id']] = $this->flagsFromRow($r);
        }

        return $result;
    }

    private function flagColumns(): string
    {
        return sprintf(self::FLAG_COLUMNS, self::RECENT_CLOSED_ROUNDS);
    }

    /** @param array{flags_total: mixed, flags_recent: mixed, last_flagged: ?string} $r */
    private function flagsFromRow(array $r): array
    {
        $recentFlags = (int) $r['flags_recent'];

        return [
            'flagsTotal' => (int) $r['flags_total'],
            'flagsRecent' => $recentFlags,
            'lastFlaggedAt' => $r['last_flagged'] ? substr($r['last_flagged'], 0, 10) : null,
            'eligibleExclusion' => $recentFlags >= GhostRules::EXCLUSION_FLAGS,
        ];
    }

    /** Registre : tous les membres déjà signalés, du plus préoccupant au moins préoccupant. */
    public function registry(int $currentRoundId): array
    {
        // Bilan (flags) calculé dans la même requête : mêmes lignes de tally, même regroupement.
        $rows = $this->connection->fetchAllAssociative('WITH ' . self::TALLY . <<<'SQL'
            SELECT c.id, c.pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END) AS sex, c.is_archived, r.id AS rank_id, r.name AS rank_name,
                   SUM(t.votes) AS total_votes,
                   COALESCE(MAX(t.retained) FILTER (WHERE t.round_id = :current), 0) AS current_retained,
        SQL . $this->flagColumns() . <<<'SQL'
            FROM tally t
            JOIN characters c ON c.id = t.character_id
            JOIN ranks r ON r.id = c.rank_id
            GROUP BY c.id, c.pseudo, c.class, c.sex, c.is_archived, r.id
        SQL, ['current' => $currentRoundId]);

        $result = array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'pseudo' => $r['pseudo'],
            'class' => $r['class'],
            'sex' => $r['sex'],
            'rank' => ['id' => (int) $r['rank_id'], 'name' => $r['rank_name']],
            'isArchived' => (bool) $r['is_archived'],
            'totalVotes' => (int) $r['total_votes'],
            'currentRoundRetained' => (int) $r['current_retained'],
        ] + $this->flagsFromRow($r), $rows);

        usort($result, fn ($a, $b) => $b['flagsRecent'] <=> $a['flagsRecent']
            ?: $b['flagsTotal'] <=> $a['flagsTotal']
            ?: $b['currentRoundRetained'] <=> $a['currentRoundRetained']
            ?: strcmp($a['pseudo'], $b['pseudo']));

        return $result;
    }

    /** Historique d'un membre : manches closes où il a été signalé, avec motifs et « vu actif ». */
    public function history(int $characterId): array
    {
        $rows = $this->connection->fetchAllAssociative('WITH ' . self::TALLY . <<<'SQL'
            SELECT t.round_id, t.votes, t.seen, t.retained, t.threshold, t.reached,
                   r.opened_at::date AS opened_on, r.closed_at::date AS closed_on
            FROM tally t
            JOIN ghost_round r ON r.id = t.round_id
            WHERE t.character_id = :id AND t.closed_at IS NOT NULL
            ORDER BY r.closed_at DESC
        SQL, ['id' => $characterId]);

        $reasons = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT v.round_id, COALESCE(vc.pseudo, u.username) AS author, v.reason
            FROM ghost_vote v
            JOIN ghost_round r ON r.id = v.round_id AND r.closed_at IS NOT NULL
            JOIN "user" u ON u.id = v.voter_id
            LEFT JOIN characters vc ON vc.id = u.character_id
            WHERE v.character_id = :id
            ORDER BY v.created_at
        SQL, ['id' => $characterId]);

        $flags = $this->flagsByCharacter([$characterId])[$characterId] ?? $this->noFlags();

        return [
            'characterId' => $characterId,
            'rounds' => array_map(fn (array $r) => [
                'roundId' => (int) $r['round_id'],
                'openedAt' => $r['opened_on'],
                'closedAt' => $r['closed_on'],
                'threshold' => (int) $r['threshold'],
                'voteCount' => (int) $r['votes'],
                'seenActiveCount' => (int) $r['seen'],
                'retained' => (int) $r['retained'],
                'thresholdReached' => (bool) $r['reached'],
                'votes' => array_values(array_map(
                    fn ($v) => ['author' => $v['author'], 'reason' => $v['reason']],
                    array_filter($reasons, fn ($v) => (int) $v['round_id'] === (int) $r['round_id'])
                )),
            ], $rows),
        ] + $flags;
    }

    /** Manches closes avec leurs membres retenus. */
    public function closedRounds(): array
    {
        $rounds = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT r.id, r.opened_at::date AS opened_on, r.closed_at::date AS closed_on, r.threshold,
                   (r.closed_by_id IS NULL) AS auto_closed,
                   (SELECT COUNT(DISTINCT v.character_id) FROM ghost_vote v WHERE v.round_id = r.id) AS nominees
            FROM ghost_round r
            WHERE r.closed_at IS NOT NULL
            ORDER BY r.closed_at DESC
        SQL);

        $reached = $this->connection->fetchAllAssociative('WITH ' . self::TALLY . <<<'SQL'
            SELECT t.round_id, t.character_id, c.pseudo, t.retained
            FROM tally t JOIN characters c ON c.id = t.character_id
            WHERE t.closed_at IS NOT NULL AND t.reached
            ORDER BY t.retained DESC, c.pseudo
        SQL);

        return array_map(function (array $r) use ($reached) {
            $list = array_values(array_map(
                fn ($x) => ['characterId' => (int) $x['character_id'], 'pseudo' => $x['pseudo'], 'retained' => (int) $x['retained']],
                array_filter($reached, fn ($x) => (int) $x['round_id'] === (int) $r['id'])
            ));

            return [
                'id' => (int) $r['id'],
                'openedAt' => $r['opened_on'],
                'closedAt' => $r['closed_on'],
                'threshold' => (int) $r['threshold'],
                'autoClosed' => (bool) $r['auto_closed'],
                'nomineeCount' => (int) $r['nominees'],
                'reachedThresholdCount' => count($list),
                'reachedThreshold' => $list,
            ];
        }, $rounds);
    }

    /**
     * Page Membres : signalements récents par membre (manche en cours + dernières manches
     * closes), pour la pastille 👻 et le tri.
     */
    public function recentSignals(int $currentRoundId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT character_id, COUNT(*) AS total FROM ghost_vote'
            . ' WHERE round_id = :current OR round_id IN ' . self::RECENT_CLOSED_ROUNDS
            . ' GROUP BY character_id',
            ['current' => $currentRoundId]
        );

        $result = [];
        foreach ($rows as $r) {
            $result[(int) $r['character_id']] = (int) $r['total'];
        }

        return $result;
    }

    private function entry(string $kind, array $row, int $authorId, string $text, int $userId): array
    {
        return [
            'id' => (int) $row['id'],
            'kind' => $kind, // vote | comment | seen_active
            // characterId : le principal de l'auteur, pour ouvrir sa fiche (spec 10.1, § 10).
            'author' => ['id' => $authorId, 'characterId' => $row['author_character_id'] !== null ? (int) $row['author_character_id'] : null, 'pseudo' => $row['author'], 'class' => $row['author_class'], 'sex' => $row['author_sex']],
            'text' => $text,
            'createdAt' => $row['created_at'],
            'mine' => $authorId === $userId,
        ];
    }

    private function noFlags(): array
    {
        return ['flagsTotal' => 0, 'flagsRecent' => 0, 'lastFlaggedAt' => null, 'eligibleExclusion' => false];
    }
}
