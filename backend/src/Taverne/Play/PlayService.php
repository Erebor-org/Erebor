<?php

namespace App\Taverne\Play;

use App\Taverne\Draw\PuzzleDrawer;
use App\Taverne\ParisDay;
use App\Taverne\Renown\RenownLedger;
use App\Taverne\Reward\RewardService;
use App\Taverne\Scoring;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Une partie du jour (spec 10, § 4) : une seule par membre et par énigme. Elle commence au
 * premier essai ou au premier indice (pas à l'ouverture de la page) et se termine quand la
 * réponse est trouvée, à l'abandon, ou au nombre maximal d'essais. Tout est décidé ici, côté
 * serveur : le navigateur n'envoie que l'essai.
 *
 * Chaque action verrouille la ligne de la partie (`FOR UPDATE`) : deux essais envoyés en même
 * temps ne passent pas l'un sur l'autre.
 *
 * À la fin : le score (Scoring), la Renommée (RenownLedger, ×2 compris) et les récompenses.
 */
final class PlayService
{
    /**
     * Pendant la journée, une énigme qui manque n'est retirée qu'une fois par cette durée (en
     * secondes) : un jeu sans vivier ne relance plus le tirage à chaque visite (audit des lenteurs,
     * docs/audits/performance-etape0.md). Le CronJob de minuit passe aussi toutes les 5 minutes.
     */
    public const DRAW_RETRY_SECONDS = 300;

    /** @var array<string, GameRules> */
    private array $rules = [];

    /** @var array<array{userId: int, code: string, season: string}> récompenses de la dernière action */
    private array $lastRewards = [];

    /** @param iterable<GameRules> $rules */
    public function __construct(
        private readonly Connection $db,
        private readonly ParisDay $paris,
        private readonly PuzzleDrawer $drawer,
        private readonly Scoring $scoring,
        private readonly RenownLedger $renown,
        private readonly RewardService $rewards,
        #[AutowireIterator('app.taverne.rules')] iterable $rules,
        // Sans cache (tests qui construisent le service), le tirage est tenté à chaque fois.
        #[Autowire(service: 'taverne.cache')] private readonly ?CacheInterface $cache = null,
    ) {
        foreach ($rules as $r) {
            $this->rules[$r->game()] = $r;
        }
    }

    /** Les récompenses obtenues par la dernière action (pour la cloche et #taverne). */
    public function lastRewards(): array
    {
        return $this->lastRewards;
    }

    /**
     * L'énigme du jour d'un jeu et d'un niveau (tirée sur le moment si la commande de minuit
     * n'est pas encore passée).
     *
     * @return array{id: int, game: string, level: string, day: string, answer_ref: int, data: array, x2: bool}
     */
    public function todayPuzzle(string $game, string $level): array
    {
        $this->rulesOf($game);
        if (!in_array($level, V::DAILY_LEVELS[$game] ?? [V::LEVEL_NORMAL], true)) {
            throw TaverneError::invalid('Niveau inconnu.');
        }
        $today = $this->paris->today();
        $puzzle = $this->puzzle($game, $level, $today);
        if ($puzzle === null) {
            if (!$this->mayDraw($today)) {
                throw TaverneError::notFound();
            }
            $this->drawer->drawDay($today);
            $puzzle = $this->puzzle($game, $level, $today) ?? throw TaverneError::notFound();
        } elseif ($this->drawer->enforce($game, $level, $today)) {
            // Avis : une cible qui n'est pas un recherché est remplacée sur-le-champ (17 déc. 2026).
            $puzzle = $this->puzzle($game, $level, $today) ?? throw TaverneError::notFound();
        }

        return $puzzle;
    }

    /**
     * Toutes les énigmes du jour en une requête (GET /taverne/today), tirées sur le moment s'il en
     * manque (au plus une fois par DRAW_RETRY_SECONDS).
     *
     * @return array<string, array> par « JEU/NIVEAU »
     */
    public function todayPuzzles(): array
    {
        $today = $this->paris->today();
        $puzzles = $this->puzzlesOfDay($today);
        foreach ($this->drawer->games() as $game) {
            foreach (V::DAILY_LEVELS[$game] ?? [V::LEVEL_NORMAL] as $level) {
                if (!isset($puzzles[$game . '/' . $level])) {
                    if ($this->mayDraw($today)) {
                        $this->drawer->drawDay($today);
                        $puzzles = $this->puzzlesOfDay($today);
                    }
                    break 2;
                }
            }
        }

        return $puzzles;
    }

    /** @return array<string, array> les énigmes d'un jour, par « JEU/NIVEAU » */
    public function puzzlesOfDay(\DateTimeInterface $day): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative('SELECT * FROM taverne_puzzle WHERE day = ?', [ParisDay::format($day)]) as $row) {
            $out[$row['game'] . '/' . $row['level']] = self::decodePuzzle($row);
        }

        return $out;
    }

    /**
     * Les parties du membre sur ces énigmes, par id d'énigme.
     *
     * @param int[] $puzzleIds
     * @return array<int, array>
     */
    public function playsOf(int $userId, array $puzzleIds): array
    {
        if ($puzzleIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAllAssociative(
            'SELECT * FROM taverne_play WHERE user_id = :user AND puzzle_id IN (:ids)',
            ['user' => $userId, 'ids' => $puzzleIds],
            ['ids' => ArrayParameterType::INTEGER],
        ) as $row) {
            $out[(int) $row['puzzle_id']] = self::decode($row);
        }

        return $out;
    }

    /**
     * Nombre de joueurs de chaque énigme (parties commencées).
     *
     * @param int[] $puzzleIds
     * @return array<int, int>
     */
    public function playerCounts(array $puzzleIds): array
    {
        if ($puzzleIds === []) {
            return [];
        }

        return array_map('intval', $this->db->fetchAllKeyValue(
            'SELECT puzzle_id, count(*) FROM taverne_play WHERE puzzle_id IN (:ids) GROUP BY puzzle_id',
            ['ids' => $puzzleIds],
            ['ids' => ArrayParameterType::INTEGER],
        ));
    }

    /** Vrai si le tirage du jour peut être tenté maintenant (une fois par DRAW_RETRY_SECONDS). */
    private function mayDraw(\DateTimeInterface $day): bool
    {
        if ($this->cache === null) {
            return true;
        }
        $attempt = false;
        $this->cache->get('taverne.draw_attempt.' . ParisDay::format($day), function (ItemInterface $item) use (&$attempt) {
            $item->expiresAfter(self::DRAW_RETRY_SECONDS);
            $attempt = true;

            return true;
        });

        return $attempt;
    }

    /** La partie du membre sur une énigme, ou null s'il n'a pas commencé. */
    public function playOf(int $userId, int $puzzleId): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM taverne_play WHERE user_id = ? AND puzzle_id = ?', [$userId, $puzzleId]);

        return $row === false ? null : self::decode($row);
    }

    /** Un essai sur l'énigme du jour. */
    public function guess(int $userId, string $game, string $level, mixed $value): array
    {
        $rules = $this->rulesOf($game);
        $puzzle = $this->todayPuzzle($game, $level);

        return $this->inPlay($userId, $puzzle, function (array $play) use ($rules, $puzzle, $value) {
            $result = $rules->evaluate($puzzle, $value, $play['guesses']);
            self::refuseRepeat($play['guesses'], $result);
            $play['guesses'][] = $result->entry();
            $this->db->executeStatement('UPDATE taverne_play SET guesses = CAST(? AS jsonb) WHERE id = ?', [json_encode($play['guesses'], JSON_UNESCAPED_UNICODE), $play['id']]);
            if ($result->correct) {
                return $this->finish($play, $puzzle, V::STATUS_WON);
            }
            if (GuessResult::misses($play['guesses']) >= $rules->maxGuesses($puzzle['level'])) {
                return $this->finish($play, $puzzle, V::STATUS_LOST);
            }

            return $play;
        });
    }

    /**
     * Ouvre la partie du jour sans essai : pour un jeu dont le plateau est une image (BoardImage)
     * ou une affiche (BoardData), il faut le voir pour jouer, donc la partie démarre à « Jouer ». Les autres jeux démarrent à
     * leur premier essai.
     */
    public function start(int $userId, string $game, string $level): array
    {
        $rules = $this->rulesOf($game);
        if (!$rules instanceof BoardImage && !$rules instanceof BoardData) {
            throw TaverneError::invalid('Ce jeu démarre à ton premier essai.');
        }

        return $this->inPlay($userId, $this->todayPuzzle($game, $level), fn (array $play) => $play);
    }

    /**
     * L'indice suivant de l'énigme du jour : gratuit, il s'ouvre après un nombre d'essais ratés
     * (GameRules::hintUnlockAfter) et reste acquis.
     *
     * @return array{play: array, hint: array<string, mixed>}
     */
    public function hint(int $userId, string $game, string $level): array
    {
        $rules = $this->rulesOf($game);
        $puzzle = $this->todayPuzzle($game, $level);
        $hint = [];
        $play = $this->inPlay($userId, $puzzle, function (array $play) use ($rules, $puzzle, &$hint) {
            if ($play['hints_used'] >= $rules->hintCount()) {
                throw TaverneError::noMoreHints();
            }
            $after = $rules->hintUnlockAfter($play['hints_used'] + 1);
            if (GuessResult::misses($play['guesses']) < $after) {
                throw TaverneError::hintLocked($after);
            }
            $play['hints_used']++;
            $hint = $rules->hint($puzzle, $play['hints_used']);
            $this->db->executeStatement('UPDATE taverne_play SET hints_used = ? WHERE id = ?', [$play['hints_used'], $play['id']]);

            return $play;
        });

        return ['play' => $play, 'hint' => $hint];
    }

    /**
     * Abandonner la partie du jour (score 0 ; les indices pris restent notés). Une partie déjà
     * acquise (BonusRound : la classe de Sortdle trouvée) s'arrête gagnée, sans le bonus.
     */
    public function giveUp(int $userId, string $game, string $level): array
    {
        $rules = $this->rulesOf($game);
        $puzzle = $this->todayPuzzle($game, $level);

        return $this->inPlay($userId, $puzzle, fn (array $play) => $this->finish($play, $puzzle, $this->settled($rules, $puzzle, $play) ? V::STATUS_WON : V::STATUS_GAVE_UP));
    }

    private function settled(GameRules $rules, array $puzzle, array $play): bool
    {
        return $rules instanceof BonusRound && $rules->settled($puzzle, $play['guesses']);
    }

    /**
     * Clôt les parties du jour restées en cours d'un jour passé (spec 10, § 4 : « une partie du
     * jour non finie à minuit se termine en PERDUE » ; gagnée si elle était acquise, BonusRound).
     *
     * @return int[] les membres concernés
     */
    public function closeBefore(\DateTimeInterface $day): array
    {
        $users = [];
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT p.id FROM taverne_play p JOIN taverne_puzzle z ON z.id = p.puzzle_id
            WHERE p.mode = 'DAILY' AND p.status = 'EN_COURS' AND z.day < ?
            ORDER BY p.id
            SQL, [ParisDay::format($day)]);
        foreach ($rows as $row) {
            $this->db->transactional(function () use ($row, &$users) {
                $play = self::decode($this->db->fetchAssociative('SELECT * FROM taverne_play WHERE id = ? FOR UPDATE', [$row['id']]));
                if ($play['status'] !== V::STATUS_PLAYING) {
                    return;
                }
                $puzzle = $this->puzzleById((int) $play['puzzle_id']);
                $settled = $this->hasRules($puzzle['game']) && $this->settled($this->rulesOf($puzzle['game']), $puzzle, $play);
                $this->finish($play, $puzzle, $settled ? V::STATUS_WON : V::STATUS_LOST, false);
                $users[] = (int) $play['user_id'];
            });
        }

        return array_values(array_unique($users));
    }

    public function rulesOf(string $game): GameRules
    {
        return $this->rules[$game] ?? throw TaverneError::unknownGame();
    }

    /** Vrai si le jeu a ses règles (les jeux de la 10a). */
    public function hasRules(string $game): bool
    {
        return isset($this->rules[$game]);
    }

    /** L'énigme d'un jour donné (réponses d'hier), sans la tirer. */
    public function puzzleOf(string $game, string $level, \DateTimeInterface $day): ?array
    {
        return $this->puzzle($game, $level, $day);
    }

    /** Un essai déjà proposé (à la même étape) ne compte pas une seconde fois. */
    public static function refuseRepeat(array $guesses, GuessResult $result): void
    {
        foreach ($guesses as $g) {
            if (($g['guess']['id'] ?? null) === ($result->guess['id'] ?? false) && ($g['guess']['step'] ?? null) === ($result->guess['step'] ?? null)) {
                throw TaverneError::invalid('Déjà proposé.');
            }
        }
    }

    /**
     * Ouvre (ou crée) la partie du membre sur l'énigme, verrouillée, et applique l'action.
     *
     * @param callable(array): array $action
     */
    private function inPlay(int $userId, array $puzzle, callable $action): array
    {
        $this->lastRewards = [];

        return $this->db->transactional(function () use ($userId, $puzzle, $action) {
            $this->db->executeStatement(<<<'SQL'
                INSERT INTO taverne_play (user_id, puzzle_id, game, mode, difficulty, status, guesses, hints_used, score, state, started_at)
                VALUES (?, ?, ?, 'DAILY', ?, 'EN_COURS', '[]', 0, 0, '{}', ?)
                ON CONFLICT (user_id, puzzle_id) DO NOTHING
                SQL, [$userId, $puzzle['id'], $puzzle['game'], $puzzle['level'], $this->paris->now()->format(DATE_ATOM)]);
            $play = self::decode($this->db->fetchAssociative('SELECT * FROM taverne_play WHERE user_id = ? AND puzzle_id = ? FOR UPDATE', [$userId, $puzzle['id']]));
            if ($play['status'] !== V::STATUS_PLAYING) {
                throw TaverneError::finished();
            }

            return $action($play);
        });
    }

    /** Termine une partie : statut, score, durée, Renommée, récompenses. */
    private function finish(array $play, array $puzzle, string $status, bool $rewards = true): array
    {
        $now = $this->paris->now();
        $won = $status === V::STATUS_WON;
        $score = $this->scoring->daily($won, GuessResult::misses($play['guesses']), $puzzle['game'], $puzzle['level'], GuessResult::bonus($play['guesses']));
        $duration = (int) round(((float) $now->format('U.u') - (float) (new \DateTimeImmutable($play['started_at']))->format('U.u')) * 1000);
        $this->db->executeStatement(
            'UPDATE taverne_play SET status = ?, score = ?, finished_at = ?, duration_ms = ? WHERE id = ?',
            [$status, $score, $now->format(DATE_ATOM), max(0, $duration), $play['id']],
        );
        $this->renown->recordDailyPlay((int) $play['user_id'], (int) $play['id'], $score, (bool) $puzzle['x2'], ParisDay::parse($puzzle['day']));
        if ($rewards) {
            $this->lastRewards = $this->rewards->evaluate([(int) $play['user_id']]);
        }

        return ['status' => $status, 'score' => $score, 'finished_at' => $now->format(DATE_ATOM), 'duration_ms' => max(0, $duration)] + $play;
    }

    private function puzzle(string $game, string $level, \DateTimeInterface $day): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM taverne_puzzle WHERE game = ? AND level = ? AND day = ?', [$game, $level, ParisDay::format($day)]);

        return $row === false ? null : self::decodePuzzle($row);
    }

    public function puzzleById(int $id): array
    {
        return self::decodePuzzle($this->db->fetchAssociative('SELECT * FROM taverne_puzzle WHERE id = ?', [$id]));
    }

    private static function decodePuzzle(array $row): array
    {
        return [
            'id' => (int) $row['id'], 'game' => $row['game'], 'level' => $row['level'], 'day' => (string) $row['day'],
            'answer_ref' => (int) $row['answer_ref'], 'data' => json_decode((string) $row['data'], true) ?: [], 'x2' => (bool) $row['x2'],
        ];
    }

    public static function decode(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];
        $row['hints_used'] = (int) $row['hints_used'];
        $row['score'] = (int) $row['score'];
        $row['guesses'] = json_decode((string) $row['guesses'], true) ?: [];
        $row['state'] = json_decode((string) $row['state'], true) ?: [];

        return $row;
    }
}
