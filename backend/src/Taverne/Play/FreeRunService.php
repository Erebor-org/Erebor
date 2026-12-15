<?php

namespace App\Taverne\Play;

use App\Taverne\Draw\TargetPool;
use App\Taverne\ParisDay;
use App\Taverne\Reward\RewardService;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * La course libre (spec 10, § 4 « Le mode libre ») : 90 s pour enchaîner le plus de bonnes
 * réponses. Le serveur tire chaque cible une à une et tient le chrono (début et fin à lui,
 * tolérance réseau 2 s) ; un indice coûte 5 s ; une erreur ne coûte que du temps. Score = bonnes
 * réponses, départagées par la durée. **Aucune Renommée** ; les records font les classements
 * « Libre » et les hauts faits du Puits.
 *
 * La cible courante vit dans `state` (jamais envoyée) ; `guesses` ne garde que les essais de la
 * manche en cours. Les réponses du jour de ce jeu sont exclues du tirage : une course ne dévoile
 * jamais l'énigme du jour.
 */
final class FreeRunService
{
    public const SECONDS = 90;
    public const TOLERANCE = 2;
    public const HINT_PENALTY = 5;

    /**
     * Les difficultés du mode libre, par jeu (spec 10, § 5 ; plan 10b) : Sortdle Facile (les 11
     * premiers sorts), Difficile (tous) et Expert (icône déformée) ; Fragment Expert (silhouette
     * seule) ; une seule pour les autres.
     */
    public const DIFFICULTIES = [
        V::DOFUSDLE => [V::LEVEL_NORMAL, V::LEVEL_EXPERT],
        V::SORTDLE => [V::DIFF_FACILE, V::DIFF_DIFFICILE, V::DIFF_EXPERT],
        V::FRAGMENT => [V::LEVEL_NORMAL, V::LEVEL_EXPERT],
        V::PANOPLIE => [V::LEVEL_NORMAL],
        // Chaîne d'artisan Difficile (spec 10.1, § 5) : toutes les ressources des deux recettes masquées.
        V::ARTISAN => [V::LEVEL_NORMAL, V::DIFF_DIFFICILE],
        V::EREBORDLE => [V::LEVEL_NORMAL],
        V::AVIS => [V::LEVEL_NORMAL],
    ];

    /** @var array<string, TargetPool> */
    private array $pools = [];

    private \Random\Randomizer $random;

    /** @param iterable<TargetPool> $pools */
    public function __construct(
        private readonly Connection $db,
        private readonly ParisDay $paris,
        private readonly PlayService $plays,
        private readonly RewardService $rewards,
        #[AutowireIterator('app.taverne.pool')] iterable $pools,
        ?\Random\Randomizer $random = null,
    ) {
        foreach ($pools as $pool) {
            $this->pools[$pool->game()] = $pool;
        }
        $this->random = $random ?? new \Random\Randomizer();
    }

    /** Une nouvelle course ; une course encore ouverte du membre est close d'abord. */
    public function start(int $userId, string $game, string $difficulty): array
    {
        $this->plays->rulesOf($game);
        if (!in_array($difficulty, self::DIFFICULTIES[$game] ?? [], true)) {
            throw TaverneError::invalid('Difficulté inconnue.');
        }
        $this->closeOpenRuns($userId);
        $target = $this->drawTarget($game, $difficulty, []);
        $state = ['target' => $target, 'round' => 1, 'roundHints' => 0, 'penalty' => 0, 'tries' => 0, 'served' => [$target], 'solved' => []];

        $id = (int) $this->db->fetchOne(<<<'SQL'
            INSERT INTO taverne_play (user_id, puzzle_id, game, mode, difficulty, status, guesses, hints_used, score, state, started_at)
            VALUES (?, NULL, ?, 'FREE', ?, 'EN_COURS', '[]', 0, 0, CAST(? AS jsonb), ?) RETURNING id
            SQL, [$userId, $game, $difficulty, json_encode($state), $this->paris->now()->format(DATE_ATOM)]);

        return $this->load($id);
    }

