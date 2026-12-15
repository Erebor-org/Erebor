<?php

namespace App\Controller\Entraide;

use App\Dofus\DofusAssets;
use App\Entity\Entraide\HelpRequest;
use App\Entity\Referential\DofusAchievement;
use App\Entity\Referential\DofusJob;
use App\Entity\User;
use App\Entraide\DirectoryQueries;
use App\Entraide\EntraideError;
use App\Entraide\EntraideMembers;
use App\Entraide\HelpRequestQueries;
use App\Entraide\HelpRequestService;
use App\Entraide\HelpRequestView;
use App\Entraide\MemberSnapshot;
use App\Member\HelpVocabulary as H;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * L'annuaire d'entraide (M4) et « Je peux aider » (M5), spec 09, § 5 et § 7. Lecture pour tout
 * membre connecté ; seul « Proposer un passage » écrit (une demande à mon nom).
 */
#[IsGranted('ROLE_USER')]
#[Route('/directory')]
class DirectoryController extends AbstractController
{
    use EntraideJson;

    public function __construct(
        private readonly DirectoryQueries $directory,
        private readonly EntraideMembers $members,
        private readonly HelpRequestQueries $queries,
        private readonly HelpRequestView $view,
        private readonly HelpRequestService $service,
        private readonly EntityManagerInterface $em,
        private readonly DofusAssets $assets,
    ) {
    }

    #[Route('/dungeons/popular', name: 'directory_popular', methods: ['GET'])]
    public function popular(): JsonResponse
    {
        return $this->json(['items' => $this->directory->popularDungeons()]);
    }

    /** Les comptes des tuiles et des recherches (M2, M4) : par donjon, succès et métier. */
    #[Route('/counts', name: 'directory_counts', methods: ['GET'])]
    public function counts(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json($this->directory->counts($user));
    }

