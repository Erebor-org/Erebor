<?php

namespace App\Controller;

use App\Account\PasswordResets;
use App\Entity\Characters;
use App\Entity\User;
use App\Notification\SiteLinks;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Mot de passe oublié, par lien (lot 08, étape 6c) :
 * - POST /admin/users/{id}/password-reset : un Owner génère le lien (montré une seule fois) ;
 * - GET et POST /password-reset/{token} : publics, avec une limite de débit ; le membre choisit
 *   son nouveau mot de passe.
 * Un compte ROLE_DAMS ne peut recevoir un lien que d'un autre ROLE_DAMS.
 */
class PasswordResetController extends AbstractController
{
    private const INVALID = ['error' => 'Ce lien n\'est plus valable : il a déjà servi ou il a expiré. Demande-en un nouveau à la table ronde.', 'code' => 'reset_invalid'];

    public function __construct(
        private PasswordResets $resets,
        private EntityManagerInterface $em,
        #[Autowire(service: 'limiter.password_reset')] private RateLimiterFactoryInterface $limiter,
    ) {
    }

    #[Route('/admin/users/{id}/password-reset', name: 'admin_user_password_reset', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_OWNERS')]
    public function issue(int $id, #[CurrentUser] User $owner, UserRepository $users, SiteLinks $site): JsonResponse
    {
        $user = $users->find($id);
        if (!$user instanceof User) {
            return $this->json(['error' => 'Compte introuvable.'], 404);
        }
        if (in_array('ROLE_DAMS', $user->getRoles(), true) && !$this->isGranted('ROLE_DAMS')) {
            return $this->json(['error' => 'Ce compte ne peut pas être réinitialisé depuis cet écran.'], 403);
        }
        $ticket = $this->resets->issue($user, $owner);
        $path = '/mot-de-passe/' . $ticket['token'];

        return $this->json([
            'url' => $site->to($path) ?? $path,
            'expiresAt' => $ticket['expiresAt']->format(DATE_ATOM),
            'username' => $user->getUsername(),
        ]);
    }

    #[Route('/password-reset/{token}', name: 'password_reset_show', methods: ['GET'])]
    public function show(string $token, Request $request): JsonResponse
    {
        if ($limited = $this->limited($request)) {
            return $limited;
        }
        $ticket = $this->resets->find($token);
        if ($ticket === null) {
            return $this->json(self::INVALID, 404);
        }
        $user = $ticket->getUser();
        $character = $user->getCharacterId() !== null ? $this->em->find(Characters::class, $user->getCharacterId()) : null;

        return $this->json([
            'username' => $user->getUsername(),
            'pseudo' => $character?->getPseudo(),
            'expiresAt' => $ticket->getExpiresAt()->format(DATE_ATOM),
        ]);
    }

    #[Route('/password-reset/{token}', name: 'password_reset_apply', methods: ['POST'])]
    public function apply(string $token, Request $request): JsonResponse
    {
        if ($limited = $this->limited($request)) {
            return $limited;
        }
        try {
            $data = json_decode($request->getContent(), true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }
        $password = is_array($data) ? ($data['password'] ?? null) : null;
        if (!PasswordResets::validPassword($password)) {
            return $this->json(['error' => sprintf('Le mot de passe doit faire au moins %d caractères.', PasswordResets::MIN_LENGTH)], 400);
        }
        $user = $this->resets->consume($token, $password);
        if ($user === null) {
            return $this->json(self::INVALID, 404);
        }

        return $this->json(['username' => $user->getUsername()]);
    }

    private function limited(Request $request): ?JsonResponse
    {
        $limit = $this->limiter->create($request->getClientIp() ?? 'inconnu')->consume();
        if ($limit->isAccepted()) {
            return null;
        }

        return $this->json(['error' => 'Trop de tentatives : réessaie dans une minute.'], 429, [
            'Retry-After' => max(1, $limit->getRetryAfter()->getTimestamp() - time()),
        ]);
    }
}
