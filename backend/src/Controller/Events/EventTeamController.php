<?php

namespace App\Controller\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\User;
use App\Events\EventError;
use App\Events\EventQueries;
use App\Events\EventView;
use App\Events\TeamService;
use App\Events\TeamView;
use App\Security\Voter\CommunityEventVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Les équipes vues par les membres (lot 12.1, spec 12.1 § 8). Tout membre connecté ; les droits
 * du capitaine et de l'invité sont vérifiés par TeamService (403 ou 404), jamais par le front.
 * Chaque écriture renvoie la fiche de l'événement, à jour.
 */
#[IsGranted('ROLE_USER')]
#[Route('/events')]
class EventTeamController extends AbstractController
{
    use EventJson;

    private const SLUG = EventController::SLUG;

    public function __construct(
        private readonly EventQueries $queries,
        private readonly EventView $view,
        private readonly TeamService $teams,
        private readonly TeamView $teamView,
    ) {
    }

    /** Créer mon équipe (`{name?, prospection?}`) et m'inscrire. */
    #[Route('/{slug}/teams', name: 'events_team_create', requirements: ['slug' => self::SLUG], methods: ['POST'])]
    public function create(string $slug, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($slug, $user, function (CommunityEvent $e) use ($request, $user) {
            $data = $this->body($request);
            $this->teams->create($e, $user, self::text($data, 'name'), self::prospection($data));
        }, 201);
    }

    /** Le capitaine : `{name?, open?}`. */
    #[Route('/{slug}/teams/{teamId<\d+>}', name: 'events_team_update', requirements: ['slug' => self::SLUG], methods: ['PATCH'])]
    public function update(string $slug, int $teamId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($slug, $user, fn (CommunityEvent $e) => $this->teams->update($e, $teamId, $user, array_intersect_key($this->body($request), ['name' => true, 'open' => true])));
    }

    /** Rejoindre une équipe ouverte (`{prospection?}`). */
    #[Route('/{slug}/teams/{teamId<\d+>}/join', name: 'events_team_join', requirements: ['slug' => self::SLUG], methods: ['POST'])]
    public function join(string $slug, int $teamId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($slug, $user, fn (CommunityEvent $e) => $this->teams->join($e, $teamId, $user, self::prospection($this->body($request))));
    }

    /** Le capitaine : les membres qu'il peut inviter (`?q=`). */
    #[Route('/{slug}/teams/invitable', name: 'events_team_invitable', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function invitable(string $slug, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => ['items' => $this->teamView->invitable($this->event($slug), $user, $request->query->getString('q'))]);
    }

    /** Le capitaine invite (`{userId}`). */
    #[Route('/{slug}/teams/{teamId<\d+>}/invites', name: 'events_team_invite', requirements: ['slug' => self::SLUG], methods: ['POST'])]
    public function invite(string $slug, int $teamId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($slug, $user, function (CommunityEvent $e) use ($teamId, $request, $user) {
            $userId = $this->body($request)['userId'] ?? null;
            if (!is_int($userId)) {
                throw EventError::invalid('Choisis le membre à inviter.');
            }
            $this->teams->invite($e, $teamId, $user, $userId);
        }, 201);
    }

    /** Le capitaine annule une invitation. */
    #[Route('/{slug}/teams/{teamId<\d+>}/invites/{inviteId<\d+>}', name: 'events_team_invite_cancel', requirements: ['slug' => self::SLUG], methods: ['DELETE'])]
    public function cancelInvite(string $slug, int $teamId, int $inviteId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($slug, $user, fn (CommunityEvent $e) => $this->teams->cancelInvite($e, $teamId, $user, $inviteId));
    }

    /** L'invité accepte (`{prospection?}`). */
    #[Route('/{slug}/invites/{inviteId<\d+>}/accept', name: 'events_team_invite_accept', requirements: ['slug' => self::SLUG], methods: ['POST'])]
    public function accept(string $slug, int $inviteId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($slug, $user, fn (CommunityEvent $e) => $this->teams->accept($e, $inviteId, $user, self::prospection($this->body($request))));
    }

    /** L'invité refuse. */
    #[Route('/{slug}/invites/{inviteId<\d+>}/refuse', name: 'events_team_invite_refuse', requirements: ['slug' => self::SLUG], methods: ['POST'])]
    public function refuse(string $slug, int $inviteId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($slug, $user, fn (CommunityEvent $e) => $this->teams->refuse($e, $inviteId, $user));
    }

    /** Le capitaine passe le rôle (`{userId}`). */
    #[Route('/{slug}/teams/{teamId<\d+>}/captain', name: 'events_team_captain', requirements: ['slug' => self::SLUG], methods: ['PUT'])]
    public function captain(string $slug, int $teamId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($slug, $user, function (CommunityEvent $e) use ($teamId, $request, $user) {
            $userId = $this->body($request)['userId'] ?? null;
            if (!is_int($userId)) {
                throw EventError::invalid('Choisis le nouveau capitaine.');
            }
            $this->teams->passCaptain($e, $teamId, $user, $userId);
        });
    }

    /** Le capitaine retire un membre ; soi-même : quitter l'équipe (= se désinscrire). */
    #[Route('/{slug}/teams/{teamId<\d+>}/members/{userId<\d+>}', name: 'events_team_member_remove', requirements: ['slug' => self::SLUG], methods: ['DELETE'])]
    public function removeMember(string $slug, int $teamId, int $userId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($slug, $user, function (CommunityEvent $e) use ($teamId, $userId, $user) {
            if ($userId === $user->getId()) {
                $team = $this->teamOf($e, $user);
                if ($team !== $teamId) {
                    throw EventError::notFound('Tu n\'es pas dans cette équipe.');
                }
                $this->teams->leave($e, $user);

                return;
            }
            $this->teams->removeMember($e, $teamId, $user, $userId);
        });
    }

    /** @param callable(CommunityEvent): mixed $action */
    private function act(string $slug, User $user, callable $action, int $status = 200): JsonResponse
    {
        return $this->run(function () use ($slug, $user, $action) {
            $event = $this->event($slug);
            $action($event);

            return $this->view->detail($this->event($slug), $user, $this->canManage());
        }, $status);
    }

    private function event(string $slug): CommunityEvent
    {
        return $this->queries->bySlug($slug, $this->canManage());
    }

    private function teamOf(CommunityEvent $e, User $user): ?int
    {
        foreach ($this->teamView->list($e, $user, false) as $team) {
            if ($team['mine']) {
                return $team['id'];
            }
        }

        return null;
    }

    private function canManage(): bool
    {
        return $this->isGranted(CommunityEventVoter::MANAGE);
    }

    private static function prospection(array $data): ?int
    {
        $value = $data['prospection'] ?? null;
        if ($value !== null && !is_int($value)) {
            throw EventError::invalid('La prospection est un nombre entier.');
        }

        return $value;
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
