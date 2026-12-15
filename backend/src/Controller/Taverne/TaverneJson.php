<?php

namespace App\Controller\Taverne;

use App\Entity\User;
use App\Taverne\TaverneError;
use App\Taverne\TaverneMembers;
use App\Taverne\TaverneVocabulary as V;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Ce que partagent les contrôleurs de la Taverne : refus en `{ "error", "message" }` avec le bon
 * statut, corps JSON, membre actif exigé pour jouer, limite de débit, jeu lu dans l'adresse.
 */
trait TaverneJson
{
    /** @param callable(): mixed $action */
    private function run(callable $action, int $status = 200): JsonResponse
    {
        try {
            return $this->json($action(), $status);
        } catch (TaverneError $e) {
            return $this->json($e->toArray(), $e->status);
        }
    }

    private function body(Request $request): array
    {
        $content = $request->getContent();
        if ($content === '') {
            return [];
        }
        try {
            $data = json_decode($content, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw TaverneError::invalid('Corps JSON invalide.');
        }
        if (!is_array($data) || (array_is_list($data) && $data !== [])) {
            throw TaverneError::invalid('Un objet JSON est attendu.');
        }

        return $data;
    }

    /** Jouer, voir les classements et l'Apparence : un compte lié à un principal actif (spec 10, § 7). */
    private function activeId(User $user, TaverneMembers $members): int
    {
        if ($user->getId() === null || !$members->isActive($user->getId())) {
            throw TaverneError::inactive();
        }

        return $user->getId();
    }

    /**
     * Un essai qui peut ne rien désigner (Panoplie, spec 10.1, § 4) : une telle saisie ne compte
     * pas d'essai mais consomme la limite `taverne_probe` ; la limite épuisée, on attend.
     */
    private function probing(RateLimiterFactoryInterface $probe, int $userId, callable $guess): mixed
    {
        $limiter = $probe->create('user-' . $userId);
        if ($limiter->consume(0)->getRemainingTokens() <= 0) {
            throw TaverneError::tooManyProbes();
        }
        try {
            return $guess();
        } catch (TaverneError $e) {
            if ($e->probe) {
                $limiter->consume();
            }
            throw $e;
        }
    }

    private function limit(RateLimiterFactoryInterface $limiter, int $userId): void
    {
        if (!$limiter->create('user-' . $userId)->consume()->isAccepted()) {
            throw TaverneError::tooFast();
        }
    }

    /** « dofusdle » → DOFUSDLE (les jeux du jour ; un autre nom répond 404). */
    private static function game(string $slug): string
    {
        $game = strtoupper($slug);
        if (!in_array($game, V::DAILY_GAMES, true)) {
            throw TaverneError::unknownGame();
        }

        return $game;
    }

    private static function level(Request $request, array $body = []): string
    {
        $level = $body['level'] ?? $request->query->get('level') ?? V::LEVEL_NORMAL;
        if (!in_array($level, [V::LEVEL_NORMAL, V::LEVEL_EXPERT], true)) {
            throw TaverneError::invalid('Niveau : NORMAL ou EXPERT.');
        }

        return $level;
    }
}
