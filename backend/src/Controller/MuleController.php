<?php

namespace App\Controller;

use App\Entity\Mule;
use App\Entity\Characters;
use App\Repository\MuleRepository;
use App\Repository\CharactersRepository;
use App\Repository\BlacklistRepository;
use App\Entity\User;
use App\Validation\MemberFields;
use App\Registre\PseudoRegistry;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use App\Service\NotificationService;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use App\Notification\DisplayNames;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class MuleController extends AbstractController
{

    private NotificationService $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    /** Enroleur et plus, ou le propriétaire du personnage principal (page profil). */
    private function canEditMule(Mule $mule): bool
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            return true;
        }
        $user = $this->getUser();

        return $user instanceof User
            && $user->getCharacterId() !== null
            && $user->getCharacterId() === $mule->getMainCharacter()?->getId();
    }

    #[Route('/mules', name: 'mules_list', methods: ['GET'])]
    public function getMules(MuleRepository $repository): JsonResponse
    {
        $mules = $repository->findAllWithMainCharacter();

        $formattedMules = array_map(function ($mule) {
            $mainCharacter = $mule->getMainCharacter();
            return [
                'id' => $mule->getId(),
                'mainCharacter' => [
                    'id' => $mainCharacter->getId(),
                    'pseudo' => $mainCharacter->getPseudo(),
                    'ankamaPseudo' => $mainCharacter->getAnkamaPseudo(),
                    'class' => $mainCharacter->getClass(),
                    'sex' => $mainCharacter->getDisplaySex(),
                    'isArchived' => $mainCharacter->isArchived(),
                ],
                'pseudo' => $mule->getPseudo(),
                'ankamaPseudo' => $mule->getAnkamaPseudo(),
                'class' => $mule->getClass(),
                'sex' => $mule->getDisplaySex(),
                'isArchived' => $mule->isArchived(),
            ];
        }, $mules);

        return $this->json($formattedMules);
    }

    #[Route('/mules/{id}', name: 'mules_show', methods: ['GET'])]
    public function show(MuleRepository $repository, int $id): JsonResponse
    {
        $mule = $repository->find($id);

        if (!$mule) {
            return $this->json(['error' => 'Mule not found'], 404);
        }

        return $this->json([
            'id' => $mule->getId(),
            'mainCharacter' => [
                'id' => $mule->getMainCharacter()->getId(),
                'pseudo' => $mule->getMainCharacter()->getPseudo(),
                'ankamaPseudo' => $mule->getMainCharacter()->getAnkamaPseudo(),
                'class' => $mule->getMainCharacter()->getClass(),
                'sex' => $mule->getMainCharacter()->getDisplaySex(),
                'isArchived' => $mule->getMainCharacter()->isArchived(),
            ],
            'pseudo' => $mule->getPseudo(),
            'ankamaPseudo' => $mule->getAnkamaPseudo(),
            'class' => $mule->getClass(),
            'sex' => $mule->getDisplaySex(),
            'isArchived' => $mule->isArchived(),
        ]);
    }

    #[Route('/mules', name: 'mule_create', methods: ['POST'])]
    public function create(
        Request $request,
        EntityManagerInterface $em,
        CharactersRepository $charactersRepository,
        BlacklistRepository $blacklistRepository,
        PseudoRegistry $pseudoRegistry
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Corps de requête JSON invalide.'], 400);
        }

        $pseudo = MemberFields::text($data['pseudo'] ?? null);
        $ankamaPseudo = MemberFields::text($data['ankamaPseudo'] ?? null);
        $class = MemberFields::className($data['class'] ?? null);
        if ($pseudo === null || $ankamaPseudo === null || $class === null) {
            return $this->json(['error' => 'Pseudo, pseudo Ankama et classe (valide) sont obligatoires.'], 400);
        }
        if (empty($data['characterId']) || !is_numeric($data['characterId'])) {
            return $this->json(['error' => 'Le personnage principal est obligatoire.'], 400);
        }
        if ($blacklistRepository->matchesPseudo($pseudo) || $blacklistRepository->matchesAnkamaPseudo($ankamaPseudo)) {
            return $this->json(['error' => sprintf('"%s" est blacklisté.', $pseudo)], 400);
        }

        if ($found = $pseudoRegistry->find($pseudo)) {
            return $this->json(PseudoRegistry::conflict($found), 409);
        }

        $mainCharacter = $charactersRepository->find((int) $data['characterId']);
        if (!$mainCharacter) {
            return $this->json(['error' => 'Personnage principal introuvable.'], 404);
        }
        if ($mainCharacter->isArchived()) {
            return $this->json(['error' => 'Impossible d\'ajouter une mule à un membre archivé.'], 400);
        }

        // Une nouvelle mule est toujours active : isArchived ne vient pas du client.
        $mule = new Mule();
        $mule->setPseudo($pseudo)
            ->setAnkamaPseudo($ankamaPseudo)
            ->setClass($class)
            ->setIsArchived(false)
            ->setMainCharacter($mainCharacter);

        $em->persist($mule);
        $em->flush();

        try {
            $this->notificationService->notify('mule_import', $mule);
        } catch (\Exception $e) {
            // Log the exception
            // You can also log it using a logger service if available
            error_log('Error notifying mule import: ' . $e->getMessage());
        }

        return $this->json(['message' => 'Mule created successfully'], 201);
    }

    #[Route('/mules/{id}', name: 'mules_update', methods: ['PUT'])]
    public function update(
        Request $request,
        MuleRepository $repository,
        CharactersRepository $charactersRepository,
        EntityManagerInterface $em,
        int $id
    ): JsonResponse {
        $mule = $repository->find($id);

        if (!$mule) {
            return $this->json(['error' => 'Mule not found'], 404);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Corps de requête JSON invalide.'], 400);
        }
        foreach (['pseudo' => 'text', 'ankamaPseudo' => 'text', 'class' => 'className'] as $field => $rule) {
            if (array_key_exists($field, $data)) {
                $clean = MemberFields::$rule($data[$field]);
                if ($clean === null) {
                    return $this->json(['error' => sprintf('Champ "%s" vide ou invalide.', $field)], 400);
                }
                $data[$field] = $clean;
            }
        }

        if (isset($data['mainCharacterId'])) {
            $mainCharacter = $charactersRepository->find($data['mainCharacterId']);
            if (!$mainCharacter) {
                return $this->json(['error' => 'Main character not found'], 404);
            }
            $mule->setMainCharacter($mainCharacter);
        }

        $mule->setPseudo($data['pseudo'] ?? $mule->getPseudo())
             ->setAnkamaPseudo($data['ankamaPseudo'] ?? $mule->getAnkamaPseudo())
             ->setClass($data['class'] ?? $mule->getClass());

        $em->flush();

        return $this->json(['message' => 'Mule updated successfully']);
    }

    #[Route('/mules/{id}', name: 'mules_delete', methods: ['DELETE'])]
    public function delete(MuleRepository $repository, EntityManagerInterface $em, int $id): JsonResponse
    {
        $mule = $repository->find($id);

        if (!$mule) {
            return $this->json(['error' => 'Mule not found'], 404);
        }

        $em->remove($mule);
        $em->flush();

        return $this->json(['message' => 'Mule deleted successfully']);
    }

    #[Route('/mule/archive/{id}', name: 'mule_archive', methods: ['PUT'])]
    public function archive(MuleRepository $repository, EntityManagerInterface $em, DisplayNames $names, int $id, #[CurrentUser] ?User $user = null): JsonResponse
    {
        $mule = $repository->find($id);

        if (!$mule) {
            return $this->json(['error' => 'Mule not found'], 404);
        }

        $wasArchived = $mule->isArchived();
        $mule->setIsArchived(true);
        $em->flush();
        if (!$wasArchived) {
            $this->notificationService->notify('archivage_added', [
                'mule' => $mule,
                'by' => $user ? $names->of($user) : null,
            ]);
        }

        return $this->json(['message' => 'Mule archived successfully']);
    }

    /** Restaurer une mule archivée (son principal doit être actif). Journalisé : mule_returned. */
    #[Route('/mules/{id<\d+>}/unarchive', name: 'mule_unarchive', methods: ['PUT'])]
    #[IsGranted('ROLE_ADMIN')]
    public function unarchive(MuleRepository $repository, EntityManagerInterface $em, int $id): JsonResponse
    {
        $mule = $repository->find($id);
        if (!$mule) {
            return $this->json(['error' => 'Mule introuvable.'], 404);
        }
        if ($mule->getMainCharacter()?->isArchived()) {
            return $this->json(['error' => 'Son personnage principal est archivé : réintègre-le d\'abord.'], 400);
        }
        if (!$mule->isArchived()) {
            return $this->json(['message' => 'La mule est déjà active.']);
        }

        $mule->setIsArchived(false);
        $em->flush();

        return $this->json(['message' => 'Mule restaurée.']);
    }

    #[Route('/mules/{id}/update-class', name: 'mule_update_class', methods: ['PUT'])]
    public function updateClass(
        Request $request,
        MuleRepository $repository,
        EntityManagerInterface $em,
        int $id
    ): JsonResponse {
        $mule = $repository->find($id);

        if (!$mule) {
            return $this->json(['error' => 'Mule not found'], 404);
        }

        if (!$this->canEditMule($mule)) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        $data = json_decode($request->getContent(), true);
        $class = MemberFields::className(is_array($data) ? ($data['class'] ?? null) : null);
        if ($class === null) {
            return $this->json(['error' => 'Classe manquante ou invalide.'], 400);
        }

        $mule->setClass($class);
        $em->flush();

        return $this->json(['message' => 'Mule class updated successfully']);
    }

    #[Route('/mules/{id}/update-pseudo', name: 'update_mule_pseudo', methods: ['PUT'])]
    public function updatePseudo(Request $request, MuleRepository $repository, EntityManagerInterface $em, BlacklistRepository $blacklistRepository, PseudoRegistry $pseudoRegistry, int $id): JsonResponse
    {
        $mule = $repository->find($id);

        if (!$mule) {
            return $this->json(['error' => 'Mule not found'], 404);
        }

        if (!$this->canEditMule($mule)) {
            return $this->json(['error' => 'Accès refusé'], 403);
        }

        $data = json_decode($request->getContent(), true);
        $pseudo = MemberFields::text(is_array($data) ? ($data['pseudo'] ?? null) : null);
        if ($pseudo === null) {
            return $this->json(['error' => 'Le pseudo est obligatoire.'], 400);
        }
        if ($blacklistRepository->matchesPseudo($pseudo)) {
            return $this->json(['error' => sprintf('"%s" est blacklisté.', $pseudo)], 400);
        }
        if ($found = $pseudoRegistry->find($pseudo, ['mule' => $mule->getId()])) {
            return $this->json(PseudoRegistry::conflict($found), 409);
        }

        $mule->setPseudo($pseudo);
        $em->flush();

        return $this->json(['message' => 'Pseudo updated successfully'], 200);
    }
}
