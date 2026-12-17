<?php

namespace App\Controller\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\User;
use App\Events\EventAnnouncements;
use App\Events\EventError;
use App\Events\EventService;
use App\Events\EventView;
use App\Events\TeamService;
use App\Events\TeamView;
use App\Security\Voter\CommunityEventVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Les équipes côté gestion (lot 12.1, spec 12.1 § 8) : réservé aux gestionnaires des événements
 * (EVENT_MANAGE : ROLE_ANIMATEUR ou ROLE_SUPER_ADMIN ; un ROLE_ADMIN seul est refusé). Chaque
 * écriture renvoie la fiche de gestion, à jour, comme AdminEventController.
 */
#[IsGranted(CommunityEventVoter::MANAGE)]
class AdminEventTeamController extends AbstractController
{
    use EventJson;

    public function __construct(
        private readonly EventService $events,
        private readonly EventView $view,
        private readonly TeamService $teams,
        private readonly TeamView $teamView,
        private readonly EventAnnouncements $announce,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** Les équipes, leurs membres, les invitations, les inscrits sans équipe, « à régler ». */
    #[Route('/admin/events/{id<\d+>}/teams', name: 'admin_events_teams', methods: ['GET'])]
    public function list(int $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($id, $user) {
            $e = $this->events->find($id);

            return TeamView::settings($e) + $this->teamView->forDetail($e, $user, true);
        });
    }

    /** Créer une équipe avec des inscrits (`{name?, userIds}`, le premier capitaine). */
    #[Route('/admin/events/{id<\d+>}/teams', name: 'admin_events_team_create', methods: ['POST'])]
    public function create(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, function (CommunityEvent $e) use ($request) {
            $data = $this->body($request);
            $this->teams->adminCreate($e, self::text($data, 'name'), self::ids($data));
        }, 201);
    }

    /** Renommer, ouvrir ou fermer, nommer le capitaine (`{name?, open?, captainUserId?}`). */
    #[Route('/admin/events/{id<\d+>}/teams/{teamId<\d+>}', name: 'admin_events_team_update', methods: ['PATCH'])]
    public function update(int $id, int $teamId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->teams->adminUpdate($e, $teamId, array_intersect_key($this->body($request), ['name' => true, 'open' => true, 'captainUserId' => true])));
    }

    /** Dissoudre : ses membres restent inscrits, sans équipe. */
    #[Route('/admin/events/{id<\d+>}/teams/{teamId<\d+>}', name: 'admin_events_team_dissolve', methods: ['DELETE'])]
    public function dissolve(int $id, int $teamId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->teams->dissolve($e, $teamId));
    }

    /** Composer une équipe (`{userIds}`, la liste complète) ; un membre déplacé quitte son ancienne équipe. */
    #[Route('/admin/events/{id<\d+>}/teams/{teamId<\d+>}/members', name: 'admin_events_team_compose', methods: ['PUT'])]
    public function compose(int $id, int $teamId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->teams->compose($e, $teamId, self::ids($this->body($request))));
    }

    /** Le tirage au sort ; `short` : les équipes sous le minimum. */
    #[Route('/admin/events/{id<\d+>}/teams/draw', name: 'admin_events_team_draw', methods: ['POST'])]
    public function draw(int $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($id, $user) {
            $e = $this->events->find($id);
            $drawn = $this->teams->draw($e);
            $this->em->refresh($e);

            return $this->view->adminDetail($e, $user) + ['short' => array_map(fn ($t) => $t->getId(), $drawn['short'])];
        });
    }

    /** « Annoncer les équipes » (une fois) : la cloche de chaque membre, puis Discord. */
    #[Route('/admin/events/{id<\d+>}/teams/announce', name: 'admin_events_team_announce', methods: ['POST'])]
    public function announce(int $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->announce->teams($this->teams->announce($e)));
    }

    /** @param callable(CommunityEvent): mixed $action */
    private function act(int $id, User $user, callable $action, int $status = 200): JsonResponse
    {
        return $this->run(function () use ($id, $user, $action) {
            $event = $this->events->find($id);
            $action($event);
            $this->em->refresh($event);

            return $this->view->adminDetail($event, $user);
        }, $status);
    }

    /** @return list<int> */
    private static function ids(array $data): array
    {
        $ids = $data['userIds'] ?? null;
        if (!is_array($ids) || !array_is_list($ids) || array_filter($ids, fn ($id) => !is_int($id)) !== []) {
            throw EventError::invalid('Les membres sont une liste d\'identifiants.');
        }

        return $ids;
    }

    private static function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if ($value !== null && !is_string($value)) {
            throw EventError::invalid(sprintf('%s : un texte est attendu.', $key));
        }

        return $value;
    }
}
