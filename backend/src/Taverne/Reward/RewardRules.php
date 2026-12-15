<?php

namespace App\Taverne\Reward;

use App\Taverne\ParisDay;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Les règles des récompenses (spec 10, § 6) : ce que chaque membre a fait, lu en lot (une requête
 * par mesure, jamais une par membre), puis comparé aux conditions du catalogue.
 *
 * Les récompenses de saison (Gargandyas, Légende) sont données par SeasonService à la clôture du
 * mois ; « Eliocalypse » attend les duels (PR 10c) et les saisonniers leurs énigmes spéciales.
 */
final class RewardRules
{
    public function __construct(private readonly Connection $db, private readonly ClockInterface $clock)
    {
    }

    /**
     * Les mesures de chaque membre.
     *
     * @param int[] $userIds
     * @return array<int, array<string, int>> par compte
     */
    public function stats(array $userIds): array
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($userIds === []) {
            return [];
        }
        $p = ['ids' => $userIds];
        $t = ['ids' => ArrayParameterType::INTEGER];
        $stats = array_fill_keys($userIds, [
            'renownGames' => 0, 'daysPlayed' => 0, 'bestStreak' => 0, 'helpOutings' => 0, 'duelsPlayed' => 0,
            'eloPeak' => 0, 'sixDofus' => 0, 'draconiros' => 0, 'bestFreeRank' => 0, 'seniorityDays' => -1,
        ]);

        foreach ($this->db->fetchAllAssociative(<<<'SQL'
            SELECT user_id, sum(points) FILTER (WHERE ladder = 'JEUX') AS games,
                   count(*) FILTER (WHERE ladder = 'ENTRAIDE' AND source = 'SORTIE') AS outings
            FROM renown_entry WHERE user_id IN (:ids) GROUP BY user_id
            SQL, $p, $t) as $r) {
            $stats[(int) $r['user_id']]['renownGames'] = (int) $r['games'];
            $stats[(int) $r['user_id']]['helpOutings'] = (int) $r['outings'];
        }

        // Jours joués : au moins une partie du jour finie ce jour-là.
        $days = [];
        foreach ($this->db->fetchAllAssociative(<<<'SQL'
            SELECT DISTINCT p.user_id, z.day FROM taverne_play p JOIN taverne_puzzle z ON z.id = p.puzzle_id
            WHERE p.user_id IN (:ids) AND p.mode = 'DAILY' AND p.status <> 'EN_COURS'
            ORDER BY p.user_id, z.day
            SQL, $p, $t) as $r) {
            $days[(int) $r['user_id']][] = (string) $r['day'];
        }
        foreach ($days as $userId => $list) {
            $stats[$userId]['daysPlayed'] = count($list);
            $stats[$userId]['bestStreak'] = self::bestStreak($list);
        }

        foreach ($this->db->fetchAllAssociative(<<<'SQL'
            SELECT user_id, max(peak) AS peak, sum(wins + losses) AS played FROM duel_rating WHERE user_id IN (:ids) GROUP BY user_id
            SQL, $p, $t) as $r) {
            $stats[(int) $r['user_id']]['eloPeak'] = (int) $r['peak'];
            $stats[(int) $r['user_id']]['duelsPlayed'] = (int) $r['played'];
        }

        // Draconiros : Dofusdle Expert du jour trouvé au premier essai, sans indice.
        foreach ($this->db->fetchFirstColumn(<<<'SQL'
            SELECT DISTINCT p.user_id FROM taverne_play p JOIN taverne_puzzle z ON z.id = p.puzzle_id
            WHERE p.user_id IN (:ids) AND p.mode = 'DAILY' AND p.game = 'DOFUSDLE' AND z.level = 'EXPERT'
              AND p.status = 'GAGNEE' AND jsonb_array_length(p.guesses) = 1 AND p.hints_used = 0
            SQL, $p, $t) as $userId) {
            $stats[(int) $userId]['draconiros'] = 1;
        }

        // Six Dofus : un même jour, une énigme réussie dans chacun des 7 jeux du jour.
        foreach ($this->db->fetchFirstColumn(<<<'SQL'
            SELECT DISTINCT user_id FROM (
                SELECT p.user_id, z.day FROM taverne_play p JOIN taverne_puzzle z ON z.id = p.puzzle_id
                WHERE p.user_id IN (:ids) AND p.mode = 'DAILY' AND p.status = 'GAGNEE'
                GROUP BY p.user_id, z.day HAVING count(DISTINCT p.game) >= :games
            ) d
            SQL, $p + ['games' => count(V::DAILY_GAMES)], $t) as $userId) {
            $stats[(int) $userId]['sixDofus'] = 1;
        }