    /**
     * Un essai sur la cible courante. Juste : +1 et cible suivante. Dans un jeu à plusieurs
     * réponses (pièces de Panoplie, maillons de la Chaîne), chaque bonne réponse compte +1 ; la
     * dernière passe à la cible suivante.
     *
     * @return array{play: array, result: ?GuessResult, answer: ?array}
     */
    public function guess(int $userId, int $playId, mixed $value): array
    {
        return $this->inRun($userId, $playId, function (array $play) use ($value) {
            $rules = $this->plays->rulesOf($play['game']);
            $puzzle = $this->puzzle($play);
            $result = $rules->evaluate($puzzle, $value, $play['guesses']);
            PlayService::refuseRepeat($play['guesses'], $result);
            $answer = null;
            // Tous les essais de la partie : à bonnes réponses égales, le moins d'essais l'emporte.
            $state = $play['state'];
            $state['tries'] = (int) ($state['tries'] ?? 0) + 1;
            if ($result->correct) {
                $answer = $rules->answer($puzzle);
                $state['solved'][] = ['round' => $state['round'], 'name' => $answer['name'], 'hints' => $state['roundHints']];
                $state['target'] = $this->drawTarget($play['game'], $play['difficulty'], $state['served']);
                $state['served'][] = $state['target'];
                $state['round']++;
                $state['roundHints'] = 0;
                $this->save($play['id'], ['guesses' => [], 'state' => $state, 'score' => $play['score'] + 1]);
            } else {
                $guesses = $play['guesses'];
                $guesses[] = $result->entry();
                $step = ($result->guess['right'] ?? false) === true ? 1 : 0;
                $this->save($play['id'], ['guesses' => $guesses, 'state' => $state, 'score' => $play['score'] + $step]);
            }

            return ['play' => $this->load($play['id']), 'result' => $result, 'answer' => $answer];
        });
    }

    /** @return array{play: array, hint: array} */
    public function hint(int $userId, int $playId): array
    {
        return $this->inRun($userId, $playId, function (array $play) {
            $rules = $this->plays->rulesOf($play['game']);
            $state = $play['state'];
            if ($state['roundHints'] >= $rules->hintCount()) {
                throw TaverneError::noMoreHints();
            }
            $state['roundHints']++;
            $state['penalty'] += self::HINT_PENALTY;
            $hint = $rules->hint($this->puzzle($play), $state['roundHints']);
            $this->save($play['id'], ['state' => $state, 'hints_used' => $play['hints_used'] + 1]);

            return ['play' => $this->load($play['id']), 'hint' => $hint];
        });
    }

    /** Fin de course demandée par le membre (ou constatée) : le score reste. */
    public function end(int $userId, int $playId): array
    {
        return $this->db->transactional(function () use ($userId, $playId) {
            $play = $this->lock($userId, $playId);
            if ($play['status'] === V::STATUS_PLAYING) {
                $this->finish($play);
            }

            return $this->load($playId);
        });
    }

    /**
     * Clôt les courses dont le temps est passé sans fin envoyée (appelée par app:taverne:minuit à
     * chaque passage, et au début d'une course du membre).
     *
     * @return int le nombre de courses closes
     */
    public function sweep(?int $userId = null): int
    {
        $since = $this->paris->now()->modify(sprintf('-%d seconds', self::SECONDS + self::TOLERANCE))->format(DATE_ATOM);
        $ids = $this->db->fetchFirstColumn(
            "SELECT id FROM taverne_play WHERE mode = 'FREE' AND status = 'EN_COURS' AND started_at < ? AND (CAST(? AS int) IS NULL OR user_id = ?) ORDER BY id",
            [$since, $userId, $userId],
        );
        foreach ($ids as $id) {
            $this->db->transactional(function () use ($id) {
                $play = self::decode($this->db->fetchAssociative('SELECT * FROM taverne_play WHERE id = ? FOR UPDATE', [$id]));
                if ($play['status'] === V::STATUS_PLAYING) {
                    $this->finish($play);
                }
            });
        }

        return count($ids);
    }

    /** Une course du membre (pour la page) : jamais la cible. */
    public function load(int $playId): array
    {
        $row = $this->db->fetchAssociative("SELECT * FROM taverne_play WHERE id = ? AND mode = 'FREE'", [$playId]);
        if ($row === false) {
            throw TaverneError::notFound('Course introuvable.');
        }

        return self::decode($row);
    }

    /** La course d'un membre, s'il en est le joueur. */
    public function own(int $userId, int $playId): array
    {
        $play = $this->load($playId);
        if ($play['user_id'] !== $userId) {
            throw TaverneError::notFound('Course introuvable.');
        }

        return $play;
    }

