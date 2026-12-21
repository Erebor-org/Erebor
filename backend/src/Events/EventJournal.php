<?php

namespace App\Events;

use App\Entity\Characters;
use App\Entity\Events\CommunityEvent;
use App\Entity\GuildEvent;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Le journal de la guilde (`GuildEvent`) pour les événements : `event.published`, `event.closed`,
 * `event.cancelled` (lot 12), `course.started`, `course.finished` (lot 12.2). Écrit sans flush,
 * dans la transaction de l'action ; la chronique du registre en fait une phrase (ChronicleQueries).
 */
final class EventJournal
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Une ligne rattachée à $character (sinon au personnage de l'animateur de l'événement). */
    public function write(CommunityEvent $e, string $type, User $by, array $extra = [], ?Characters $character = null): void
    {
        $character ??= $this->hostCharacter($e);
        if ($character === null) {
            return; // le journal est rattaché à un personnage : sans lui, rien à écrire
        }
        $this->em->persist((new GuildEvent($type, $character, \DateTime::createFromInterface($this->clock->now())))
            ->setActor($by)
            ->setPayload(['eventId' => $e->getId(), 'slug' => $e->getSlug(), 'title' => $e->getTitle(), 'type' => $e->getType()] + $extra));
    }

    /** L'animateur de l'événement, sinon le principal de celui qui agit (le top départ, la fin d'une course). */
    public function hostOr(CommunityEvent $e, User $by): ?Characters
    {
        return $this->hostCharacter($e)
            ?? ($by->getCharacterId() !== null ? $this->em->find(Characters::class, $by->getCharacterId()) : null);
    }

    /** Le personnage principal de l'animateur affiché (sinon du créateur). */
    public function hostCharacter(CommunityEvent $e): ?Characters
    {
        $user = $e->getHost() ?? $e->getCreatedBy();

        return $user?->getCharacterId() !== null ? $this->em->find(Characters::class, $user->getCharacterId()) : null;
    }
}
