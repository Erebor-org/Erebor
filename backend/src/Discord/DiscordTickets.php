<?php

namespace App\Discord;

use App\Entity\DiscordAuthTicket;
use App\Entity\User;
use App\Repository\DiscordAuthTicketRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Émet et consomme les jetons courts du flux Discord (state, intention de liaison, code
 * d'échange, ticket). Le jeton brut ne sort que vers le navigateur ; la base ne garde que son
 * empreinte. Un jeton sert une fois, et seulement pour son usage (`kind`).
 */
class DiscordTickets
{
    public function __construct(
        private EntityManagerInterface $em,
        private DiscordAuthTicketRepository $repository,
    ) {
    }

    public function issue(string $kind, ?User $user = null, array $payload = []): string
    {
        $now = new \DateTimeImmutable();
        $this->repository->purgeExpired($now);
        $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->em->persist(new DiscordAuthTicket(self::hash($raw), $kind, $user, $payload, $now));
        $this->em->flush();

        return $raw;
    }

    /** Le jeton, s'il existe, n'a pas expiré et sert bien à cet usage ; il est alors effacé. */
    public function consume(string $kind, mixed $raw): ?DiscordAuthTicket
    {
        $ticket = $this->peek($kind, $raw);
        if ($ticket !== null) {
            $this->em->remove($ticket);
            $this->em->flush();
        }

        return $ticket;
    }

    /** Comme consume(), sans l'effacer. */
    public function peek(string $kind, mixed $raw): ?DiscordAuthTicket
    {
        if (!is_string($raw) || $raw === '' || strlen($raw) > 128) {
            return null;
        }
        $ticket = $this->repository->find(self::hash($raw));
        if ($ticket === null || $ticket->getKind() !== $kind) {
            return null;
        }
        if ($ticket->isExpired(new \DateTimeImmutable())) {
            $this->em->remove($ticket);
            $this->em->flush();

            return null;
        }

        return $ticket;
    }

    public function discard(DiscordAuthTicket $ticket): void
    {
        $this->em->remove($ticket);
        $this->em->flush();
    }

    private static function hash(string $raw): string
    {
        return hash('sha256', $raw);
    }
}
