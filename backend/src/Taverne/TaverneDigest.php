<?php

namespace App\Taverne;

use App\Taverne\Appearance\AppearanceService;
use App\Taverne\Play\PlayService;
use App\Taverne\Renown\LadderQueries;
use App\Taverne\Reward\RewardCatalog;
use App\Taverne\Reward\RewardRules;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Les données des messages #taverne (spec 10, § 9), sans mise en forme : l'ouverture du jour, le
 * récap d'une journée close, le podium d'une saison. Les pseudos masqués des classements restent
 * « Un membre d'Erebor ». Aucune réponse du jour en cours : le récap ne parle que d'une journée
 * close (ses réponses sont déjà sur la page de la Taverne).
 */
final class TaverneDigest
{
    public function __construct(
        private readonly Connection $db,
        private readonly PlayService $plays,
        private readonly LadderQueries $ladders,
    ) {
    }

    /**
     * Les énigmes ouvertes ce jour.
     *
     * @return array{day: string, games: list<array{game: string, label: string, levels: string[], x2: bool}>}
     */
    public function opening(\DateTimeInterface $day): array
    {
        $games = [];
        foreach (V::AVAILABLE_GAMES as $game) {
            $levels = [];
            $x2 = false;
            foreach (V::DAILY_LEVELS[$game] ?? [V::LEVEL_NORMAL] as $level) {
                $puzzle = $this->plays->puzzleOf($game, $level, $day);
                if ($puzzle !== null) {
                    $levels[] = $level;
                    $x2 = $x2 || (bool) $puzzle['x2'];
                }
            }
            if ($levels !== []) {
                $games[] = ['game' => $game, 'label' => V::GAME_LABELS[$game], 'levels' => $levels, 'x2' => $x2];
            }
        }

        return ['day' => ParisDay::format($day), 'games' => $games];
    }

    /**
     * Le récap d'une journée close : joueurs, trouvés, le meilleur de chaque énigme (le moins
     * d'essais, puis le plus rapide), la réponse ;
     * et les jalons de série (Songeur) atteints ce jour-là.
     *
     * @return array{day: string, players: int, puzzles: list<array<string, mixed>>, streaks: list<array{name: string, days: int}>}
     */
    public function recap(\DateTimeInterface $day): array
    {
        $puzzles = [];
        $everyone = [];
        foreach (V::AVAILABLE_GAMES as $game) {
            foreach (V::DAILY_LEVELS[$game] ?? [V::LEVEL_NORMAL] as $level) {
                $puzzle = $this->plays->puzzleOf($game, $level, $day);
                if ($puzzle === null) {
                    continue;
                }
                $rows = $this->db->fetchAllAssociative(<<<'SQL'
                    SELECT p.user_id, p.status, p.duration_ms, jsonb_array_length(p.guesses) AS guesses
                    FROM taverne_play p
                    JOIN "user" u ON u.id = p.user_id JOIN characters c ON c.id = u.character_id AND c.is_archived = false
                    WHERE p.puzzle_id = ? AND p.mode = 'DAILY' AND p.status <> 'EN_COURS'
                    SQL, [$puzzle['id']]);
                $won = array_values(array_filter($rows, fn (array $r) => $r['status'] === V::STATUS_WON && $r['duration_ms'] !== null));
                usort($won, fn (array $a, array $b) => [(int) $a['guesses'], (int) $a['duration_ms'], (int) $a['user_id']] <=> [(int) $b['guesses'], (int) $b['duration_ms'], (int) $b['user_id']]);
                foreach ($rows as $r) {
                    $everyone[(int) $r['user_id']] = true;
                }
                $puzzles[] = [
                    'game' => $game,
                    'level' => $level,
                    'label' => V::GAME_LABELS[$game] . (count(V::DAILY_LEVELS[$game] ?? []) > 1 ? ' ' . ($level === V::LEVEL_EXPERT ? 'Expert' : 'Normal') : ''),
                    'players' => count($rows),
                    'found' => count($won),
                    'best' => $won !== [] ? ['userId' => (int) $won[0]['user_id'], 'durationMs' => (int) $won[0]['duration_ms'], 'guesses' => (int) $won[0]['guesses']] : null,
                    'answer' => $this->plays->rulesOf($game)->answer($puzzle)['name'] ?? null,
                ];
            }
        }

        $streaks = $this->streakMilestones(array_keys($everyone), $day);
        $names = $this->names(array_merge(
            array_filter(array_map(fn (array $p) => $p['best']['userId'] ?? null, $puzzles)),
            array_column($streaks, 'userId'),
        ));
        foreach ($puzzles as $i => $p) {
            if ($p['best'] !== null) {
                $puzzles[$i]['best']['name'] = $names[$p['best']['userId']] ?? AppearanceService::HIDDEN_NAME;
            }
        }

        return [
            'day' => ParisDay::format($day),
            'players' => count($everyone),
            'puzzles' => $puzzles,
            'streaks' => array_map(fn (array $s) => ['name' => $names[$s['userId']] ?? AppearanceService::HIDDEN_NAME, 'days' => $s['days']], $streaks),
        ];
    }