        // Le meilleur rang du membre dans un classement du mode libre (meilleur score de chacun
        // par jeu et difficulté ; à égalité, le moins d'essais, puis la partie la plus courte).
        // Seuls les classements où ces membres ont joué sont calculés (audit des lenteurs) : le
        // résultat est le même, sans parcourir les parties libres de tous les jeux.
        foreach ($this->db->fetchAllAssociative(<<<'SQL'
            SELECT user_id, min(rnk) AS best FROM (
                SELECT user_id, rank() OVER (PARTITION BY game, difficulty ORDER BY score DESC, tries ASC NULLS LAST, duration_ms ASC) AS rnk
                FROM (
                    SELECT DISTINCT ON (user_id, game, difficulty) user_id, game, difficulty, score, CAST(state->>'tries' AS int) AS tries, duration_ms
                    FROM taverne_play WHERE mode = 'FREE' AND status <> 'EN_COURS' AND score > 0
                      AND (game, difficulty) IN (
                          SELECT game, difficulty FROM taverne_play
                          WHERE user_id IN (:ids) AND mode = 'FREE' AND status <> 'EN_COURS' AND score > 0
                      )
                    ORDER BY user_id, game, difficulty, score DESC, CAST(state->>'tries' AS int) ASC NULLS LAST, duration_ms ASC
                ) best
            ) ranked WHERE user_id IN (:ids) GROUP BY user_id
            SQL, $p, $t) as $r) {
            $stats[(int) $r['user_id']]['bestFreeRank'] = (int) $r['best'];
        }

        // Ancienneté du principal (jours depuis son arrivée), pour les titres des rangs.
        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        foreach ($this->db->fetchAllAssociative(<<<'SQL'
            SELECT u.id, c.recruited_at FROM "user" u JOIN characters c ON c.id = u.character_id WHERE u.id IN (:ids)
            SQL, $p, $t) as $r) {
            $stats[(int) $r['id']]['seniorityDays'] = (int) (new \DateTimeImmutable((string) $r['recruited_at']))->diff($now)->format('%r%a');
        }

        return $stats;
    }

    /**
     * Les codes que ces mesures méritent (hors récompenses de saison, données par SeasonService).
     *
     * @param array<string, int>   $stats
     * @param array<string, int>   $rankDays  rang d'ancienneté => jours requis (table ranks)
     * @param string[]             $owned     les codes déjà obtenus (pour les Gardiens de la Source)
     * @return string[]
     */
    public static function earned(array $stats, array $rankDays, array $owned = []): array
    {
        $earned = [];
        $feats = [];
        foreach (RewardCatalog::all() as $code => $r) {
            $c = $r['condition'];
            $ok = match ($c['type']) {
                RewardCatalog::C_RENOWN_GAMES => $stats['renownGames'] >= $c['min'],
                RewardCatalog::C_DUELS_PLAYED => $stats['duelsPlayed'] >= $c['min'],
                RewardCatalog::C_ELO_PEAK => $stats['eloPeak'] >= $c['min'],
                RewardCatalog::C_DAYS_PLAYED => $stats['daysPlayed'] >= $c['min'],
                RewardCatalog::C_STREAK => $stats['bestStreak'] >= $c['min'],
                RewardCatalog::C_HELP_OUTINGS => $stats['helpOutings'] >= $c['min'],
                RewardCatalog::C_SIX_DOFUS => $stats['sixDofus'] > 0,
                RewardCatalog::C_DRACONIROS => $stats['draconiros'] > 0,
                RewardCatalog::C_FREE_RANK => $stats['bestFreeRank'] > 0 && $stats['bestFreeRank'] <= $c['top'],
                RewardCatalog::C_RANK => isset($rankDays[$c['rank']]) && $stats['seniorityDays'] >= $rankDays[$c['rank']],
                default => false,
            };
            if ($ok) {
                $earned[] = $code;
            }
            if ($r['series'] === RewardCatalog::HAUTS_FAITS && $c['type'] !== RewardCatalog::C_FEATS && ($ok || in_array($code, $owned, true))) {
                $feats[$code] = true;
            }
        }
        // Gardien de la Source #n : n + 1 autres hauts faits.
        foreach (RewardCatalog::all() as $code => $r) {
            if ($r['condition']['type'] === RewardCatalog::C_FEATS && count($feats) >= $r['condition']['min']) {
                $earned[] = $code;
            }
        }

        return $earned;
    }

    /**
     * La plus longue suite de jours consécutifs.
     *
     * @param string[] $days « Y-m-d », triés
     */
    public static function bestStreak(array $days): int
    {
        $best = 0;
        $run = 0;
        $previous = null;
        foreach ($days as $day) {
            $d = ParisDay::parse($day);
            $run = $previous !== null && $previous->modify('+1 day')->format('Y-m-d') === $d->format('Y-m-d') ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $d;
        }

        return $best;
    }

    /**
     * La série en cours : les jours joués d'affilée jusqu'à aujourd'hui, ou jusqu'à hier si le
     * membre n'a pas encore joué aujourd'hui (la série tient jusqu'à minuit).
     *
     * @param string[] $days jours joués (AAAA-MM-JJ), dans l'ordre
     */
    public static function currentStreak(array $days, \DateTimeImmutable $today): int
    {
        $set = array_flip($days);
        $d = $today;
        if (!isset($set[$d->format('Y-m-d')])) {
            $d = $d->modify('-1 day');
        }
        $run = 0;
        while (isset($set[$d->format('Y-m-d')])) {
            $run++;
            $d = $d->modify('-1 day');
        }

        return $run;
    }
}
