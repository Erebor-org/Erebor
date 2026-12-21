<?php

namespace App\Events;

use App\Entity\Entraide\MemberNotification;
use App\Entity\Events\CommunityEvent;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * La cloche des événements (spec 12, § 10), dans `member_notification` comme l'entraide. Écrite
 * dans la même transaction que le changement qu'elle annonce.
 */
final class EventSiteNotifications
{
    public const PROMOTED = 'EVENT_PROMOTED';
    public const CANCELLED = 'EVENT_CANCELLED';
    public const RESULTS = 'EVENT_RESULTS';
    public const VOTE_OPEN = 'EVENT_VOTE_OPEN';
    public const DATE_CHOSEN = 'EVENT_DATE_CHOSEN';
    public const REMINDER = 'EVENT_REMINDER';
    public const TO_CLOSE = 'EVENT_TO_CLOSE';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly EventFormat $format,
    ) {
    }

    /** Une place libérée : le premier de la liste d'attente est inscrit. */
    public function promoted(CommunityEvent $e, User $member): void
    {
        $this->send($member, self::PROMOTED, $e, sprintf('Une place s\'est libérée : tu es inscrit à « %s »', $e->getTitle()));
    }

    /** $path : la page de l'événement par défaut, ou une autre adresse du site (« Ma station »). */
    public function send(User $to, string $type, CommunityEvent $e, string $text, array $extra = [], ?string $path = null): void
    {
        $this->em->persist(new MemberNotification($to, $type, [
            'text' => $text,
            'image' => $this->format->image($e),
            'eventId' => $e->getId(),
        ] + $extra, $path ?? EventFormat::link($e), $this->clock->now()));
    }
}
