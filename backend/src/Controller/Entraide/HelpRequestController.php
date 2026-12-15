<?php

namespace App\Controller\Entraide;

use App\Entity\User;
use App\Entraide\DirectoryQueries;
use App\Entraide\EntraideError;
use App\Entraide\EntraideMembers;
use App\Entraide\EntraideVocabulary as V;
use App\Entraide\HelpRequestQueries;
use App\Entraide\HelpRequestService;
use App\Entraide\HelpRequestView;
use App\Entraide\MatchNotifications;
use App\Entraide\ParisTime;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Les demandes d'entraide (spec 09, § 5). Lecture : tout membre connecté. Les droits fins
 * (auteur, inscrit, table ronde) sont vérifiés par HelpRequestService ; chaque action renvoie le
 * détail de la demande tel que le lecteur doit le voir.
 */
#[IsGranted('ROLE_USER')]
#[Route('/help-requests')]
class HelpRequestController extends AbstractController
{
    use EntraideJson;

    public function __construct(
        private readonly HelpRequestService $service,
        private readonly HelpRequestQueries $queries,
        private readonly HelpRequestView $view,
        private readonly MatchNotifications $matches,
        private readonly EntraideMembers $members,
        private readonly DirectoryQueries $directory,
    ) {
    }

    /**
     * Le tableau : ?type=DONJON|METIER|QUETE|AUTRE&when=ALL|TODAY|WEEK|ASAP&match=1&q= ;
     * &includeMine=1 garde mes demandes (les sorties du jour de l'accueil, spec 10.1, § 9).
     */
    #[Route('', name: 'help_requests_list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($request, $user) {
            $type = $request->query->get('type');
            $type = is_string($type) && isset(V::TYPES[$type]) ? $type : null;
            $when = $request->query->get('when', 'ALL');
            $when = in_array($when, HelpRequestQueries::WHEN_FILTERS, true) ? $when : 'ALL';
            $search = $request->query->get('q');

            $cards = $this->view->cards($this->queries->board($user, $type, $when, is_string($search) ? mb_substr($search, 0, 80) : null, $request->query->getBoolean('includeMine')), $user);
            if ($request->query->getBoolean('match')) {
                $cards = array_values(array_filter($cards, fn (array $c) => $c['match'] !== null));
            }

            return ['items' => $cards, 'total' => count($cards)];
        });
    }

    #[Route('', name: 'help_requests_create', methods: ['POST'])]
    public function create(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->view->detail($this->service->create($user, $this->body($request)), $user), 201);
    }

    /**
     * L'aperçu de l'assistant, sans rien enregistrer : combien de membres la demande toucherait
     * (et les 3 premiers), et qui est souvent là au créneau choisi.
     */
    #[Route('/preview', name: 'help_requests_preview', methods: ['POST'])]
    public function preview(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($request, $user) {
            $draft = $this->service->draft($user, $this->body($request));
            $preview = $this->matches->preview($draft);
            $cards = $this->members->cards($preview['userIds']);
            $slot = null;
            if ($draft->getStartsAt() !== null) {
                $at = ParisTime::daySlot($draft->getStartsAt());
                $slot = ['day' => $at['day'], 'slot' => $at['slot']] + $this->directory->availableAt($at['day'], $at['slot'], $user);
            }

            return [
                'matching' => $preview['count'],
                'names' => array_values(array_filter(array_map(fn (int $id) => $cards[$id]['pseudo'] ?? null, $preview['userIds']))),
                'slot' => $slot,
            ];
        });
    }

    #[Route('/{id<\d+>}', name: 'help_requests_show', methods: ['GET'])]
    public function show(int $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->view->detail($this->service->find($id), $user));
    }

    #[Route('/{id<\d+>}', name: 'help_requests_update', methods: ['PATCH'])]
    public function update(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->view->detail($this->service->update($id, $user, $this->body($request)), $user));
    }

    #[Route('/{id<\d+>}/close', name: 'help_requests_close', methods: ['POST'])]
    public function close(int $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->view->detail($this->service->close($id, $user), $user));
    }

    #[Route('/{id<\d+>}/join', name: 'help_requests_join', methods: ['POST'])]
    public function join(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($id, $request, $user) {
            $this->service->join($id, $user, $this->body($request));

            return $this->view->detail($this->service->find($id), $user);
        });
    }

    #[Route('/{id<\d+>}/leave', name: 'help_requests_leave', methods: ['POST'])]
    public function leave(int $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($id, $user) {
            $this->service->leave($id, $user);

            return $this->view->detail($this->service->find($id), $user);
        });
    }

    #[Route('/{id<\d+>}/members/{userId<\d+>}/{decision}', name: 'help_requests_decide', requirements: ['decision' => 'accept|refuse|remove'], methods: ['POST'])]
    public function decide(int $id, int $userId, string $decision, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($id, $userId, $decision, $user) {
            $this->service->decide($id, $user, $userId, $decision);

            return $this->view->detail($this->service->find($id), $user);
        });
    }

    #[Route('/{id<\d+>}/invite', name: 'help_requests_invite', methods: ['POST'])]
    public function invite(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($id, $request, $user) {
            $data = $this->body($request);
            if (!is_int($data['userId'] ?? null)) {
                throw EntraideError::invalid('Choisis le membre à inviter.');
            }
            $this->service->invite($id, $user, $data['userId'], $data['message'] ?? null);

            return $this->view->detail($this->service->find($id), $user);
        });
    }

    #[Route('/{id<\d+>}/invitation/{answer}', name: 'help_requests_invitation', requirements: ['answer' => 'accept|decline'], methods: ['POST'])]
    public function invitation(int $id, string $answer, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($id, $answer, $request, $user) {
            $answer === 'accept'
                ? $this->service->acceptInvitation($id, $user, $this->body($request))
                : $this->service->declineInvitation($id, $user);

            return $this->view->detail($this->service->find($id), $user);
        });
    }
}
