<?php
namespace App\Controller;

use App\Entity\Member\MembershipRequest;
use App\Entity\User;
use App\Member\EntryError;
use App\Member\EntryService;
use App\Repository\UserRepository;
use App\Security\UserPayload;
use App\Validation\MemberFields;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AuthController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly UserPayload $userPayload,
    ) {
    }

    /**
     * L'inscription par identifiant et mot de passe : « Je suis dans la guilde » seulement (lot 16,
     * § 4). Rien ne prouve qui l'on est, donc un enrôleur vérifie toujours. Le compte est créé
     * voyageur ; ni rang, ni rôle, ni personnage ne viennent du navigateur.
     */
    #[Route('/register', name: 'api_register', methods: ['POST'])]
    public function register(
        Request $request,
        JWTTokenManagerInterface $jwtManager,
        EntryService $entry,
        #[Autowire(service: 'limiter.entry')] RateLimiterFactoryInterface $limiter,
    ): JsonResponse {
        if (!$limiter->create($request->getClientIp() ?? 'inconnu')->consume()->isAccepted()) {
            return new JsonResponse(['error' => 'Trop de tentatives : réessaie dans une minute.', 'code' => 'too_many'], 429, ['Retry-After' => 60]);
        }
        $data = json_decode($request->getContent(), true);
        $username = is_array($data) ? MemberFields::text($data['username'] ?? null) : null;
        $password = is_array($data) ? $data['password'] ?? null : null;
        if ($username === null || mb_strlen($username) < 3) {
            return new JsonResponse(['error' => 'L\'identifiant doit contenir au moins 3 caractères.', 'code' => 'invalid'], 400);
        }
        if (!is_string($password) || mb_strlen($password) < 6 || mb_strlen($password) > 4096) {
            return new JsonResponse(['error' => 'Le mot de passe doit contenir au moins 6 caractères.', 'code' => 'invalid'], 400);
        }
        try {
            $user = $entry->link(MembershipRequest::KIND_MEMBER, $data['pseudo'] ?? null, null, null, $username, $this->passwordHasher->hashPassword(new User(), $password));
        } catch (EntryError $e) {
            return new JsonResponse(['error' => $e->getMessage(), 'code' => $e->reason], $e->status);
        }

        return new JsonResponse(['token' => $jwtManager->create($user), 'user' => $this->userPayload->of($user)], 201);
    }

    #[Route('/login', name: 'api_login', methods: ['POST'])]
    public function login(Request $request, UserRepository $userRepository, JWTTokenManagerInterface $jwtManager): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        
        if (!isset($data['username']) || !isset($data['password'])) {
            return new JsonResponse(['error' => 'Missing username or password'], 400);
        }

        // Find user by username
        $user = $userRepository->findOneBy(['username' => $data['username']]);
        
        // Lot 08 : un compte créé par Discord n'a pas de mot de passe.
        if ($user && !$user->hasPassword()) {
            return new JsonResponse(['error' => 'Ce compte se connecte avec Discord. Utilise « Se connecter avec Discord ».', 'code' => 'discord_only'], 401);
        }

        if (!$user || !$this->passwordHasher->isPasswordValid($user, $data['password'])) {
            return new JsonResponse(['error' => 'Invalid credentials'], 401);
        }

        // Clear any forced disconnect flag on login
        $user->setForceDisconnectAt(null);
        $this->entityManager->flush();

        $token = $jwtManager->create($user);


        $userData = $this->userPayload->of($user);
        
        // Return both token and user data
        return new JsonResponse([
            'token' => $token,
            'user' => $userData
        ]);
    }
}

?>