    /** L'heure de fin de la course (90 s moins les indices). */
    public static function deadline(array $play): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($play['started_at']))->modify(sprintf('+%d seconds', self::SECONDS - (int) ($play['state']['penalty'] ?? 0)));
    }

    /**
     * La cible courante d'une course, sous la forme d'une énigme (pour les règles) : `level` est
     * la difficulté, `free` dit aux règles qu'il s'agit du mode libre.
     */
    public function puzzle(array $play): array
    {
        return [
            'id' => 0, 'game' => $play['game'], 'level' => $play['difficulty'], 'day' => ParisDay::format($this->paris->today()),
            'answer_ref' => (int) $play['state']['target'], 'data' => [], 'x2' => false, 'free' => true,
        ];
    }

    private function inRun(int $userId, int $playId, callable $action): array
    {
        $expired = false;
        $out = $this->db->transactional(function () use ($userId, $playId, $action, &$expired) {
            $play = $this->lock($userId, $playId);
            if ($play['status'] !== V::STATUS_PLAYING) {
                throw TaverneError::finished();
            }
            $limit = self::deadline($play)->modify(sprintf('+%d seconds', self::TOLERANCE));
            if ($this->paris->now() > $limit) {
                $this->finish($play);
                $expired = true;

                return null;
            }

            return $action($play);
        });
        if ($expired) {
            throw TaverneError::expired();
        }

        return $out;
    }

    private function lock(int $userId, int $playId): array
    {
        $row = $this->db->fetchAssociative("SELECT * FROM taverne_play WHERE id = ? AND user_id = ? AND mode = 'FREE' FOR UPDATE", [$playId, $userId]);
        if ($row === false) {
            throw TaverneError::notFound('Course introuvable.');
        }

        return self::decode($row);
    }

    private function finish(array $play): void
    {
        $now = $this->paris->now();
        $deadline = self::deadline($play);
        $end = $now < $deadline ? $now : $deadline;
        $duration = max(0, (int) round(((float) $end->format('U.u') - (float) (new \DateTimeImmutable($play['started_at']))->format('U.u')) * 1000));
        $status = $now < $deadline ? V::STATUS_GAVE_UP : V::STATUS_LOST;
        $this->db->executeStatement(
            'UPDATE taverne_play SET status = ?, finished_at = ?, duration_ms = ? WHERE id = ?',
            [$status, $now->format(DATE_ATOM), $duration, $play['id']],
        );
        if ($play['score'] > 0) {
            $this->rewards->evaluate([(int) $play['user_id']]);
        }
    }

    private function closeOpenRuns(int $userId): void
    {
        foreach ($this->db->fetchFirstColumn("SELECT id FROM taverne_play WHERE user_id = ? AND mode = 'FREE' AND status = 'EN_COURS'", [$userId]) as $id) {
            $this->end($userId, (int) $id);
        }
    }

    /** Une cible au hasard, ni déjà servie dans la course, ni réponse du jour de ce jeu. */
    private function drawTarget(string $game, string $difficulty, array $served): int
    {
        $pool = $this->pools[$game] ?? throw TaverneError::unknownGame();
        $today = array_map('intval', $this->db->fetchFirstColumn('SELECT answer_ref FROM taverne_puzzle WHERE game = ? AND day = ?', [$game, ParisDay::format($this->paris->today())]));
        $candidates = array_values(array_diff($pool->candidates($difficulty), $today));
        $fresh = array_values(array_diff($candidates, $served));
        $pick = $fresh !== [] ? $fresh : $candidates;
        if ($pick === []) {
            throw TaverneError::notFound('Rien à deviner pour l\'instant.');
        }

        return $pick[$this->random->getInt(0, count($pick) - 1)];
    }

    private function save(int $id, array $fields): void
    {
        $sets = [];
        $params = [];
        foreach ($fields as $col => $value) {
            $sets[] = in_array($col, ['guesses', 'state'], true) ? "$col = CAST(? AS jsonb)" : "$col = ?";
            $params[] = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
        }
        $params[] = $id;
        $this->db->executeStatement(sprintf('UPDATE taverne_play SET %s WHERE id = ?', implode(', ', $sets)), $params);
    }

    private static function decode(array $row): array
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
