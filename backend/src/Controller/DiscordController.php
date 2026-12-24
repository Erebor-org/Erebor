<?php

namespace App\Controller;

use App\Discord\DiscordAccounts;
use App\Discord\DiscordConflict;
use App\Discord\DiscordGateway;
use App\Discord\DiscordIdentity;
use App\Discord\DiscordTickets;
use App\Discord\DiscordUnavailable;
use App\Entity\DiscordAuthTicket;
use App\Entity\User;
use App\Notification\SiteLinks;
use App\Repository\UserRepository;
use App\Security\UserPayload;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Discord : connexion et liaison (lot 08, spec § 5 ; mode d'emploi dans docs/discord-oauth.md).
 *
 * Routes publiques (limite de débit par adresse IP) :
 * - GET  /auth/discord/start?mode=login|link : pose le `state` (en base, et dans un cookie
 *   HttpOnly qui le lie au navigateur), puis renvoie vers Discord ;
 * - GET  /auth/discord/callback : vérifie le `state`, lit l'identité, puis renvoie vers le front
 *   avec un code d'échange (compte relié), un ticket (Discord relié à aucun compte) ou une erreur.
 *   Le JWT ne passe jamais dans l'URL ;
 * - POST /auth/discord/exchange : code (60 s, usage unique) → le même JWT que /login ;
 * - POST /auth/discord/ticket : ce que le ticket dit du compte Discord (écran « non relié »).
 *
 * Routes d'un membre connecté : POST /auth/discord/ticket/link, POST /me/discord/link/start,
 * DELETE /me/discord, POST /me/password. Et pour ROLE_OWNERS : DELETE /admin/users/{id}/discord.
 */
class DiscordController extends AbstractController
{
    private const COOKIE = 'erebor_discord_state';
    /** Marque des jetons émis après une connexion par Discord (claim « amr »). */
    public const AMR_DISCORD = 'discord';
    /** Mot de passe oublié : délai, après une connexion par Discord, pour en choisir un nouveau sans l'ancien. */
    public const DISCORD_RESET_WINDOW = 900;

    public function __construct(
        private DiscordGateway $discord,
        private DiscordTickets $tickets,
        private DiscordAccounts $accounts,
        private SiteLinks $site,
        private EntityManagerInterface $em,
        #[Autowire(service: 'limiter.discord_auth')] private RateLimiterFactoryInterface $limiter,
        #[Autowire('%env(DISCORD_REDIRECT_URI)%')] private string $redirectUri,
    ) {
    }

    #[Route('/auth/discord/start', name: 'discord_start', methods: ['GET'])]
    public function start(Request $request): Response
    {
        if ($limited = $this->limited($request)) {
            return $limited;
        }
        $mode = $request->query->get('mode', 'login');
        $back = $mode === 'link' ? '/profil' : '/connexion/discord';
        if (!$this->discord->isConfigured()) {
            return $this->toFront($back, ['erreur' => 'indisponible']);
        }

        if ($mode === 'link') {
            $intent = $this->tickets->consume(DiscordAuthTicket::LINK_INTENT, $request->query->get('intent'));
            if ($intent === null || $intent->getUser() === null) {
                return $this->toFront($back, ['discord' => 'expire']);
            }
            $state = $this->tickets->issue(DiscordAuthTicket::STATE, $intent->getUser(), ['mode' => 'link']);
        } elseif ($mode === 'login') {
            $state = $this->tickets->issue(DiscordAuthTicket::STATE, null, ['mode' => 'login']);
        } else {
            return $this->toFront('/connexion/discord', ['erreur' => 'etat']);
        }

        $response = new RedirectResponse($this->discord->authorizationUrl($state));
        $response->headers->setCookie($this->stateCookie($state, DiscordAuthTicket::TTL[DiscordAuthTicket::STATE]));

        return $response;
    }

    #[Route('/auth/discord/callback', name: 'discord_callback', methods: ['GET'])]
    public function callback(Request $request): Response
    {
        if ($limited = $this->limited($request)) {
            return $limited;
        }
        $raw = $request->query->get('state');
        $cookie = $request->cookies->get(self::COOKIE);
        // Le state doit venir de ce navigateur (cookie) ET être connu de la base (usage unique).
        $state = is_string($raw) && is_string($cookie) && hash_equals($cookie, $raw)
            ? $this->tickets->consume(DiscordAuthTicket::STATE, $raw)
            : null;
        if ($state === null) {
            return $this->clearCookie($this->toFront('/connexion/discord', ['erreur' => 'etat']));
        }
        $link = ($state->getPayload()['mode'] ?? null) === 'link';
        $back = $link ? '/profil' : '/connexion/discord';

        $code = $request->query->get('code');
        if ($request->query->has('error') || !is_string($code) || $code === '') {
            return $this->clearCookie($this->toFront($back, [$link ? 'discord' : 'erreur' => 'annule']));
        }
        try {
            $identity = $this->discord->identify($code);
        } catch (DiscordUnavailable|\InvalidArgumentException) {
            return $this->clearCookie($this->toFront($back, [$link ? 'discord' : 'erreur' => 'discord']));
        }

        if ($link) {
            $user = $state->getUser();
            if ($user === null) {
                return $this->clearCookie($this->toFront('/profil', ['discord' => 'expire']));
            }
            try {
                $this->accounts->link($user, $identity);
            } catch (DiscordConflict $e) {
                return $this->clearCookie($this->toFront('/profil', ['discord' => $e->reason === 'taken' ? 'pris' : 'autre']));
            }

            return $this->clearCookie($this->toFront('/profil', ['discord' => 'relie']));
        }

        $user = $this->accounts->findLinked($identity);
        if ($user !== null) {
            $this->accounts->refresh($user, $identity);
            $this->em->flush();

            return $this->clearCookie($this->toFront('/connexion/discord', ['code' => $this->tickets->issue(DiscordAuthTicket::CODE, $user)]));
        }

        return $this->clearCookie($this->toFront('/connexion/discord', ['ticket' => $this->tickets->issue(DiscordAuthTicket::TICKET, null, $identity->toArray())]));
    }

    /** Le code d'échange (60 s, usage unique) contre le même JWT que /login. */
    #[Route('/auth/discord/exchange', name: 'discord_exchange', methods: ['POST'])]
    public function exchange(Request $request, JWTTokenManagerInterface $jwt, UserPayload $payload): JsonResponse
    {
        if ($limited = $this->limited($request)) {
            return $limited;
        }
        $code = $this->tickets->consume(DiscordAuthTicket::CODE, $this->jsonBody($request)['code'] ?? null);
        $user = $code?->getUser();
        if ($user === null) {
            return $this->json(['error' => 'Ce lien de connexion a expiré : recommence avec Discord.', 'code' => 'discord_code'], 400);
        }
        // Comme /login : une nouvelle connexion lève la déconnexion forcée.
        $user->setForceDisconnectAt(null);
        $this->em->flush();

        // amr (méthode d'authentification) : /me/password s'en sert pour le mot de passe oublié.
        return $this->json(['token' => $jwt->createFromPayload($user, ['amr' => self::AMR_DISCORD]), 'user' => $payload->of($user)]);
    }

    /** L'écran « Ce Discord n'est relié à aucun compte » : qui est ce Discord. */
    #[Route('/auth/discord/ticket', name: 'discord_ticket', methods: ['POST'])]
    public function ticket(Request $request): JsonResponse
    {
        if ($limited = $this->limited($request)) {
            return $limited;
        }
        $ticket = $this->tickets->peek(DiscordAuthTicket::TICKET, $this->jsonBody($request)['ticket'] ?? null);
        if ($ticket === null) {
            return $this->json(['error' => 'Le lien avec Discord a expiré : reconnecte-toi avec Discord.', 'code' => 'discord_ticket'], 404);
        }
        $identity = DiscordIdentity::fromArray($ticket->getPayload());

        return $this->json([
            'username' => $identity->username,
            'globalName' => $identity->globalName,
            'avatarUrl' => DiscordIdentity::avatarUrl($identity->id, $identity->avatar),
            // Présence sur le serveur de la guilde (null si le contrôle n'a pas pu se faire).
            'inGuild' => $identity->inGuild,
            // Lot 16 : porte le rôle des anciens (le personnage créé sera celui d'un Ami).
            'isFriend' => $identity->isFriend === true,
            'expiresAt' => $ticket->getExpiresAt()->format(DATE_ATOM),
        ]);
    }

    /** « J'ai déjà un compte » : le membre s'est connecté par identifiant, on relie le Discord du ticket. */
    #[Route('/auth/discord/ticket/link', name: 'discord_ticket_link', methods: ['POST'])]
    #[IsGranted('ROLE_VOYAGEUR')]
    public function linkTicket(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        if ($limited = $this->limited($request)) {
            return $limited;
        }
        $ticket = $this->tickets->peek(DiscordAuthTicket::TICKET, $this->jsonBody($request)['ticket'] ?? null);
        if ($ticket === null) {
            return $this->json(['error' => 'Le lien avec Discord a expiré : reconnecte-toi avec Discord.', 'code' => 'discord_ticket'], 400);
        }
        try {
            $this->accounts->link($user, DiscordIdentity::fromArray($ticket->getPayload()));
        } catch (DiscordConflict $e) {
            return $this->json(['error' => $e->getMessage(), 'code' => 'discord_' . $e->reason], 409);
        }
        $this->tickets->discard($ticket);

        return $this->json($this->account($user));
    }

    /** « Lier mon Discord » : l'adresse à ouvrir dans le navigateur (valable 60 s). */
    #[Route('/me/discord/link/start', name: 'me_discord_link_start', methods: ['POST'])]
    #[IsGranted('ROLE_VOYAGEUR')]
    public function linkStart(#[CurrentUser] User $user): JsonResponse
    {
        if (!$this->discord->isConfigured()) {
            return $this->json(['error' => 'La connexion Discord n\'est pas encore configurée.', 'code' => 'discord_unconfigured'], 503);
        }
        $intent = $this->tickets->issue(DiscordAuthTicket::LINK_INTENT, $user);
        $start = preg_replace('#/callback/?$#', '/start', $this->redirectUri);

        return $this->json(['url' => $start . '?' . http_build_query(['mode' => 'link', 'intent' => $intent])]);
    }

    #[Route('/me/discord', name: 'me_discord_unlink', methods: ['DELETE'])]
    #[IsGranted('ROLE_VOYAGEUR')]
    public function unlink(#[CurrentUser] User $user): JsonResponse
    {
        try {
            $this->accounts->unlink($user, $user);
        } catch (DiscordConflict $e) {
            return $this->json(['error' => $e->getMessage(), 'code' => 'discord_' . $e->reason], 409);
        }

        return $this->json($this->account($user));
    }

    /**
     * Définir un mot de passe (compte créé par Discord), ou le changer : le mot de passe actuel
     * est alors exigé, sauf juste après une connexion par Discord (mot de passe oublié, étape 6) :
     * un jeton marqué amr=discord et émis depuis moins de DISCORD_RESET_WINDOW secondes.
     */
    #[Route('/me/password', name: 'me_password', methods: ['POST'])]
    #[IsGranted('ROLE_VOYAGEUR')]
    public function password(Request $request, #[CurrentUser] User $user, UserPasswordHasherInterface $hasher, JWTTokenManagerInterface $jwt, TokenStorageInterface $tokens): JsonResponse
    {
        $data = $this->jsonBody($request);
        $password = $data['password'] ?? null;
        if (!is_string($password) || mb_strlen($password) < 6 || mb_strlen($password) > 4096) {
            return $this->json(['error' => 'Le mot de passe doit faire au moins 6 caractères.'], 400);
        }
        if ($user->hasPassword() && !$this->freshDiscordLogin($jwt, $tokens)) {
            $current = $data['currentPassword'] ?? null;
            if (!is_string($current) || !$hasher->isPasswordValid($user, $current)) {
                return $this->json(['error' => 'Le mot de passe actuel est incorrect.', 'code' => 'current_password'], 403);
            }
        }
        $user->setPassword($hasher->hashPassword($user, $password));
        $this->em->flush();

        return $this->json($this->account($user));
    }

    /** Connecté par Discord il y a moins de DISCORD_RESET_WINDOW secondes (jeton amr=discord). */
    private function freshDiscordLogin(JWTTokenManagerInterface $jwt, TokenStorageInterface $tokens): bool
    {
        $token = $tokens->getToken();
        if ($token === null) {
            return false;
        }
        try {
            $payload = $jwt->decode($token);
        } catch (\Throwable) {
            return false;
        }

        return is_array($payload)
            && ($payload['amr'] ?? null) === self::AMR_DISCORD
            && is_int($payload['iat'] ?? null)
            && time() - $payload['iat'] <= self::DISCORD_RESET_WINDOW;
    }

    /** Page Utilisateurs : délier le Discord d'un autre compte (ROLE_OWNERS). */
    #[Route('/admin/users/{id}/discord', name: 'admin_user_discord_unlink', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    #[IsGranted('ROLE_OWNERS')]
    public function adminUnlink(int $id, UserRepository $users, #[CurrentUser] User $actor): JsonResponse
    {
        $user = $users->find($id);
        if ($user === null) {
            return $this->json(['error' => 'Compte introuvable.'], 404);
        }
        try {
            $this->accounts->unlink($user, $actor);
        } catch (DiscordConflict $e) {
            return $this->json(['error' => 'Ce compte n\'a pas de mot de passe : sans Discord, il ne pourrait plus se connecter.', 'code' => 'discord_' . $e->reason], 409);
        }

        return $this->json($this->account($user));
    }

    private function account(User $user): array
    {
        return [
            'hasPassword' => $user->hasPassword(),
            'discordLinked' => $user->getDiscordId() !== null,
            'discord' => $user->getDiscordId() === null ? null : [
                'username' => $user->getDiscordUsername(),
                'globalName' => $user->getDiscordGlobalName(),
                'avatarUrl' => DiscordIdentity::avatarUrl($user->getDiscordId(), $user->getDiscordAvatar()),
                'inGuild' => $user->isDiscordInGuild(),
                'linkedAt' => $user->getDiscordLinkedAt()?->format(DATE_ATOM),
            ],
        ];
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

    private function toFront(string $path, array $query): RedirectResponse
    {
        $url = ($this->site->to($path) ?? $path) . ($query ? '?' . http_build_query($query) : '');

        return new RedirectResponse($url);
    }

    private function stateCookie(string $value, int $ttl): Cookie
    {
        return Cookie::create(self::COOKIE, $value, time() + $ttl, '/auth/discord', null, str_starts_with($this->redirectUri, 'https://'), true, false, Cookie::SAMESITE_LAX);
    }

    private function clearCookie(Response $response): Response
    {
        $response->headers->clearCookie(self::COOKIE, '/auth/discord', null, str_starts_with($this->redirectUri, 'https://'), true, Cookie::SAMESITE_LAX);

        return $response;
    }

    private function jsonBody(Request $request): array
    {
        $data = json_decode($request->getContent() ?: '[]', true);

        return is_array($data) ? $data : [];
    }
}
