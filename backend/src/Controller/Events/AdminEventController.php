<?php

namespace App\Controller\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\User;
use App\Events\EventAnnouncements;
use App\Events\EventError;
use App\Events\EventIllustrations;
use App\Events\EventPeople;
use App\Events\EventQueries;
use App\Events\EventService;
use App\Events\EventView;
use App\Events\LotoService;
use App\Events\PotItems;
use App\Events\PotService;
use App\Events\RegistrationService;
use App\Events\ResultsService;
use App\Events\SkinService;
use App\Events\TeamService;
use App\Events\TypePollService;
use App\Media\MediaStore;
use App\Media\MediaUrls;
use App\Security\Voter\CommunityEventVoter;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * La gestion des événements (spec 12, § 8) : réservée à EVENT_MANAGE (animateur, ou à partir de
 * ROLE_SUPER_ADMIN ; un ROLE_ADMIN seul ne peut pas). Chaque action renvoie l'événement tel que
 * la page de gestion l'affiche.
 */
#[IsGranted(CommunityEventVoter::MANAGE)]
class AdminEventController extends AbstractController
{
    use EventJson;

    public function __construct(
        private readonly EventService $events,
        private readonly EventAnnouncements $announce,
        private readonly EventQueries $queries,
        private readonly EventView $view,
        private readonly RegistrationService $registrations,
        private readonly PotService $pot,
        private readonly PotItems $potItems,
        private readonly ResultsService $results,
        private readonly SkinService $skins,
        private readonly LotoService $loto,
        private readonly TypePollService $typePolls,
        private readonly EventIllustrations $illustrations,
        private readonly EventPeople $people,
        private readonly MediaStore $media,
        private readonly MediaUrls $mediaUrls,
        private readonly EntityManagerInterface $em,
        private readonly Connection $db,
        private readonly TeamService $teams,
    ) {
    }

