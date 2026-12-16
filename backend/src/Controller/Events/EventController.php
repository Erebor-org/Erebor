<?php

namespace App\Controller\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\User;
use App\Events\EventError;
use App\Events\EventHistory;
use App\Events\EventIcs;
use App\Events\EventQueries;
use App\Events\EventSeason;
use App\Events\EventView;
use App\Events\EventVocabulary as V;
use App\Events\PollService;
use App\Events\RegistrationService;
use App\Events\SkinService;
use App\Events\TypePollService;
use App\Media\MediaStore;
use App\Security\Voter\CommunityEventVoter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Les événements vus par les membres (spec 12, § 8). Lecture : tout membre connecté ; écrire
 * (s'inscrire, répondre, déposer, voter, proposer) demande un personnage principal actif, vérifié
 * par les services. Un brouillon n'existe que pour les gestionnaires (404 sinon).
 *
 * Les routes fixes (next, ranking, history, type-polls, ideas) passent avant {slug}, qui exclut aussi
 * les mots réservés.
 */
#[IsGranted('ROLE_USER')]
#[Route('/events')]
class EventController extends AbstractController
{
    use EventJson;

    // Un mot réservé n'est jamais une adresse d'événement : « non suivi d'un caractère d'adresse »
    // plutôt que « $ », qui viserait la fin de tout le chemin (/events/classement/… passerait).
    public const SLUG = '(?!(?:classement|gestion|ranking|next|type-polls|ideas|history)(?![a-z0-9-]))[a-z0-9]+(?:-[a-z0-9]+)*';

    public function __construct(
        private readonly EventQueries $queries,
        private readonly EventView $view,
        private readonly RegistrationService $registrations,
        private readonly PollService $polls,
        private readonly SkinService $skins,
        private readonly TypePollService $typePolls,
        private readonly MediaStore $media,
        private readonly EventIcs $ics,
        private readonly EventHistory $history,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /** ?group=upcoming|live|done&page= ; sans groupe : les trois, les terminés limités aux 3 derniers. */
    #[Route('', name: 'events_list', methods: ['GET'], priority: 10)]
    public function list(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($request, $user) {
            $groups = $this->queries->grouped();
            $counts = array_map('count', $groups);
            $group = $request->query->get('group');
            if (!is_string($group) || !isset($groups[$group])) {
                return [
                    'counts' => $counts,
                    'laurels' => $this->queries->laurels(),
                    V::G_UPCOMING => $this->view->cards($groups[V::G_UPCOMING], $user),
                    V::G_LIVE => $this->view->cards($groups[V::G_LIVE], $user),
                    V::G_DONE => $this->view->cards(array_slice($groups[V::G_DONE], 0, 3), $user),
                ];
            }
            $items = $groups[$group];
            $page = max(1, $request->query->getInt('page', 1));
            $pages = 1;
            if ($group === V::G_DONE) {
                $pages = max(1, (int) ceil(count($items) / EventQueries::DONE_PAGE));
                $items = array_slice($items, ($page - 1) * EventQueries::DONE_PAGE, EventQueries::DONE_PAGE);
            }

            return ['counts' => $counts, 'laurels' => $this->queries->laurels(), 'group' => $group, 'page' => $page, 'pages' => $pages, 'items' => $this->view->cards($items, $user)];
        });
    }

    #[Route('/next', name: 'events_next', methods: ['GET'], priority: 10)]
    public function next(#[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->view->next($this->queries->grouped(), $user) + ['laurels' => $this->queries->laurels()]);
    }

    /** ?season=2026 (par défaut la saison en cours) ou ?season=all. */
    #[Route('/ranking', name: 'events_ranking', methods: ['GET'], priority: 10)]
    public function ranking(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($request, $user) {
            $season = $request->query->get('season');
            if ($season === 'all') {
                return $this->view->ranking(null, $user) + ['laurels' => $this->queries->laurels()];
            }
            $season = is_string($season) && preg_match('/^20\d\d$/', $season) ? (int) $season : EventSeason::of($this->clock->now());

            return $this->view->ranking($season, $user) + ['laurels' => $this->queries->laurels()];
        });
    }

    /**
     * Les événements d'un membre, pour son profil : ?user=ID ou ?character=ID (son personnage
     * principal, comme l'adresse du profil d'un membre), par défaut soi-même. Les résultats et les
     * inscrits sont déjà publics entre membres (fiche, classement).
     */
    #[Route('/history', name: 'events_history', methods: ['GET'], priority: 10)]
    public function history(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($request, $user) {
            $id = $request->query->getInt('user');
            if ($character = $request->query->getInt('character')) {
                $owner = $this->em->getRepository(User::class)->findOneBy(['characterId' => $character]);
                if ($owner === null) {
                    throw EventError::notFound('Membre introuvable.');
                }
                $id = $owner->getId();
            }

            return $this->history->of($id > 0 ? $id : $user->getId());
        });
    }

    #[Route('/type-polls/current', name: 'events_type_poll_current', methods: ['GET'], priority: 10)]
    public function currentTypePoll(#[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => ['poll' => $this->view->typePoll($this->typePolls->latest(), $user)]);
    }

    #[Route('/type-polls/{id<\d+>}/vote', name: 'events_type_poll_vote', methods: ['PUT'], priority: 10)]
    public function voteType(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($id, $request, $user) {
            $this->typePolls->vote($id, $user, $this->body($request)['optionId'] ?? null);

            return ['poll' => $this->view->typePoll($this->typePolls->find($id), $user)];
        });
    }

    #[Route('/ideas', name: 'events_idea', methods: ['POST'], priority: 10)]
    public function idea(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($request, $user) {
            $idea = $this->typePolls->submitIdea($user, $this->body($request)['text'] ?? null);

            return ['id' => $idea->getId(), 'text' => $idea->getText()];
        }, 201);
    }

    #[Route('/{slug}.ics', name: 'events_ics', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function ics(string $slug): Response
    {
        try {
            $event = $this->event($slug);
            $response = new Response($this->ics->render($event), 200, ['Content-Type' => 'text/calendar; charset=utf-8']);
            $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $this->ics->filename($event)));

            return $response;
        } catch (EventError $e) {
            return $this->json($e->toArray(), $e->status());
        }
    }

    #[Route('/{slug}', name: 'events_show', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function show(string $slug, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->view->detail($this->event($slug), $user, $this->canManage()) + ['laurels' => $this->queries->laurels()]);
    }

    #[Route('/{slug}/registration', name: 'events_register', requirements: ['slug' => self::SLUG], methods: ['POST'])]
    public function register(string $slug, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $request, $user) {
            $event = $this->event($slug);
            $this->registrations->register($event, $user, $this->prospection($request));

            return $this->view->detail($event, $user, $this->canManage());
        }, 201);
    }

    #[Route('/{slug}/registration', name: 'events_registration_update', requirements: ['slug' => self::SLUG], methods: ['PATCH'])]
    public function updateRegistration(string $slug, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $request, $user) {
            $event = $this->event($slug);
            $this->registrations->updateProspection($event, $user, $this->prospection($request));

            return $this->view->detail($event, $user, $this->canManage());
        });
    }

    #[Route('/{slug}/registration', name: 'events_withdraw', requirements: ['slug' => self::SLUG], methods: ['DELETE'])]
    public function withdraw(string $slug, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $user) {
            $event = $this->event($slug);
            $this->registrations->withdraw($event, $user);

            return $this->view->detail($event, $user, $this->canManage());
        });
    }

    #[Route('/{slug}/poll/{slotId<\d+>}', name: 'events_poll_answer', requirements: ['slug' => self::SLUG], methods: ['PUT'])]
    public function answer(string $slug, int $slotId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $slotId, $request, $user) {
            $event = $this->event($slug);
            $this->polls->answer($event, $user, $slotId, $this->body($request)['answer'] ?? null);

            return $this->view->detail($event, $user, $this->canManage());
        });
    }

    #[Route('/{slug}/skins', name: 'events_skins', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function skins(string $slug, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(fn () => $this->view->skins($this->skinEvent($slug), $user));
    }

    /** Déposer ou remplacer mon skin (multipart : `image`, `title`). */
    #[Route('/{slug}/skins', name: 'events_skin_submit', requirements: ['slug' => self::SLUG], methods: ['POST'])]
    public function submitSkin(string $slug, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $request, $user) {
            $event = $this->skinEvent($slug);
            // Contrôles du concours d'abord : on ne traite pas une image pour rien.
            $this->registrations->assertCanEnrol($event, $user);
            $title = $request->request->get('title');
            $this->skins->submit($event, $user, $this->media->ingest($this->uploadedImage($request), $user), is_string($title) ? $title : null);

            return $this->view->skins($event, $user);
        }, 201);
    }

    #[Route('/{slug}/skins/mine', name: 'events_skin_withdraw', requirements: ['slug' => self::SLUG], methods: ['DELETE'])]
    public function withdrawSkin(string $slug, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $user) {
            $event = $this->skinEvent($slug);
            $this->skins->withdraw($event, $user);

            return $this->view->skins($event, $user);
        });
    }

    #[Route('/{slug}/skins/{entryId<\d+>}/vote', name: 'events_skin_vote', requirements: ['slug' => self::SLUG], methods: ['PUT'])]
    public function vote(string $slug, int $entryId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $entryId, $user) {
            $event = $this->skinEvent($slug);
            $this->skins->vote($event, $user, $entryId);

            return $this->view->skins($event, $user);
        });
    }

    #[Route('/{slug}/skins/{entryId<\d+>}/vote', name: 'events_skin_unvote', requirements: ['slug' => self::SLUG], methods: ['DELETE'])]
    public function unvote(string $slug, int $entryId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($slug, $entryId, $user) {
            $event = $this->skinEvent($slug);
            $this->skins->unvote($event, $user, $entryId);

            return $this->view->skins($event, $user);
        });
    }

    #[Route('/{slug}/draws', name: 'events_draws', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    public function draws(string $slug): JsonResponse
    {
        return $this->run(function () use ($slug) {
            $event = $this->event($slug);
            if (!$event->isLoto()) {
                throw EventError::notFound('Cet événement n\'est pas un loto.');
            }

            return $this->view->draws($event);
        });
    }

    private function event(string $slug): CommunityEvent
    {
        return $this->queries->bySlug($slug, $this->canManage());
    }

    private function skinEvent(string $slug): CommunityEvent
    {
        $event = $this->event($slug);
        if (!$event->isSkin()) {
            throw EventError::notFound('Cet événement n\'est pas un concours de skin.');
        }

        return $event;
    }

    private function canManage(): bool
    {
        return $this->isGranted(CommunityEventVoter::MANAGE);
    }

    private function prospection(Request $request): ?int
    {
        $value = $this->body($request)['prospection'] ?? null;
        if ($value !== null && !is_int($value)) {
            throw EventError::invalid('La prospection est un nombre entier.');
        }

        return $value;
    }
}