    /**
     * Le podium d'une saison close : les jeux et l'entraide (les duels arrivent en 10c).
     *
     * @return array{season: string, games: list<array{rank: int, name: string, points: int}>, help: list<array{rank: int, name: string, points: int}>}
     */
    public function podium(string $season): array
    {
        $out = ['season' => $season];
        foreach (['games' => V::LADDER_GAMES, 'help' => V::LADDER_HELP] as $key => $ladder) {
            $top = array_values(array_filter($this->ladders->top($ladder, $season, 3), fn (array $r) => $r['points'] > 0));
            $names = $this->names(array_column($top, 'userId'));
            $out[$key] = array_map(fn (array $r) => ['rank' => $r['rank'], 'name' => $names[$r['userId']] ?? AppearanceService::HIDDEN_NAME, 'points' => $r['points']], $top);
        }

        return $out;
    }

    /**
     * Les noms à afficher sur Discord : le pseudo du principal, ou « Un membre d'Erebor » pour
     * qui a masqué son pseudo dans les classements.
     *
     * @param int[] $userIds
     * @return array<int, string>
     */
    public function names(array $userIds): array
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($userIds === []) {
            return [];
        }
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT u.id, c.pseudo, COALESCE(a.ladder_hidden, false) AS hidden
            FROM "user" u JOIN characters c ON c.id = u.character_id
            LEFT JOIN member_appearance a ON a.user_id = u.id
            WHERE u.id IN (:ids)
            SQL, ['ids' => $userIds], ['ids' => ArrayParameterType::INTEGER]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['id']] = $r['hidden'] ? AppearanceService::HIDDEN_NAME : (string) $r['pseudo'];
        }

        return $out;
    }

    /**
     * Les membres dont la série, ce jour-là, tombe pile sur un palier de Songeur.
     *
     * @param int[] $userIds
     * @return list<array{userId: int, days: int}>
     */
    private function streakMilestones(array $userIds, \DateTimeInterface $day): array
    {
        if ($userIds === []) {
            return [];
        }
        $thresholds = [];
        foreach (RewardCatalog::all() as $r) {
            if ($r['condition']['type'] === RewardCatalog::C_STREAK) {
                $thresholds[] = (int) $r['condition']['min'];
            }
        }
        $days = [];
        foreach ($this->db->fetchAllAssociative(<<<'SQL'
            SELECT DISTINCT p.user_id, z.day FROM taverne_play p JOIN taverne_puzzle z ON z.id = p.puzzle_id
            WHERE p.user_id IN (:ids) AND p.mode = 'DAILY' AND p.status <> 'EN_COURS' AND z.day <= :day
            SQL, ['ids' => $userIds, 'day' => ParisDay::format($day)], ['ids' => ArrayParameterType::INTEGER]) as $r) {
            $days[(int) $r['user_id']][] = (string) $r['day'];
        }
        $out = [];
        foreach ($days as $userId => $list) {
            $streak = RewardRules::currentStreak($list, \DateTimeImmutable::createFromInterface($day));
            if (in_array($streak, $thresholds, true)) {
                $out[] = ['userId' => $userId, 'days' => $streak];
            }
        }
        usort($out, fn (array $a, array $b) => [$b['days'], $a['userId']] <=> [$a['days'], $b['userId']]);

        return $out;
    }
}