    #[Route('/admin/events', name: 'admin_events_list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => [
            'items' => $this->view->adminList($this->queries->all(), $user),
            'ideasUnseen' => (int) $this->db->fetchOne('SELECT count(*) FROM community_event_idea WHERE seen_at IS NULL'),
            'typePoll' => $this->view->typePoll($this->typePolls->latest(), $user),
        ]);
    }

    #[Route('/admin/events', name: 'admin_events_create', methods: ['POST'])]
    public function create(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->view->adminDetail($this->events->create($this->body($request), $user), $user), 201);
    }

    /** Les membres actifs (principal non archivé), pour inscrire quelqu'un ou choisir l'animateur affiché. */
    #[Route('/admin/events/members', name: 'admin_events_members', methods: ['GET'])]
    public function members(): JsonResponse
    {
        return $this->run(function () {
            $ids = array_map('intval', $this->db->fetchFirstColumn('SELECT u.id FROM "user" u JOIN characters c ON c.id = u.character_id WHERE c.is_archived = false'));
            $mains = $this->people->mains($ids);
            $items = array_values(array_map(fn (int $id) => EventPeople::person($id, $mains[$id]), array_keys($mains)));
            usort($items, fn ($a, $b) => strcasecmp($a['pseudo'], $b['pseudo']));

            return ['items' => $items];
        });
    }

    #[Route('/admin/events/illustrations', name: 'admin_events_illustrations', methods: ['GET'])]
    public function illustrations(): JsonResponse
    {
        return $this->run(fn () => ['items' => $this->illustrations->library()]);
    }

    /** Envoyer une image (multipart : `image`) : vérifiée, réencodée, puis utilisable comme illustration. */
    #[Route('/admin/media', name: 'admin_media_upload', methods: ['POST'])]
    public function upload(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($request, $user) {
            $media = $this->media->ingest($this->uploadedImage($request), $user);

            return [
                'illustration' => 'media:' . $media->getHash(),
                'url' => $this->mediaUrls->full($media->getHash()),
                'thumbUrl' => $this->mediaUrls->thumb($media->getHash()),
                'width' => $media->getWidth(),
                'height' => $media->getHeight(),
            ];
        }, 201);
    }

    #[Route('/admin/events/type-poll', name: 'admin_events_type_poll_create', methods: ['POST'])]
    public function createTypePoll(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => ['poll' => $this->view->typePoll($this->typePolls->create($this->body($request), $user), $user)], 201);
    }

    #[Route('/admin/events/type-polls/{id<\d+>}', name: 'admin_events_type_poll_update', methods: ['PUT'])]
    public function updateTypePoll(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => ['poll' => $this->view->typePoll($this->typePolls->update($id, $this->body($request)), $user)]);
    }

    #[Route('/admin/events/ideas', name: 'admin_events_ideas', methods: ['GET'])]
    public function ideas(): JsonResponse
    {
        return $this->run(function () {
            $ideas = $this->typePolls->ideas();
            $mains = $this->people->mains(array_map(fn ($i) => $i->getUser()->getId(), $ideas));

            return ['items' => array_map(fn ($i) => [
                'id' => $i->getId(),
                'text' => $i->getText(),
                'author' => EventPeople::person($i->getUser()->getId(), $mains[$i->getUser()->getId()] ?? null),
                'createdAt' => EventView::iso($i->getCreatedAt()),
                'seen' => $i->getSeenAt() !== null,
            ], $ideas)];
        });
    }

    #[Route('/admin/events/ideas/seen', name: 'admin_events_ideas_seen', methods: ['POST'])]
    public function ideasSeen(): JsonResponse
    {
        return $this->run(fn () => ['marked' => $this->typePolls->markIdeasSeen()]);
    }

    #[Route('/admin/events/{id<\d+>}', name: 'admin_events_show', methods: ['GET'])]
    public function show(int $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->view->adminDetail($this->events->find($id), $user));
    }

    #[Route('/admin/events/{id<\d+>}', name: 'admin_events_update', methods: ['PUT'])]
    public function update(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->events->update($e, $this->body($request)));
    }

    #[Route('/admin/events/{id<\d+>}', name: 'admin_events_delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        return $this->run(function () use ($id) {
            $this->events->delete($this->events->find($id));

            return ['deleted' => true];
        });
    }

    #[Route('/admin/events/{id<\d+>}/publish', name: 'admin_events_publish', methods: ['POST'])]
    public function publish(int $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->announce->published($this->events->publish($e), $user));
    }

    #[Route('/admin/events/{id<\d+>}/cancel', name: 'admin_events_cancel', methods: ['POST'])]
    public function cancel(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->announce->cancelled($this->events->cancel($e, self::text($this->body($request), 'reason')), $user));
    }

    #[Route('/admin/events/{id<\d+>}/open-poll', name: 'admin_events_open_poll', methods: ['POST'])]
    public function openPoll(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->announce->pollOpened($this->events->openPoll($e, $this->body($request)['pollClosesAt'] ?? null)));
    }

    #[Route('/admin/events/{id<\d+>}/poll-slots', name: 'admin_events_slot_add', methods: ['POST'])]
    public function addSlot(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->events->addSlot($e, $this->body($request)['startsAt'] ?? null), 201);
    }

    #[Route('/admin/events/{id<\d+>}/poll-slots/{slotId<\d+>}', name: 'admin_events_slot_move', methods: ['PUT'])]
    public function moveSlot(int $id, int $slotId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->events->moveSlot($e, $slotId, $this->body($request)['startsAt'] ?? null));
    }

    #[Route('/admin/events/{id<\d+>}/poll-slots/{slotId<\d+>}', name: 'admin_events_slot_remove', methods: ['DELETE'])]
    public function removeSlot(int $id, int $slotId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->events->removeSlot($e, $slotId));
    }

    /** Relancer le sondage de date sur Discord. */
    #[Route('/admin/events/{id<\d+>}/poll/remind', name: 'admin_events_poll_remind', methods: ['POST'])]
    public function remindPoll(int $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->announce->pollReminder($e));
    }

    #[Route('/admin/events/{id<\d+>}/poll/choose/{slotId<\d+>}', name: 'admin_events_slot_choose', methods: ['POST'])]
    public function chooseSlot(int $id, int $slotId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->announce->published($this->events->chooseSlot($e, $slotId, $this->body($request)), $user, true));
    }

    #[Route('/admin/events/{id<\d+>}/reopen', name: 'admin_events_reopen', methods: ['POST'])]
    public function reopen(int $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->results->reopen($e));
    }

    #[Route('/admin/events/{id<\d+>}/registrations', name: 'admin_events_register', methods: ['POST'])]
    public function register(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, function (CommunityEvent $e) use ($request) {
            $data = $this->body($request);
            $prospection = $data['prospection'] ?? null;
            if ($prospection !== null && !is_int($prospection)) {
                throw EventError::invalid('La prospection est un nombre entier.');
            }
            if ($e->isFreeTeams()) {
                // Équipes libres (lot 12.1, réponse 8) : dans l'équipe que le membre veut (`teamId`),
                // ou une nouvelle dont il est capitaine (`teamId` absent, `teamName` facultatif).
                $teamId = $data['teamId'] ?? null;
                if ($teamId !== null && !is_int($teamId)) {
                    throw EventError::invalid('Choisis l\'équipe.');
                }
                $this->teams->adminRegister($e, $this->member($data['userId'] ?? null), $teamId, $prospection, self::text($data, 'teamName'));

                return;
            }
            $this->registrations->adminRegister($e, $this->member($data['userId'] ?? null), $prospection);
        }, 201);
    }

    #[Route('/admin/events/{id<\d+>}/registrations/{userId<\d+>}', name: 'admin_events_unregister', methods: ['DELETE'])]
    public function unregister(int $id, int $userId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->registrations->adminRemove($e, $this->member($userId)));
    }

    #[Route('/admin/events/{id<\d+>}/registrations/{userId<\d+>}/present', name: 'admin_events_present', methods: ['PUT'])]
    public function present(int $id, int $userId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, function (CommunityEvent $e) use ($request, $userId) {
            $present = $this->body($request)['present'] ?? null;
            if ($present !== null && !is_bool($present)) {
                throw EventError::invalid('Présent : vrai, faux ou vide.');
            }
            $this->registrations->setPresent($e, $this->member($userId), $present);
        });
    }

    /** La cagnotte (décision du 16 décembre 2026) : le montant et les objets, saisis par l'animateur. */
    #[Route('/admin/events/{id<\d+>}/pot', name: 'admin_events_pot', methods: ['PUT'])]
    public function pot(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, function (CommunityEvent $e) use ($request, $user) {
            $data = $this->body($request);
            if (!is_int($data['kamas'] ?? null)) {
                throw EventError::invalid('Le montant de la cagnotte est un nombre de kamas.');
            }
            $list = array_key_exists('itemList', $data) ? $this->potItems->clean($data['itemList']) : null;
            $this->pot->update($e, $data['kamas'], self::text($data, 'items'), self::text($data, 'note'), $user, $list);
        });
    }

    /** Les objets du jeu pour la cagnotte : `?q=coiffe bou`, avec icône et type. */
    #[Route('/admin/events/items', name: 'admin_events_items', methods: ['GET'])]
    public function items(Request $request): JsonResponse
    {
        return $this->run(fn () => ['items' => $this->potItems->search((string) $request->query->get('q', ''))]);
    }

    /** La répartition : `{prizes: [{place, percent}]}` (liste complète ; vide = par défaut). */
    #[Route('/admin/events/{id<\d+>}/prizes', name: 'admin_events_prizes', methods: ['PUT'])]
    public function prizes(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, function (CommunityEvent $e) use ($request) {
            $list = $this->body($request)['prizes'] ?? null;
            if (!is_array($list)) {
                throw EventError::invalid('La répartition est une liste.');
            }
            $prizes = [];
            foreach ($list as $row) {
                if (!is_array($row) || !is_int($row['place'] ?? null) || isset($prizes[$row['place']])) {
                    throw EventError::invalid('Une place par ligne, sans doublon.');
                }
                $prizes[$row['place']] = $row['percent'] ?? null;
            }
            $this->pot->setPrizes($e, $prizes);
        });
    }

    /**
     * Le classement : `{results: [{userId, place, kamasWon, itemsWon, note}]}` (liste complète) ;
     * par équipes (lot 12.1) : `[{teamId, place, kamasWon (de l'équipe), itemsWon, note}]`.
     */
    #[Route('/admin/events/{id<\d+>}/results', name: 'admin_events_results', methods: ['PUT'])]
    public function results(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, function (CommunityEvent $e) use ($request) {
            $rows = $this->body($request)['results'] ?? null;
            if (!is_array($rows) || !array_is_list($rows) || array_filter($rows, fn ($r) => !is_array($r)) !== []) {
                throw EventError::invalid('Le classement est une liste.');
            }
            $this->results->save($e, $rows);
        });
    }

    #[Route('/admin/events/{id<\d+>}/results/{userId<\d+>}/delivered', name: 'admin_events_delivered', methods: ['PUT'])]
    public function delivered(int $id, int $userId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->results->setDelivered($e, $userId, ($this->body($request)['delivered'] ?? false) === true, $user));
    }

    #[Route('/admin/events/{id<\d+>}/close', name: 'admin_events_close', methods: ['POST'])]
    public function close(int $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, fn (CommunityEvent $e) => $this->announce->closed($e, $this->results->close($e), $user));
    }

    #[Route('/admin/events/{id<\d+>}/skins/{entryId<\d+>}', name: 'admin_events_skin_judge', methods: ['PUT'])]
    public function judge(int $id, int $entryId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, function (CommunityEvent $e) use ($entryId, $request) {
            $data = $this->body($request);
            $penalty = $data['penaltyVotes'] ?? 0;
            if (!is_int($penalty)) {
                throw EventError::invalid('La pénalité est un nombre de votes.');
            }
            $this->skins->judge($e, $entryId, $penalty, self::text($data, 'penaltyReason'), ($data['disqualified'] ?? false) === true);
        });
    }

    #[Route('/admin/events/{id<\d+>}/loto/range', name: 'admin_events_loto_range', methods: ['PUT'])]
    public function lotoRange(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->act($id, $user, function (CommunityEvent $e) use ($request) {
            $data = $this->body($request);
            $min = $data['min'] ?? null;
            $max = $data['max'] ?? null;
            if (($min !== null && !is_int($min)) || ($max !== null && !is_int($max))) {
                throw EventError::invalid('Les bornes sont des nombres entiers.');
            }
            $this->loto->setRange($e, $min, $max);
        });
    }

    /** L'animateur saisit le numéro sorti de la roue (décision du 16 décembre 2026). */
    #[Route('/admin/events/{id<\d+>}/draws', name: 'admin_events_draw', methods: ['POST'])]
    public function draw(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($id, $request, $user) {
            $event = $this->events->find($id);
            $number = $this->body($request)['number'] ?? null;
            if (!is_int($number)) {
                throw EventError::invalid('Saisis le numéro sorti de la roue.');
            }
            $this->loto->record($event, $number, $user);
            $this->em->refresh($event);

            return $this->view->draws($event);
        }, 201);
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

    private function member(mixed $userId): User
    {
        $member = is_int($userId) ? $this->em->find(User::class, $userId) : null;

        return $member ?? throw EventError::notFound('Membre introuvable.');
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
