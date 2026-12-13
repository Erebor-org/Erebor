<?php

namespace App\Account;

use App\Entity\Characters;
use App\Entity\GuildEvent;
use App\Entity\PasswordResetTicket;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Mot de passe oublié, par lien (lot 08, étape 6c). Un Owner génère un lien pour un compte ;
 * le membre le reçoit en message privé Discord et choisit un nouveau mot de passe.
 *
 * - le jeton n'est montré qu'une fois ; seule son empreinte SHA-256 est gardée ;
 * - 24 h, un seul usage ; un nouveau lien annule le précédent ;
 * - à l'usage : nouveau mot de passe, sessions ouvertes coupées (forceDisconnectAt), liens du
 *   compte supprimés ;
 * - le journal (chronique de la table ronde seulement) garde la génération et l'usage.
 */
final class PasswordResets
{
    public const MIN_LENGTH = 6;
    public const MAX_LENGTH = 4096;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    /** @return array{token: string, expiresAt: \DateTimeImmutable} */
    public function issue(User $user, User $by): array
    {
        $now = new \DateTimeImmutable();
        $this->purge($now);
        $this->em->createQuery('DELETE FROM App\Entity\PasswordResetTicket t WHERE t.user = :user')
            ->setParameter('user', $user)->execute();

        $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $ticket = new PasswordResetTicket(self::hash($raw), $user, $by, $now);
        $this->em->persist($ticket);
        $this->log(GuildEvent::PASSWORD_RESET_LINK, $user, $by);
        $this->em->flush();

        return ['token' => $raw, 'expiresAt' => $ticket->getExpiresAt()];
    }

    /** Le lien encore valable, ou null (inconnu, déjà utilisé, expiré). */
    public function find(mixed $raw): ?PasswordResetTicket
    {
        if (!is_string($raw) || !preg_match('/^[A-Za-z0-9_-]{43}$/', $raw)) {
            return null;
        }
        $ticket = $this->em->find(PasswordResetTicket::class, self::hash($raw));

        return $ticket instanceof PasswordResetTicket && !$ticket->isExpired(new \DateTimeImmutable()) ? $ticket : null;
    }

    /** Applique le nouveau mot de passe. Null si le lien n'est plus valable. */
    public function consume(mixed $raw, string $password): ?User
    {
        $ticket = $this->find($raw);
        if ($ticket === null) {
            return null;
        }
        $user = $ticket->getUser();
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $user->setForceDisconnectAt(new \DateTime());
        $this->em->createQuery('DELETE FROM App\Entity\PasswordResetTicket t WHERE t.user = :user')
            ->setParameter('user', $user)->execute();
        $this->log(GuildEvent::PASSWORD_RESET_DONE, $user, $user);
        $this->em->flush();

        return $user;
    }

    public static function validPassword(mixed $password): bool
    {
        return is_string($password) && mb_strlen($password) >= self::MIN_LENGTH && mb_strlen($password) <= self::MAX_LENGTH;
    }

    private function purge(\DateTimeImmutable $now): void
    {
        $this->em->createQuery('DELETE FROM App\Entity\PasswordResetTicket t WHERE t.expiresAt <= :now')
            ->setParameter('now', $now)->execute();
    }

    private function log(string $type, User $user, User $actor): void
    {
        $character = $user->getCharacterId() !== null ? $this->em->find(Characters::class, $user->getCharacterId()) : null;
        if ($character instanceof Characters) {
            $this->em->persist((new GuildEvent($type, $character))->setActor($actor));
        }
    }

    private static function hash(string $raw): string
    {
        return hash('sha256', $raw);
    }
}
