<?php
namespace App\Controller;

use App\Entity\User;
use App\Notification\RecruitmentNotifier;
use App\Repository\UserRepository;
use App\Repository\CharactersRepository;
use App\Discord\DiscordAccounts;
use App\Discord\DiscordConflict;
use App\Discord\DiscordIdentity;
use App\Discord\DiscordTickets;
use App\Entity\DiscordAuthTicket;
use App\Security\EffectiveRoles;
use App\Security\UserPayload;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class AuthController extends AbstractController
{
    private $entityManager;
    private $passwordHasher;
    private CharactersRepository $charactersRepository;

    public function __construct(
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        CharactersRepository $charactersRepository,
        private EffectiveRoles $effectiveRoles,
        private RecruitmentNotifier $recruitmentNotifier,
        private UserPayload $userPayload,
        private DiscordTickets $discordTickets,
        private DiscordAccounts $discordAccounts,
    ) {
        $this->entityManager = $entityManager;
        $this->passwordHasher = $passwordHasher;
        $this->charactersRepository = $charactersRepository;
    }

    /**
     * Seule liste publique de personnages : ceux qu'un nouveau compte peut choisir à l'inscription
     * (membres actifs, pas encore liés à un compte). Ni pseudo Ankama, ni mules, ni rang : le
     * registre complet (GET /characters/) est réservé aux comptes connectés.
     */
    #[Route('/register/characters', name: 'api_register_characters', methods: ['GET'])]
    public function registrableCharacters(): JsonResponse
    {
        $characters = $this->charactersRepository->createQueryBuilder('c')
            ->where('c.isArchived = false')
            ->andWhere(sprintf(
                'c.id NOT IN (SELECT u.characterId FROM %s u WHERE u.characterId IS NOT NULL)',
                User::class
            ))
            ->orderBy('c.pseudo', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->json(array_map(fn ($c) => [
            'id' => $c->getId(),
            'pseudo' => $c->getPseudo(),
            'class' => $c->getClass(),
            'sex' => $c->getDisplaySex(),
        ], $characters));
    }

    #[Route('/register', name: 'api_register', methods: ['POST'])]
    public function register(Request $request, JWTTokenManagerInterface $jwtManager, UserRepository $userRepository): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        // Support both 'username' and 'pseudo' for backward compatibility
        $username = $data['username'] ?? $data['pseudo'] ?? null;

        // Lot 08 : « Je suis nouveau » après « Se connecter avec Discord » : un ticket Discord
        // (10 min, usage unique) remplace le mot de passe. Le compte est créé sans mot de passe.
        $discordTicket = null;
        if (isset($data['discordTicket'])) {
            $discordTicket = $this->discordTickets->peek(DiscordAuthTicket::TICKET, $data['discordTicket']);
            if ($discordTicket === null) {
                return new JsonResponse(['error' => 'Le lien avec Discord a expiré : reconnecte-toi avec Discord.', 'code' => 'discord_ticket'], 400);
            }
        }

        if (!$username || (!isset($data['password']) && $discordTicket === null)) {
            return new JsonResponse(['error' => 'Missing required fields (username and password)'], 400);
        }

        // Validate username length
        if (strlen($username) < 3) {
            return new JsonResponse(['error' => 'Username must be at least 3 characters long'], 400);
        }

        // Check if username already exists
        $existingUser = $userRepository->findOneBy(['username' => $username]);
        if ($existingUser) {
            return new JsonResponse(['error' => 'Username already exists'], 409);
        }

        // Validate password length
        if ($discordTicket === null && strlen($data['password']) < 6) {
            return new JsonResponse(['error' => 'Password must be at least 6 characters long'], 400);
        }

        $user = new User();
        $user->setUsername($username);
        $user->setCreatedAt(new \DateTimeImmutable());
        if ($discordTicket === null) {
            $user->setPassword($this->passwordHasher->hashPassword($user, $data['password']));
        } else {
            $identity = DiscordIdentity::fromArray($discordTicket->getPayload());
            if ($this->discordAccounts->findLinked($identity) !== null) {
                return new JsonResponse(['error' => DiscordConflict::TAKEN, 'code' => 'discord_taken'], 409);
            }
            $user->setDiscordId($identity->id)->setDiscordLinkedAt(new \DateTimeImmutable());
            $this->discordAccounts->refresh($user, $identity);
        }

        // Set characterId if provided
        if (isset($data['characterId']) && $data['characterId'] !== null) {
            // Validate that the character exists and is not archived
            $character = $this->charactersRepository->find($data['characterId']);
            if (!$character) {
                return new JsonResponse(['error' => 'Character not found'], 404);
            }
            if ($character->isArchived()) {
                return new JsonResponse(['error' => 'Cannot link account to archived character'], 400);
            }
            
            // Check if character is already linked to another user
            $existingUserWithCharacter = $userRepository->findOneBy(['characterId' => $data['characterId']]);
            if ($existingUserWithCharacter) {
                return new JsonResponse(['error' => 'Character is already linked to another account'], 409);
            }
            
            $user->setCharacterId($data['characterId']);
        }

        // Inscription publique : rang et rôles ne viennent jamais du client (sinon n'importe qui
        // pourrait s'inscrire en ROLE_OWNERS / ROLE_DAMS). Les promotions passent par /admin/users.
        $user->setRank('user');
        $user->setRoles(['ROLE_USER']);

        $this->entityManager->persist($user);
        $this->entityManager->flush();
        if ($discordTicket !== null) {
            $this->discordTickets->discard($discordTicket);
        }

        // Generate JWT token for the new user
        $token = $jwtManager->create($user);

        $character = $user->getCharacterId() ? $this->charactersRepository->find($user->getCharacterId()) : null;

        // Salon « recrutement » (lot 08, étape 7) : qui s'inscrit, à quel personnage, avec ou sans Discord.
        $this->recruitmentNotifier->accountCreated($user, $character);

        $userData = $this->userPayload->of($user);

        return new JsonResponse([
            'message' => 'User created successfully',
            'token' => $token,
            'user' => $userData
        ], 201);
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