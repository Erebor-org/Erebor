<?php

namespace App\Controller;

use App\Discord\DiscordIdentity;
use App\Discord\DiscordTickets;
use App\Entity\DiscordAuthTicket;
use App\Entity\User;
use App\Member\EntryError;
use App\Member\EntryService;
use App\Security\UserPayload;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Lot 16 : entrer sur le site (« Qui frappe à la porte ? »). Trois routes, pour un nouveau venu qui a
 * un ticket Discord (30 min) ou pour un compte connecté qui n'a pas encore de fiche. Le compte
 * connecté l'emporte sur le ticket. Les règles sont dans App\Member\EntryService.
 */
final class EntryController extends AbstractController
{
    public function __construct(
        private readonly EntryService $entry,
        private readonly DiscordTickets $tickets,
        private readonly UserPayload $payload,
        private readonly JWTTokenManagerInterface $jwt,
        #[Autowire(service: 'limiter.entry')] private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    /** { kind: MEMBRE|ANCIEN, pseudo, ticket? } : la fiche libre à ce pseudo exact. */
    #[Route('/entree/recherche', name: 'entry_search', methods: ['POST'])]
    public function search(Request $request): JsonResponse
    {
        return $this->enter($request, fn (array $data, ?User $account, ?DiscordAuthTicket $ticket) => $this->json(
            $this->entry->search((string) $data['kind'], $data['pseudo'] ?? null, $account, self::identity($ticket))
        ));
    }

    /** { kind, pseudo, ticket? } : « C'est moi, entrer » ou « Envoyer la demande ». */
    #[Route('/entree/relier', name: 'entry_link', methods: ['POST'])]
    public function link(Request $request): JsonResponse
    {
        return $this->enter($request, fn (array $data, ?User $account, ?DiscordAuthTicket $ticket) => $this->session(
            $this->entry->link((string) $data['kind'], $data['pseudo'] ?? null, $account, self::identity($ticket)),
            $account,
            $ticket,
        ));
    }

    /** { pseudo, server, class, sex, level, seeksGuild, ankamaPseudo, ticket? } : « Entrer sur le site ». */
    #[Route('/entree/personnage', name: 'entry_character', methods: ['POST'])]
    public function character(Request $request): JsonResponse
    {
        return $this->enter($request, fn (array $data, ?User $account, ?DiscordAuthTicket $ticket) => $this->session(
            $this->entry->create($data, $account, self::identity($ticket)),
            $account,
            $ticket,
        ));
    }

    /** @param callable(array, ?User, ?DiscordAuthTicket): JsonResponse $action */
    private function enter(Request $request, callable $action): JsonResponse
    {
        $limit = $this->limiter->create($request->getClientIp() ?? 'inconnu')->consume();
        if (!$limit->isAccepted()) {
            return $this->json(['error' => 'Trop de tentatives : réessaie dans une minute.', 'code' => 'too_many'], 429, [
                'Retry-After' => max(1, $limit->getRetryAfter()->getTimestamp() - time()),
            ]);
        }
        $data = json_decode($request->getContent() ?: '[]', true);
        $data = is_array($data) ? $data : [];
        $data['kind'] = is_string($data['kind'] ?? null) ? $data['kind'] : '';
        $account = $this->getUser();
        $account = $account instanceof User ? $account : null;
        $ticket = $account === null ? $this->tickets->peek(DiscordAuthTicket::TICKET, $data['ticket'] ?? null) : null;
        if ($account === null && $ticket === null) {
            return $this->json(['error' => 'Le lien avec Discord a expiré : reconnecte-toi avec Discord.', 'code' => 'discord_ticket'], 400);
        }
        try {
            return $action($data, $account, $ticket);
        } catch (EntryError $e) {
            return $this->json(['error' => $e->getMessage(), 'code' => $e->reason] + $e->extra, $e->status);
        }
    }

    /** Un nouveau compte reçoit son JWT, comme après /login ; le ticket ne sert qu'une fois. */
    private function session(User $user, ?User $account, ?DiscordAuthTicket $ticket): JsonResponse
    {
        if ($ticket !== null) {
            $this->tickets->discard($ticket);
        }

        return $this->json(
            ['user' => $this->payload->of($user)] + ($account === null ? ['token' => $this->jwt->create($user)] : []),
            $account === null ? 201 : 200,
        );
    }

    private static function identity(?DiscordAuthTicket $ticket): ?DiscordIdentity
    {
        return $ticket !== null ? DiscordIdentity::fromArray($ticket->getPayload()) : null;
    }
}
