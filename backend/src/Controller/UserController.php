<?php
// src/Controller/ApiController.php
namespace App\Controller;

use App\Entity\Characters;
use App\Repository\CharactersRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use App\Repository\UserRepository;
use App\Notification\AccountNotifier;
use App\Events\EventManagers;
use App\Notification\DisplayNames;
use App\Security\EffectiveRoles;
use App\Security\MemberAccess;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class UserController extends AbstractController
{
    #[Route('/user', name: 'user', methods: ['GET'])]
    public function user(): JsonResponse
    {
        return new JsonResponse(['message' => 'hello user']);
    }

    #[Route('/user/profile', name: 'get_user_profile', methods: ['GET'])]
    public function getProfile(
        CharactersRepository $charactersRepository,
        EffectiveRoles $effectiveRoles,
        \App\Member\MemberProfileService $memberProfiles,
        \App\Taverne\Seal\SealGuard $seal,
        MemberAccess $memberAccess,
        #[CurrentUser] \App\Entity\User $user
    ): JsonResponse {
        $character = null;
        
        if ($user->getCharacterId()) {
            // Fetch character with mules
            $character = $charactersRepository->createQueryBuilder('c')
                ->leftJoin('c.mules', 'mules')
                ->addSelect('mules')
                ->where('c.id = :id')
                ->setParameter('id', $user->getCharacterId())
                ->getQuery()
                ->getOneOrNullResult();
        }

        // Format mules
        $muleList = [];
        if ($character) {
            foreach ($character->getMules() as $mule) {
                if (!$mule->isArchived()) {
                    $muleList[] = [
                        'id' => $mule->getId(),
                        'pseudo' => $mule->getPseudo(),
                        'ankamaPseudo' => $mule->getAnkamaPseudo(),
                        'class' => $mule->getClass(),
                        'sex' => $mule->getDisplaySex(),
                        'isArchived' => $mule->isArchived()
                    ];
                }
            }
        }

        $userData = [
            'id' => $user->getId(),
            'username' => $user->getUsername(),
            'roles' => $effectiveRoles->of($user),
            'member' => $memberAccess->isMember($user),
            'characterId' => $user->getCharacterId(),
            'character' => $character ? [
                'id' => $character->getId(),
                'pseudo' => $character->getPseudo(),
                'ankamaPseudo' => $character->getAnkamaPseudo(),
                'class' => $character->getClass(),
                'sex' => $character->getDisplaySex(),
                'recruitedAt' => $character->getRecruitedAt()->format('Y-m-d'),
                'mules' => $muleList,
                'rank' => [
                    'id' => $character->getRank()->getId(),
                    'name' => $character->getRank()->getName(),
                    'description' => $character->getRank()->getDescription(),
                    'requiredDays' => $character->getRank()->getRequiredDays(),
                    'lead' => $character->getRank()->getLead(),
                    'recruiter' => $character->getRank()->getRecruiter(),
                    'needUpdate' => $character->getRank()->getNeedUpdate(),
                ]
            ] : null,
            // Lot 08 : état du parcours guidé (une requête), pour la modale et la carte d'accueil.
            'onboarding' => $memberProfiles->onboarding($user),
            'hasPassword' => $user->hasPassword(),
            'discordLinked' => $user->getDiscordId() !== null,
            // Lot 10 : pendant une partie d'Erebordle, les pages des membres sont scellées.
            'sealed' => $seal->isSealed($user->getId()),
        ];

        return new JsonResponse($userData);
    }

    // Admin endpoints - OWNERS only (also enforced by access_control on ^/admin/users)
    #[IsGranted('ROLE_OWNERS')]
    #[Route('/admin/users', name: 'get_all_users', methods: ['GET'])]
    public function getAllUsers(
        UserRepository $userRepository,
        CharactersRepository $charactersRepository
    ): JsonResponse {
        $users = $userRepository->findAll();
        
        $usersData = [];
        foreach ($users as $user) {
            $character = null;
            if ($user->getCharacterId()) {
                $character = $charactersRepository->find($user->getCharacterId());
            }
            
            $usersData[] = [
                'id' => $user->getId(),
                'username' => $user->getUsername(),
                'roles' => $user->getRoles(),
                'rank' => $user->getRank(),
                'characterId' => $user->getCharacterId(),
                'character' => $character ? [
                    'id' => $character->getId(),
                    'pseudo' => $character->getPseudo(),
                    'ankamaPseudo' => $character->getAnkamaPseudo(),
                    'class' => $character->getClass(),
                    'sex' => $character->getDisplaySex(),
                ] : null,
                'forceDisconnectAt' => $user->getForceDisconnectAt()?->format('Y-m-d H:i:s'),
                // Lot 08 : badge « Discord relié » et bouton « Délier » de la page Utilisateurs.
                'hasPassword' => $user->hasPassword(),
                'discord' => $user->getDiscordId() === null ? null : [
                    'id' => $user->getDiscordId(),
                    'username' => $user->getDiscordUsername(),
                    'globalName' => $user->getDiscordGlobalName(),
                    'inGuild' => $user->isDiscordInGuild(),
                    'checkedAt' => $user->getDiscordCheckedAt()?->format(DATE_ATOM),
                    'linkedAt' => $user->getDiscordLinkedAt()?->format(DATE_ATOM),
                ],
            ];
        }
        
        return new JsonResponse($usersData);
    }

    #[IsGranted('ROLE_OWNERS')]
    #[Route('/admin/users/{id}', name: 'update_user', methods: ['PUT'])]
    public function updateUser(
        int $id,
        Request $request,
        UserRepository $userRepository,
        CharactersRepository $charactersRepository,
        EntityManagerInterface $em,
        AccountNotifier $accountNotifier,
        DisplayNames $names
    ): JsonResponse {
        $user = $userRepository->find($id);
        
        if (!$user) {
            return new JsonResponse(['error' => 'User not found'], 404);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return new JsonResponse(['error' => 'Corps de requête JSON invalide.'], 400);
        }
        $rolesBefore = $user->getRoles();

        // Update roles if provided
        if (isset($data['roles']) && is_array($data['roles'])) {
            // ROLE_DAMS is managed in the database only: never granted nor removed from this screen
            $roles = array_values(array_diff($data['roles'], ['ROLE_DAMS']));
            // ROLE_ANIMATEUR (lot 12) : à part, une case à côté du rôle principal.
            $unknown = array_diff($roles, ['ROLE_USER', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS', EventManagers::ROLE_ANIMATEUR]);
            if ($unknown) {
                return new JsonResponse(['error' => 'Rôle inconnu : ' . implode(', ', array_map('strval', $unknown))], 400);
            }
            if (in_array('ROLE_DAMS', $user->getRoles(), true)) {
                $roles[] = 'ROLE_DAMS';
            }
            $user->setRoles($roles);
            // Force disconnect when roles are changed
            $user->setForceDisconnectAt(new \DateTime());
        }

        // Update character association if provided. array_key_exists et non isset : avec isset,
        // « Aucun personnage » (null) ne déliait jamais le compte malgré le message de succès.
        if (array_key_exists('characterId', $data)) {
            $oldCharacterId = $user->getCharacterId();
            if ($data['characterId'] === null) {
                $user->setCharacterId(null);
            } else {
                $character = is_numeric($data['characterId']) ? $charactersRepository->find((int) $data['characterId']) : null;
                if (!$character) {
                    return new JsonResponse(['error' => 'Personnage introuvable.'], 404);
                }
                if ($character->getId() !== $oldCharacterId) {
                    if ($character->isArchived()) {
                        return new JsonResponse(['error' => 'Impossible de lier un compte à un personnage archivé.'], 400);
                    }
                    $linked = $userRepository->findOneBy(['characterId' => $character->getId()]);
                    if ($linked && $linked->getId() !== $user->getId()) {
                        return new JsonResponse(['error' => sprintf('Ce personnage est déjà lié au compte « %s ».', $linked->getUsername())], 409);
                    }
                }
                $user->setCharacterId($character->getId());
            }
            
            // Force disconnect if character was changed (different from current)
            if ($oldCharacterId !== $user->getCharacterId()) {
                $user->setForceDisconnectAt(new \DateTime());
            }
        }

        $em->flush();

        // Salon « site-web » : seulement si le rôle affiché change réellement, ou si le compte devient
        // ou cesse d'être animateur des événements (décision du 16 décembre 2026).
        if (DisplayNames::role($rolesBefore) !== DisplayNames::role($user->getRoles())
            || DisplayNames::isAnimator($rolesBefore) !== DisplayNames::isAnimator($user->getRoles())) {
            $accountNotifier->rolesChanged($user, $rolesBefore, $user->getRoles(), $names->of($this->getUser()));
        }

        // Get updated character info
        $character = null;
        if ($user->getCharacterId()) {
            $character = $charactersRepository->find($user->getCharacterId());
        }

        return new JsonResponse([
            'message' => 'User updated successfully',
            'user' => [
                'id' => $user->getId(),
                'username' => $user->getUsername(),
                'roles' => $user->getRoles(),
                'characterId' => $user->getCharacterId(),
                'character' => $character ? [
                    'id' => $character->getId(),
                    'pseudo' => $character->getPseudo(),
                    'ankamaPseudo' => $character->getAnkamaPseudo(),
                    'class' => $character->getClass(),
                    'sex' => $character->getDisplaySex(),
                    'rank' => [
                        'id' => $character->getRank()->getId(),
                        'name' => $character->getRank()->getName(),
                        'description' => $character->getRank()->getDescription(),
                        'requiredDays' => $character->getRank()->getRequiredDays(),
                        'lead' => $character->getRank()->getLead(),
                        'recruiter' => $character->getRank()->getRecruiter(),
                        'needUpdate' => $character->getRank()->getNeedUpdate(),
                    ]
                ] : null
            ]
        ]);
    }

    #[IsGranted('ROLE_OWNERS')]
    #[Route('/admin/users/{id}', name: 'delete_user', methods: ['DELETE'])]
    public function deleteUser(
        int $id,
        UserRepository $userRepository,
        EntityManagerInterface $em,
        CharactersRepository $charactersRepository,
        AccountNotifier $accountNotifier,
        DisplayNames $names
    ): JsonResponse {
        $user = $userRepository->find($id);
        
        if (!$user) {
            return new JsonResponse(['error' => 'User not found'], 404);
        }

        // Check if trying to delete the current admin user
        $currentUser = $this->getUser();
        if ($currentUser && $currentUser->getId() === $user->getId()) {
            return new JsonResponse(['error' => 'You cannot delete your own account'], 400);
        }

        $account = [
            'id' => $user->getId(),
            'username' => $user->getUsername(),
            'roles' => $user->getRoles(),
            'character' => $user->getCharacterId() ? $charactersRepository->find($user->getCharacterId())?->getPseudo() : null,
        ];

        $em->remove($user);
        $em->flush();

        $accountNotifier->deleted($account, $names->of($currentUser));

        return new JsonResponse(['message' => 'User deleted successfully']);
    }

    #[IsGranted('ROLE_OWNERS')]
    #[Route('/admin/users/{id}/disconnect', name: 'force_disconnect_user', methods: ['POST'])]
    public function forceDisconnectUser(
        int $id,
        UserRepository $userRepository,
        EntityManagerInterface $em
    ): JsonResponse {
        $user = $userRepository->find($id);
        
        if (!$user) {
            return new JsonResponse(['error' => 'User not found'], 404);
        }

        // Set the force disconnect timestamp
        $user->setForceDisconnectAt(new \DateTime());
        $em->flush();
        
        return new JsonResponse([
            'message' => 'User flagged for disconnect',
            'userId' => $user->getId(),
            'username' => $user->getUsername(),
            'disconnectedAt' => $user->getForceDisconnectAt()?->format('Y-m-d H:i:s')
        ]);
    }

    #[Route('/user/check-disconnect', name: 'check_user_disconnect', methods: ['GET'])]
    public function checkUserDisconnect(
        #[CurrentUser] \App\Entity\User $user,
        EntityManagerInterface $em
    ): JsonResponse {
        $forceDisconnectAt = $user->getForceDisconnectAt();
        $shouldDisconnect = $forceDisconnectAt !== null;
        
        // If user should disconnect, clear the flag after detecting it
        if ($shouldDisconnect) {
            $user->setForceDisconnectAt(null);
            $em->flush();
        }
        
        return new JsonResponse([
            'shouldDisconnect' => $shouldDisconnect,
            'disconnectedAt' => $forceDisconnectAt?->format('Y-m-d H:i:s')
        ]);
    }
}