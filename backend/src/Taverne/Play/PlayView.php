<?php

namespace App\Taverne\Play;

use App\Taverne\Image\ImageToken;
use App\Taverne\Scoring;
use App\Taverne\TaverneVocabulary as V;

/**
 * Ce que le navigateur reçoit d'une partie du jour ou d'une course libre : essais, retours,
 * indices, statut, score ; la réponse seulement une fois la partie finie. Les indices de type
 * silhouette reçoivent ici leur adresse par jeton (valable 10 minutes, pour ce membre et cette
 * partie).
 */
final class PlayView
{
    public function __construct(
        private readonly PlayService $plays,
        private readonly FreeRunService $freeRuns,
        private readonly ImageToken $tokens,
        private readonly Scoring $scoring,
    ) {
    }

    /** La partie du jour du membre sur une énigme (ou son absence : « à faire »). */
    public function daily(int $userId, array $puzzle): array
    {
        $rules = $this->plays->rulesOf($puzzle['game']);
        $play = $this->plays->playOf($userId, $puzzle['id']);
        $finished = $play !== null && in_array($play['status'], V::FINISHED, true);
        $hints = [];
        for ($n = 1; $n <= ($play['hints_used'] ?? 0); $n++) {
            $hints[] = $this->decorate($puzzle['game'], $rules->hint($puzzle, $n), $userId, (int) $play['id']);
        }
        $max = $this->scoring->max($puzzle['game'], $puzzle['level']);

        return [
            'game' => $puzzle['game'],
            'slug' => strtolower($puzzle['game']),
            'label' => V::GAME_LABELS[$puzzle['game']] ?? $puzzle['game'],
            'level' => $puzzle['level'],
            'day' => $puzzle['day'],
            'x2' => $puzzle['x2'],
            'maxGuesses' => $rules->maxGuesses($puzzle['level']),
            'hintCount' => $rules->hintCount(),
            // Essais ratés qui ouvrent chaque indice (4, 8, 12) ; les indices sont gratuits.
            'hintUnlocks' => array_map(fn (int $n) => $rules->hintUnlockAfter($n), range(1, $rules->hintCount())),
            'maxScore' => $max,
            'status' => $play['status'] ?? null,
            'started' => $play !== null,
            'guesses' => $play['guesses'] ?? [],
            'misses' => GuessResult::misses($play['guesses'] ?? []),
            'hintsUsed' => $play['hints_used'] ?? 0,
            'hints' => $hints,
            'score' => $finished ? $play['score'] : null,
            'renown' => $finished ? $play['score'] * ($puzzle['x2'] ? 2 : 1) : null,
            'answer' => $finished ? $rules->answer($puzzle) : null,
            'board' => $play !== null ? $this->board($puzzle['game'], $rules, $userId, (int) $play['id'], $play['guesses']) : null,
            'boardData' => $play !== null && $rules instanceof BoardData ? $rules->boardData($puzzle, $play['guesses'], $finished) : null,
            'startOnPlay' => $rules instanceof BoardImage || $rules instanceof BoardData,
            // Énigme réinitialisée par le Meneur : l'heure, pour le bandeau du jeu (jamais l'ancienne cible).
            'resetAt' => $puzzle['data']['resetAt'] ?? null,
            // Remplacée par le serveur (cible hors type, 17 déc. 2026) plutôt que par le Meneur.
            'resetAuto' => isset($puzzle['data']['resetAt']) && ($puzzle['data']['resetBy'] ?? null) === null,
        ];
    }

    /** Une course libre : la manche en cours, le chrono, les cibles trouvées. */
    public function free(array $play, ?\DateTimeImmutable $now = null): array
    {
        $rules = $this->plays->rulesOf($play['game']);
        $open = $play['status'] === V::STATUS_PLAYING;
        $hints = [];
        if ($open) {
            $puzzle = $this->freeRuns->puzzle($play);
            for ($n = 1; $n <= (int) ($play['state']['roundHints'] ?? 0); $n++) {
                $hints[] = $this->decorate($play['game'], $rules->hint($puzzle, $n), $play['user_id'], $play['id'], (int) $play['state']['round']);
            }
        }
        $deadline = FreeRunService::deadline($play);

        return [
            'id' => $play['id'],
            'game' => $play['game'],
            'slug' => strtolower($play['game']),
            'difficulty' => $play['difficulty'],
            'status' => $play['status'],
            'score' => $play['score'],
            'tries' => (int) ($play['state']['tries'] ?? 0),
            'round' => (int) ($play['state']['round'] ?? 1),
            'guesses' => $open ? $play['guesses'] : [],
            'misses' => $open ? GuessResult::misses($play['guesses']) : 0,
            'hintCount' => $rules->hintCount(),
            'hintPenalty' => FreeRunService::HINT_PENALTY,
            'hintsUsed' => (int) ($play['state']['roundHints'] ?? 0),
            'hints' => $hints,
            'solved' => array_map(fn (array $s) => ['round' => $s['round'], 'name' => $s['name']], $play['state']['solved'] ?? []),
            'startedAt' => (new \DateTimeImmutable($play['started_at']))->format(DATE_ATOM),
            'deadline' => $deadline->format(DATE_ATOM),
            'remainingMs' => $open && $now !== null ? max(0, (int) round(((float) $deadline->format('U.u') - (float) $now->format('U.u')) * 1000)) : 0,
            'durationMs' => $play['duration_ms'] !== null ? (int) $play['duration_ms'] : null,
            'board' => $open ? $this->board($play['game'], $rules, (int) $play['user_id'], (int) $play['id'], $play['guesses'], (int) $play['state']['round']) : null,
            'boardData' => $open && $rules instanceof BoardData ? $rules->boardData($this->freeRuns->puzzle($play), $play['guesses'], false) : null,
        ];
    }

    /**
     * L'adresse (par jeton) de l'image du plateau, pour un jeu BoardImage. Le jeton ne dit pas
     * l'état : le serveur le relit sur la partie. Le nombre d'essais n'est là que pour que le
     * navigateur recharge l'image après un essai.
     */
    private function board(string $game, GameRules $rules, int $userId, int $playId, array $guesses, int $round = 0): ?string
    {
        if (!$rules instanceof BoardImage) {
            return null;
        }

        return sprintf('/taverne/%s/image/%s?n=%d', strtolower($game), $this->tokens->sign($userId, $playId, 'board', $round), count($guesses));
    }

    /** Un indice tel que l'envoie le serveur (silhouette : son adresse par jeton). */
    public function decorate(string $game, array $hint, int $userId, int $playId, int $round = 0): array
    {
        if (($hint['kind'] ?? null) === 'silhouette') {
            $hint['image'] = sprintf('/taverne/%s/image/%s', strtolower($game), $this->tokens->sign($userId, $playId, 'silhouette', $round));
        }

        return $hint;
    }
}
