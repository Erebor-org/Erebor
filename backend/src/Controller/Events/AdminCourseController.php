<?php

namespace App\Controller\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\User;
use App\Events\CourseService;
use App\Events\CourseView;
use App\Events\EventError;
use App\Events\EventService;
use App\Security\Voter\CommunityEventVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * La régie de la course d'orientation (lot 12.2, spec 12.2 § 4) : réservée à EVENT_MANAGE, comme
 * toute la gestion des événements. Chaque action renvoie la vue des gestionnaires (CourseView::admin).
 */
#[IsGranted(CommunityEventVoter::MANAGE)]
#[Route('/admin/events/{id}/course', requirements: ['id' => '\d+'])]
class AdminCourseController extends AbstractController
{
    use EventJson;
    use CourseLive;

    public function __construct(
        private readonly EventService $events,
        private readonly CourseService $courses,
        private readonly CourseView $view,
    ) {
    }

    #[Route('', name: 'admin_events_course', methods: ['GET'])]
    public function show(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        try {
            $e = $this->event($id);
        } catch (EventError $error) {
            return $this->json($error->toArray(), $error->status());
        }

        return $this->live($request, $e, 'admin', $user, fn () => $this->view->admin($e));
    }

    #[Route('/settings', name: 'admin_events_course_settings', methods: ['PUT'])]
    public function settings(int $id, Request $request): JsonResponse
    {
        return $this->act($id, fn (CommunityEvent $e) => $this->courses->updateSettings($e, $this->body($request)));
    }

    #[Route('/steps', name: 'admin_events_course_steps', methods: ['PUT'])]
    public function steps(int $id, Request $request): JsonResponse
    {
        return $this->act($id, function (CommunityEvent $e) use ($request) {
            $steps = $this->body($request)['steps'] ?? null;
            if (!is_array($steps) || !array_is_list($steps)) {
                throw EventError::invalid('steps : la liste des étapes est attendue.');
            }
            $this->courses->saveSteps($e, $steps);
        });
    }

    #[Route('/start', name: 'admin_events_course_start', methods: ['POST'])]
    public function start(int $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, fn (CommunityEvent $e) => $this->courses->start($e, $user));
    }

    #[Route('/runners/{runnerId}/validate', name: 'admin_events_course_validate', methods: ['POST'], requirements: ['runnerId' => '\d+'])]
    public function validate(int $id, int $runnerId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, fn (CommunityEvent $e) => $this->courses->managerValidate($e, $user, $runnerId));
    }

    #[Route('/runners/{runnerId}/validate/last', name: 'admin_events_course_cancel', methods: ['DELETE'], requirements: ['runnerId' => '\d+'])]
    public function cancel(int $id, int $runnerId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, fn (CommunityEvent $e) => $this->courses->cancelLast($e, $user, $runnerId));
    }

    #[Route('/runners/{runnerId}/abandon', name: 'admin_events_course_abandon', methods: ['POST'], requirements: ['runnerId' => '\d+'])]
    public function abandon(int $id, int $runnerId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, fn (CommunityEvent $e) => $this->courses->managerAbandon($e, $user, $runnerId));
    }

    #[Route('/message', name: 'admin_events_course_message', methods: ['POST'])]
    public function message(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, fn (CommunityEvent $e) => $this->courses->message($e, $user, $this->body($request)['text'] ?? null));
    }

    #[Route('/finish', name: 'admin_events_course_finish', methods: ['POST'])]
    public function finish(int $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, fn (CommunityEvent $e) => $this->courses->finish($e, $user));
    }

    /** Le message de fin (Discord) et le dévoilement du parcours à la publication. */
    #[Route('/end-message', name: 'admin_events_course_ending', methods: ['PUT'])]
    public function ending(int $id, Request $request): JsonResponse
    {
        return $this->act($id, fn (CommunityEvent $e) => $this->courses->setEnding($e, $this->body($request)));
    }

    /** @param callable(CommunityEvent): mixed $action */
    private function act(int $id, callable $action): JsonResponse
    {
        return $this->run(function () use ($id, $action) {
            $e = $this->event($id);
            $action($e);

            return $this->view->admin($e);
        });
    }

    private function event(int $id): CommunityEvent
    {
        $e = $this->events->find($id);
        if (!$e->isOrientation()) {
            throw EventError::notFound('Cet événement n\'est pas une course d\'orientation.');
        }

        return $e;
    }
}
