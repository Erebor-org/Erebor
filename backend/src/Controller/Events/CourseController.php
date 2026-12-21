<?php

namespace App\Controller\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\User;
use App\Events\CourseQueries;
use App\Events\CourseService;
use App\Events\CourseView;
use App\Events\EventError;
use App\Events\EventQueries;
use App\Security\Voter\CommunityEventVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * La course d'orientation vue des membres, des coureurs et des donneurs (lot 12.2, spec 12.2 § 4).
 * Chaque route vérifie sa place : coureur (`runnerOf`, sinon 404), donneur (`holder_user_id`, sinon
 * 404 ou 403), membre (événement visible et de type ORIENTATION). Les vues viennent de CourseView,
 * une par public.
 */
#[IsGranted('ROLE_USER')]
#[Route('/events/{slug}', requirements: ['slug' => EventController::SLUG])]
class CourseController extends AbstractController
{
    use EventJson;
    use CourseLive;

    public function __construct(
        private readonly EventQueries $events,
        private readonly CourseQueries $queries,
        private readonly CourseService $courses,
        private readonly CourseView $view,
    ) {
    }

    #[Route('/course', name: 'events_course', methods: ['GET'])]
    public function course(string $slug, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->withEvent($slug, fn (CommunityEvent $e) => $this->live($request, $e, 'public', $user,
            fn () => $this->view->public($e, $user, $this->canManage())));
    }

    // ── Le coureur ─────────────────────────────────────────────────────────────────────────

    #[Route('/course/mine', name: 'events_course_mine', methods: ['GET'])]
    public function mine(string $slug, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->withEvent($slug, function (CommunityEvent $e) use ($request, $user) {
            $runner = $this->runner($e, $user);

            return $this->live($request, $e, 'mine', $user, fn () => $this->view->mine($e, $runner, $user));
        });
    }

    #[Route('/course/mine/code', name: 'events_course_code', methods: ['POST'])]
    public function code(string $slug, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $request, $user) {
            $e = $this->event($slug);
            $outcome = $this->courses->code($e, $user, $this->body($request)['code'] ?? null);

            return $this->mineAfter($e, $user) + ['validated' => [
                'characterName' => $outcome['checkpoint']->getStep()->getCharacterName(),
                'finished' => $outcome['finished'],
            ]];
        });
    }

    #[Route('/course/mine/backup', name: 'events_course_backup', methods: ['POST'])]
    public function backup(string $slug, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $user) {
            $e = $this->event($slug);
            $this->courses->seeBackup($e, $user);

            return $this->mineAfter($e, $user);
        });
    }

    #[Route('/course/mine/zone', name: 'events_course_zone', methods: ['POST'])]
    public function zone(string $slug, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $user) {
            $e = $this->event($slug);
            $this->courses->seeZone($e, $user);

            return $this->mineAfter($e, $user);
        });
    }

    #[Route('/course/mine/abandon', name: 'events_course_abandon', methods: ['POST'])]
    public function abandon(string $slug, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $user) {
            $e = $this->event($slug);
            $this->courses->abandon($e, $user);

            return $this->mineAfter($e, $user);
        });
    }

    // ── Les volontaires ────────────────────────────────────────────────────────────────────

    #[Route('/helpers', name: 'events_course_help_offer', methods: ['POST'])]
    public function offerHelp(string $slug, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $user) {
            $e = $this->event($slug);
            $this->courses->offerHelp($e, $user);

            return $this->view->public($e, $user, $this->canManage());
        }, 201);
    }

    #[Route('/helpers', name: 'events_course_help_withdraw', methods: ['DELETE'])]
    public function withdrawHelp(string $slug, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $user) {
            $e = $this->event($slug);
            $this->courses->withdrawHelp($e, $user);

            return $this->view->public($e, $user, $this->canManage());
        });
    }

    // ── Le donneur ─────────────────────────────────────────────────────────────────────────

    #[Route('/course/station', name: 'events_course_station', methods: ['GET'])]
    public function station(string $slug, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->withEvent($slug, function (CommunityEvent $e) use ($request, $user) {
            $held = $this->held($e, $user);

            return $this->live($request, $e, 'station', $user, fn () => $this->view->station($e, $held));
        });
    }

    #[Route('/course/station/{stepId}/runners/{runnerId}/validate', name: 'events_course_station_validate', methods: ['POST'], requirements: ['stepId' => '\d+', 'runnerId' => '\d+'])]
    public function holderValidate(string $slug, int $stepId, int $runnerId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $stepId, $runnerId, $user) {
            $e = $this->event($slug);
            $this->held($e, $user);
            $this->courses->holderValidate($e, $user, $stepId, $runnerId);

            return $this->view->station($e, $this->queries->heldBy($e, $user));
        });
    }

    // ── Les briques ────────────────────────────────────────────────────────────────────────

    /** @param callable(CommunityEvent): Response $then */
    private function withEvent(string $slug, callable $then): Response
    {
        try {
            return $then($this->event($slug));
        } catch (EventError $error) {
            return $this->json($error->toArray(), $error->status());
        }
    }

    private function event(string $slug): CommunityEvent
    {
        $e = $this->events->bySlug($slug, $this->canManage());
        if (!$e->isOrientation()) {
            throw EventError::notFound('Cet événement n\'est pas une course d\'orientation.');
        }

        return $e;
    }

    private function runner(CommunityEvent $e, User $user): \App\Entity\Events\CourseRunner
    {
        if (!$e->isCourseStarted()) {
            throw EventError::notFound('La course n\'est pas encore partie.');
        }

        return $this->queries->runnerOf($e, $user) ?? throw EventError::notFound('Tu ne cours pas dans cette course.');
    }

    /** @return list<\App\Entity\Events\CourseStep> les étapes que je tiens, sinon 404 */
    private function held(CommunityEvent $e, User $user): array
    {
        $held = $this->queries->heldBy($e, $user);
        if ($held === []) {
            throw EventError::notFound('Tu ne tiens aucune étape de cette course.');
        }

        return $held;
    }

    private function mineAfter(CommunityEvent $e, User $user): array
    {
        return $this->view->mine($e, $this->runner($e, $user), $user);
    }

    private function canManage(): bool
    {
        return $this->isGranted(CommunityEventVoter::MANAGE);
    }
}
