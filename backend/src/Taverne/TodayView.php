<?php

namespace App\Taverne;

use App\Taverne\Play\PlayService;
use App\Taverne\Renown\LadderView;
use App\Taverne\Reward\RewardView;
use App\Taverne\Seal\SealGuard;
use App\Taverne\TaverneVocabulary as V;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * GET /taverne/today (spec 10, § 8 ; écran N1) : les 7 jeux du jour (les deux énigmes de
 * Dofusdle ; les jeux de la 10b marqués « bientôt »), mon statut et mon score, le nombre de
 * joueurs, ma Renommée du jour, le classement du jour (top 5 et ma ligne), les réponses d'hier,
 * la prochaine récompense de la série Score, et l'état du verrou d'Erebordle. Chaque énigme dit
 * aussi la Renommée gagnée (partie finie) et la Renommée maximale, ×2 du jour compris (récap
 * « Ma journée » et colonne des jeux, 14 déc. 2026) : des chiffres seulement, jamais la réponse.
 *
 * Appelé à chaque visite de la Taverne et de l'accueil : les énigmes, les parties du membre et les
 * nombres de joueurs se lisent en une requête chacun, et les réponses d'hier (une vingtaine de
 * requêtes, recettes de l'Artisan comprises) sont gardées en cache jusqu'au lendemain (audit des
 * lenteurs, docs/audits/performance-etape0.md).
 */
final class TodayView
{
    public function __construct(
        private readonly ParisDay $paris,
        private readonly PlayService $plays,
        private readonly LadderView $ladders,
        private readonly RewardView $rewards,
        private readonly SealGuard $seal,
        private readonly Scoring $scoring,
        #[Autowire(service: 'taverne.cache')] private readonly CacheInterface $cache,
    ) {
    }

    public function show(int $userId): array
    {
        $today = $this->paris->today();
        $todays = $this->plays->todayPuzzles();
        $ids = array_column($todays, 'id');
        $plays = $this->plays->playsOf($userId, $ids);
        $players = $this->plays->playerCounts($ids);
        $games = [];
        foreach (V::DAILY_GAMES as $game) {
            if (!$this->plays->hasRules($game)) {
                $games[] = ['game' => $game, 'slug' => strtolower($game), 'label' => V::GAME_LABELS[$game], 'available' => false, 'puzzles' => []];
                continue;
            }
            $puzzles = [];
            $x2 = false;
            foreach (V::DAILY_LEVELS[$game] ?? [V::LEVEL_NORMAL] as $level) {
                $puzzle = $todays[$game . '/' . $level] ?? null;
                if ($puzzle === null) {
                    // Vivier vide (référentiel pas encore synchronisé) : ce jeu attend, les autres jouent.
                    $puzzles[] = ['level' => $level, 'ready' => false, 'status' => null, 'score' => null, 'players' => 0, 'x2' => false, 'renown' => null, 'maxRenown' => 0];
                    continue;
                }
                $x2 = $x2 || $puzzle['x2'];
                $play = $plays[$puzzle['id']] ?? null;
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
                    'players' => $players[$puzzle['id']] ?? 0,
                ];
            }
            $games[] = ['game' => $game, 'slug' => strtolower($game), 'label' => V::GAME_LABELS[$game], 'available' => true, 'x2' => $x2, 'puzzles' => $puzzles];
        }

        $progress = $this->rewards->progressOf($userId, brief: true);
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

    /**
     * Les réponses d'hier (toutes les parties d'hier sont closes à minuit) : elles ne changent plus
     * de la journée, d'où le cache jusqu'au lendemain. Une liste vide (minuit pas encore passé
     * hier) n'est gardée que 5 minutes.
     */
    private function yesterday(\DateTimeImmutable $today): array
    {
        $day = $today->modify('-1 day');

        return $this->cache->get('taverne.yesterday.' . ParisDay::format($day), function (ItemInterface $item) use ($day) {
            $out = [];
            $puzzles = $this->plays->puzzlesOfDay($day);
            foreach (V::DAILY_GAMES as $game) {
                if (!$this->plays->hasRules($game)) {
                    continue;
                }
                foreach (V::DAILY_LEVELS[$game] ?? [V::LEVEL_NORMAL] as $level) {
                    $puzzle = $puzzles[$game . '/' . $level] ?? null;
                    if ($puzzle !== null) {
                        $out[] = ['game' => $game, 'level' => $level, 'label' => V::GAME_LABELS[$game], 'answer' => $this->plays->rulesOf($game)->answer($puzzle)];
                    }
                }
            }
            $item->expiresAfter($out === [] ? 300 : 86400);

            return $out;
        });
    }
}
