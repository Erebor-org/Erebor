<?php

namespace App\Controller;

use App\Validation\MemberFields;

use App\Entity\Blacklist;
use App\Entity\BlacklistCharacter;
use App\Repository\BlacklistRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Service\NotificationService;
use App\Entity\User;
use App\Notification\DisplayNames;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class BlacklistController extends AbstractController
{

    private NotificationService $notificationService;

    /** Nom affiché par compte, pour ne pas relire le même personnage à chaque entrée. @var array<int, string> */
    private array $names = [];

    public function __construct(NotificationService $notificationService, private readonly DisplayNames $displayNames)
    {
        $this->notificationService = $notificationService;
    }

    /** Pseudo du personnage lié au compte qui a inscrit l'entrée, à défaut son nom de compte. */
    private function authorName(?User $user): ?string
    {
        if (!$user) {
            return null;
        }

        return $this->names[$user->getId()] ??= $this->displayNames->of($user);
    }

    private function formatBlacklist(Blacklist $blacklist): array
    {
        return [
            'id' => $blacklist->getId(),
            'pseudo' => $blacklist->getPseudo(),
            'ankamaPseudo' => $blacklist->getAnkamaPseudo(),
            'reason' => $blacklist->getReason(),
            'createdBy' => $this->authorName($blacklist->getCreatedBy()),
            'createdAt' => $blacklist->getCreatedAt()?->format(\DateTimeInterface::ATOM),
            'associatedCharacters' => array_map(
                fn (BlacklistCharacter $c) => [
                    'id' => $c->getId(),
                    'pseudo' => $c->getPseudo(),
                    'ankamaPseudo' => $c->getAnkamaPseudo(),
                ],
                $blacklist->getAssociatedCharacters()->toArray()
            ),
        ];
    }

    #[Route('/blacklist', name: 'blacklist_get', methods: ['GET'])]
    public function getBlacklist(BlacklistRepository $blacklistRepository): JsonResponse
    {
        $blacklists = $blacklistRepository->findAllWithCharacters();

        return $this->json(array_map(fn (Blacklist $b) => $this->formatBlacklist($b), $blacklists));
    }

    #[Route('/blacklist', name: 'blacklist_create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager, #[CurrentUser] ?User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['message' => 'Corps de requête JSON invalide.'], Response::HTTP_BAD_REQUEST);
        }

        // Valeurs nettoyées (trim) : « Foo » stocké avec des espaces ne bloquerait jamais « Foo ».
        $pseudo = MemberFields::text($data['pseudo'] ?? null);
        $ankamaPseudo = MemberFields::text($data['ankamaPseudo'] ?? null);
        $reason = self::reason($data['reason'] ?? null);
        if ($pseudo === null || $ankamaPseudo === null || $reason === null) {
            return $this->json(['message' => 'pseudo, ankamaPseudo et reason sont requis'], Response::HTTP_BAD_REQUEST);
        }

        $blacklist = new Blacklist();
        $blacklist->setPseudo($pseudo);
        $blacklist->setAnkamaPseudo($ankamaPseudo);
        $blacklist->setReason($reason);
        $blacklist->setCreatedBy($user);
        $blacklist->setCreatedAt(new \DateTimeImmutable());

        $associatedList = is_array($data['associatedCharacters'] ?? null) ? $data['associatedCharacters'] : [];
        foreach ($associatedList as $associated) {
            $associatedPseudo = MemberFields::text(is_array($associated) ? ($associated['pseudo'] ?? null) : null);
            if ($associatedPseudo === null) {
                continue;
            }
            $character = new BlacklistCharacter();
            $character->setPseudo($associatedPseudo);
            $character->setAnkamaPseudo(MemberFields::text($associated['ankamaPseudo'] ?? null));
            $blacklist->addAssociatedCharacter($character);
        }

        $entityManager->persist($blacklist);
        $entityManager->flush();
        $this->notificationService->notify('blacklist_added', [
            'blacklist' => $blacklist,
            'by' => $this->authorName($user),
        ]);

        return $this->json($this->formatBlacklist($blacklist), Response::HTTP_CREATED);
    }

    #[Route('/blacklist/{id}', name: 'blacklist_update', methods: ['PUT'])]
    public function update(int $id, Request $request, BlacklistRepository $blacklistRepository, EntityManagerInterface $entityManager): JsonResponse
    {
        $blacklist = $blacklistRepository->find($id);

        if (!$blacklist) {
            return $this->json(['message' => 'Blacklist entry not found'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['message' => 'Corps de requête JSON invalide.'], Response::HTTP_BAD_REQUEST);
        }

        if ($pseudo = MemberFields::text($data['pseudo'] ?? null)) {
            $blacklist->setPseudo($pseudo);
        }
        if ($ankamaPseudo = MemberFields::text($data['ankamaPseudo'] ?? null)) {
            $blacklist->setAnkamaPseudo($ankamaPseudo);
        }
        if ($reason = self::reason($data['reason'] ?? null)) {
            $blacklist->setReason($reason);
        }

        $entityManager->flush();

        return $this->json($this->formatBlacklist($blacklist));
    }

    #[Route('/blacklist/{id}', name: 'blacklist_delete', methods: ['DELETE'])]
    public function delete(int $id, BlacklistRepository $blacklistRepository, EntityManagerInterface $entityManager): JsonResponse
    {
        $blacklist = $blacklistRepository->find($id);

        if (!$blacklist) {
            return $this->json(['message' => 'Blacklist entry not found'], Response::HTTP_NOT_FOUND);
        }

        $entityManager->remove($blacklist);
        $entityManager->flush();

        return $this->json(['message' => 'Blacklist entry deleted']);
    }

    #[Route('/blacklist/{id<\d+>}', name: 'blacklist_show', methods: ['GET'])]
    public function show(int $id, BlacklistRepository $blacklistRepository): JsonResponse
    {
        $blacklist = $blacklistRepository->find($id);

        if (!$blacklist) {
            return $this->json(['message' => 'Blacklist entry not found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json($this->formatBlacklist($blacklist));
    }

    #[Route('/blacklist/{id}/characters', name: 'blacklist_character_create', methods: ['POST'])]
    public function addAssociatedCharacter(int $id, Request $request, BlacklistRepository $blacklistRepository, EntityManagerInterface $entityManager): JsonResponse
    {
        $blacklist = $blacklistRepository->find($id);

        if (!$blacklist) {
            return $this->json(['message' => 'Blacklist entry not found'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        $pseudo = MemberFields::text(is_array($data) ? ($data['pseudo'] ?? null) : null);
        if ($pseudo === null) {
            return $this->json(['message' => 'pseudo est requis'], Response::HTTP_BAD_REQUEST);
        }

        $character = new BlacklistCharacter();
        $character->setPseudo($pseudo);
        $character->setAnkamaPseudo(MemberFields::text($data['ankamaPseudo'] ?? null));
        $blacklist->addAssociatedCharacter($character);

        $entityManager->persist($character);
        $entityManager->flush();

        return $this->json($this->formatBlacklist($blacklist), Response::HTTP_CREATED);
    }

    #[Route('/blacklist/{id}/characters/{characterId}', name: 'blacklist_character_delete', methods: ['DELETE'])]
    public function removeAssociatedCharacter(int $id, int $characterId, BlacklistRepository $blacklistRepository, EntityManagerInterface $entityManager): JsonResponse
    {
        $blacklist = $blacklistRepository->find($id);

        if (!$blacklist) {
            return $this->json(['message' => 'Blacklist entry not found'], Response::HTTP_NOT_FOUND);
        }

        $character = null;
        foreach ($blacklist->getAssociatedCharacters() as $candidate) {
            if ($candidate->getId() === $characterId) {
                $character = $candidate;
                break;
            }
        }

        if (!$character) {
            return $this->json(['message' => 'Associated character not found'], Response::HTTP_NOT_FOUND);
        }

        $blacklist->removeAssociatedCharacter($character);
        $entityManager->remove($character);
        $entityManager->flush();

        return $this->json($this->formatBlacklist($blacklist));
    }

    private static function reason(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
