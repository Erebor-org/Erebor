<?php

namespace App\Taverne;

use App\Taverne\Play\PlayService;
use App\Taverne\Renown\LadderView;
use App\Taverne\Reward\RewardView;
use App\Taverne\Seal\SealGuard;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\Connection;

/**
 * GET /taverne/today (spec 10, § 8 ; écran N1) : les 7 jeux du jour (les deux énigmes de
 * Dofusdle ; les jeux de la 10b marqués « bientôt »), mon statut et mon score, le nombre de
 * joueurs, ma Renommée du jour, le classement du jour (top 5 et ma ligne), les réponses d'hier,
 * la prochaine récompense de la série Score, et l'état du verrou d'Erebordle. Chaque énigme dit
 * aussi la Renommée gagnée (partie finie) et la Renommée maximale, ×2 du jour compris (récap
 * « Ma journée » et colonne des jeux, 14 déc. 2026) : des chiffres seulement, jamais la réponse.
 */
final class TodayView
{
    public function __construct(
        private readonly Connection $db,
        private readonly ParisDay $paris,
        private readonly PlayService $plays,
        private readonly LadderView $ladders,
        private readonly RewardView $rewards,
        private readonly SealGuard $seal,
        private readonly Scoring $scoring,
    ) {
    }

    public function show(int $userId): array
    {
        $today = $this->paris->today();
        $games = [];
        foreach (V::DAILY_GAMES as $game) {
            if (!$this->plays->hasRules($game)) {
                $games[] = ['game' => $game, 'slug' => strtolower($game), 'label' => V::GAME_LABELS[$game], 'available' => false, 'puzzles' => []];
                continue;
            }
            $puzzles = [];
            $x2 = false;
            foreach (V::DAILY_LEVELS[$game] ?? [V::LEVEL_NORMAL] as $level) {
                try {
                    $puzzle = $this->plays->todayPuzzle($game, $level);
                } catch (TaverneError) {
                    // Vivier vide (référentiel pas encore synchronisé) : ce jeu attend, les autres jouent.
                    $puzzles[] = ['level' => $level, 'ready' => false, 'status' => null, 'score' => null, 'players' => 0, 'x2' => false, 'renown' => null, 'maxRenown' => 0];
                    continue;
                }
                $x2 = $x2 || $puzzle['x2'];
                $play = $this->plays->playOf($userId, $puzzle['id']);
                $finished = $play !== null && $play['status'] !== V::STATUS_PLAYING;
                $factor = $puzzle['x2'] ? 2 : 1;
                $puzzles[] = [
                    'level' => $level,
                    'ready' => true,
                    'status' => $play['status'] ?? null,
                    'score' => $finished ? $play['score'] : null,
                    'x2' => (bool) $puzzle['x2'],
                    'renown' => $finished ? (int) $play['score'] * $factor : null,
                    'maxRenown' => $this->scoring->max($game, $level) * $factor,
                    'players' => (int) $this->db->fetchOne('SELECT count(*) FROM taverne_play WHERE puzzle_id = ?', [$puzzle['id']]),
                ];
            }
            $games[] = ['game' => $game, 'slug' => strtolower($game), 'label' => V::GAME_LABELS[$game], 'available' => true, 'x2' => $x2, 'puzzles' => $puzzles];
        }

        $progress = $this->rewards->progressOf($userId);
        $score = array_values(array_filter($progress['series'], fn ($s) => $s['series'] === Reward\RewardCatalog::SCORE))[0] ?? null;

        return [
            'day' => ParisDay::format($today),
            'season' => ParisDay::season($today),
            'games' => $games,
            'renownToday' => $progress['renown']['gamesToday'],
            'renownSeason' => $progress['renown']['gamesSeason'],
            'streak' => $progress['streak'],
            'bestStreak' => $progress['bestStreak'],
            'dayLadder' => $this->ladders->show($userId, V::LADDER_GAMES, ['period' => V::PERIOD_DAY], 5),
            'yesterday' => $this->yesterday($today),
            'nextReward' => $score['next'] ?? null,
            'sealed' => $this->seal->isSealed($userId),
        ];
    }

    /** Les réponses d'hier (toutes les parties d'hier sont closes à minuit). */
    private function yesterday(\DateTimeImmutable $today): array
    {
        $day = $today->modify('-1 day');
        $out = [];
        foreach (V::DAILY_GAMES as $game) {
            if (!$this->plays->hasRules($game)) {
                continue;
            }
            foreach (V::DAILY_LEVELS[$game] ?? [V::LEVEL_NORMAL] as $level) {
                $puzzle = $this->plays->puzzleOf($game, $level, $day);
                if ($puzzle !== null) {
                    $out[] = ['game' => $game, 'level' => $level, 'label' => V::GAME_LABELS[$game], 'answer' => $this->plays->rulesOf($game)->answer($puzzle)];
                }
            }
        }

        return $out;
    }
}