    #[Route('/dungeons/{id<\d+>}', name: 'directory_dungeon', methods: ['GET'])]
    public function dungeon(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($id, $request, $user) {
            $dungeon = $this->directory->dungeonSummaries([$id])[$id] ?? throw EntraideError::notFound('Donjon introuvable.');
            $when = $this->when($request, DirectoryQueries::WHEN);

            return ['dungeon' => $dungeon, 'when' => $when]
                + $this->directory->dungeon($id, $user, $when)
                + ['openRequest' => $this->openRequest($this->queries->activeForDungeon($id), $user)];
        });
    }

    #[Route('/achievements/{id<\d+>}', name: 'directory_achievement', methods: ['GET'])]
    public function achievement(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($id, $request, $user) {
            $achievement = $this->em->find(DofusAchievement::class, $id) ?? throw EntraideError::notFound('Succès introuvable.');
            $dungeonId = $achievement->getDungeon()->getId();
            $when = $this->when($request, DirectoryQueries::WHEN);

            return [
                'achievement' => ['id' => $id, 'name' => $achievement->getShortName(), 'description' => $achievement->getDescription(), 'points' => $achievement->getPoints(), 'icon' => $this->assets->achievement($achievement->getIconId())],
                'dungeon' => $this->directory->dungeonSummaries([$dungeonId])[$dungeonId] ?? null,
                'when' => $when,
            ]
                + $this->directory->achievement($id, $dungeonId, $user, $when)
                + ['openRequest' => $this->openRequest($this->queries->activeForDungeon($dungeonId, $id), $user)];
        });
    }

    #[Route('/jobs/{id<\d+>}', name: 'directory_job', methods: ['GET'])]
    public function job(int $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($id, $request, $user) {
            $job = $this->em->find(DofusJob::class, $id) ?? throw EntraideError::notFound('Métier introuvable.');
            $minLevel = max(H::LEVEL_MIN, min(H::LEVEL_MAX, $request->query->getInt('minLevel', H::LEVEL_MIN)));
            $when = $this->when($request, DirectoryQueries::WHEN);

            return [
                'job' => ['id' => $id, 'name' => $job->getName(), 'image' => $this->assets->job($job)],
                'minLevel' => $minLevel,
                'when' => $when,
                'items' => $this->directory->job($id, $minLevel, $user, $when),
            ];
        });
    }

    /** Les quatre blocs de M5, et le résumé de ma fiche. */
    #[Route('/can-help', name: 'directory_can_help', methods: ['GET'])]
    public function canHelp(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $when = $this->when($request, ['ANY', 'TONIGHT']);
        $me = $this->members->snapshots([$user->getId()])[$user->getId()] ?? new MemberSnapshot($user->getId());

        $requests = array_values(array_filter($this->view->cards($this->queries->board($user, null, 'ALL', null), $user, $me), fn (array $c) => $c['match'] !== null && $c['status'] === 'OUVERTE'));
        if ($when === 'TONIGHT') {
            $tonight = array_flip($this->directory->availableTonight(array_map(fn (array $c) => $c['author']['userId'] ?? 0, $requests)));
            $requests = array_values(array_filter($requests, fn (array $c) => isset($tonight[$c['author']['userId'] ?? 0])));
        }
        $carry = array_keys(array_filter($me->dungeons, fn ($s) => $s === H::CARRY));
        $blocks = $this->directory->canHelp($user, $me, $when, $this->directory->openDungeonRequests($carry));

        return $this->json(['when' => $when, 'requests' => $requests] + $blocks + ['me' => $this->profileSummary($user, $me)]);
    }

    #[Route('/offer-passage', name: 'directory_offer_passage', methods: ['POST'])]
    public function offerPassage(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run(function () use ($request, $user) {
            $data = $this->body($request);
            if (!is_int($data['dungeonId'] ?? null)) {
                throw EntraideError::invalid('Choisis le donjon.');
            }

            return $this->view->detail($this->service->offerPassage($user, $data['dungeonId'], $data['userIds'] ?? null), $user);
        }, 201);
    }

    /** La demande déjà ouverte à signaler : la plus proche d'un autre membre, sinon la mienne. */
    private function openRequest(array $requests, User $user): ?array
    {
        usort($requests, fn (HelpRequest $a, HelpRequest $b) => (int) $a->isAuthor($user) <=> (int) $b->isAuthor($user));
        if ($requests === []) {
            return null;
        }
        $card = $this->view->cards([$requests[0]], $user)[0];

        return [
            'id' => $card['id'],
            'title' => $card['title'],
            'when' => $card['when'],
            'slots' => $card['slots'],
            'author' => $card['author'] !== null ? ['userId' => $card['author']['userId'], 'characterId' => $card['author']['characterId'], 'pseudo' => $card['author']['pseudo']] : null,
            'isMine' => $requests[0]->isAuthor($user),
        ];
    }

    /** « Ma fiche » en haut de M5 : de quoi dire ce que je propose, et inviter à la compléter. */
    private function profileSummary(User $user, MemberSnapshot $me): array
    {
        $card = $this->members->cards([$user->getId()])[$user->getId()] ?? null;
        $count = fn (string $status) => count(array_filter($me->dungeons, fn ($s) => $s === $status));

        return [
            'carry' => $count(H::CARRY),
            'partant' => $count(H::PARTANT),
            'cherche' => $count(H::CHERCHE),
            'targets' => count($me->targets),
            'jobs' => count($me->jobs),
            'helpOffer' => array_map(fn (string $code) => ['code' => $code, 'label' => H::TAGS['HELP_OFFER'][$code] ?? $code], array_keys($me->helpOffer)),
            'availabilitySummary' => $card['availabilitySummary'] ?? null,
            'hasCharacter' => $card !== null,
        ];
    }

    private function when(Request $request, array $allowed): string
    {
        $when = $request->query->get('when', 'ANY');

        return in_array($when, $allowed, true) ? $when : 'ANY';
    }
}
