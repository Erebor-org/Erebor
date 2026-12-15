<?php

namespace App\Controller\Taverne;

use App\Entity\User;
use App\Taverne\ParisDay;
use App\Taverne\Play\FreeRunService;
use App\Taverne\Play\PlayView;
use App\Taverne\TaverneMembers;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * La course libre (spec 10, § 4 et § 8) : 90 s chronométrées par le serveur, aucune Renommée.
 * Le navigateur affiche le chrono, mais seul celui du serveur compte.
 */
#[IsGranted('ROLE_USER')]
#[Route('/taverne')]
class FreeRunController extends AbstractController
{
    use TaverneJson;

    public function __construct(
        private readonly TaverneMembers $members,
        private readonly FreeRunService $runs,
        private readonly PlayView $view,
        private readonly ParisDay $paris,
        #[Autowire(service: 'limiter.taverne_free')] private readonly RateLimiterFactoryInterface $limiter,
        #[Autowire(service: 'limiter.taverne_probe')] private readonly RateLimiterFactoryInterface $probeLimiter,
    ) {
    }

    /** { difficulty } : celles de FreeRunService::DIFFICULTIES pour ce jeu. */
    #[Route('/{game}/free/start', name: 'taverne_free_start', methods: ['POST'], requirements: ['game' => '[a-z]+'])]
    public function start(string $game, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($game, $request, $user) {
            $userId = $this->activeId($user, $this->members);
            $this->limit($this->limiter, $userId);
            $difficulty = $this->body($request)['difficulty'] ?? 'NORMAL';

            return $this->view->free($this->runs->start($userId, self::game($game), is_string($difficulty) ? $difficulty : ''), $this->paris->now());
        }, 201);
    }

    #[Route('/free/{playId}', name: 'taverne_free_show', methods: ['GET'], requirements: ['playId' => '\d+'])]
    public function show(int $playId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($playId, $user) {
            $userId = $this->activeId($user, $this->members);
            $this->runs->sweep($userId);

            return $this->view->free($this->runs->own($userId, $playId), $this->paris->now());
        });
    }

    /** { value } → la course, le retour de l'essai, et la réponse s'il est juste. */
    #[Route('/free/{playId}/guess', name: 'taverne_free_guess', methods: ['POST'], requirements: ['playId' => '\d+'])]
    public function guess(int $playId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($playId, $request, $user) {
            $userId = $this->activeId($user, $this->members);
            $this->limit($this->limiter, $userId);
            $value = $this->body($request)['value'] ?? null;
            $out = $this->probing($this->probeLimiter, $userId, fn () => $this->runs->guess($userId, $playId, $value));

            return $this->view->free($out['play'], $this->paris->now()) + [
                'last' => ['guess' => $out['result']->guess, 'feedback' => $out['result']->feedback, 'correct' => $out['result']->correct],
                'answer' => $out['answer'],
            ];
        });
    }

    #[Route('/free/{playId}/hint', name: 'taverne_free_hint', methods: ['POST'], requirements: ['playId' => '\d+'])]
    public function hint(int $playId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($playId, $user) {
            $userId = $this->activeId($user, $this->members);
            $this->limit($this->limiter, $userId);

            return $this->view->free($this->runs->hint($userId, $playId)['play'], $this->paris->now());
        });
    }

    #[Route('/free/{playId}/end', name: 'taverne_free_end', methods: ['POST'], requirements: ['playId' => '\d+'])]
    public function end(int $playId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($playId, $user) {
            $userId = $this->activeId($user, $this->members);

            return $this->view->free($this->runs->end($userId, $playId), $this->paris->now());
        });
    }
}
