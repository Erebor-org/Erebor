<?php

namespace App\Entity\Events;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un volontaire de la course d'orientation (lot 12.2, spec 12.2 § 2 et § 5.4) : il s'est proposé
 * pour aider à l'organisation au lieu de courir. Un volontaire ne peut pas être inscrit.
 */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_course_helper')]
class CourseHelper
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: CommunityEvent::class)]
    #[ORM\JoinColumn(name: 'event_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CommunityEvent $event;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(CommunityEvent $event, User $user, \DateTimeImmutable $now)
    {
        $this->event = $event;
        $this->user = $user;
        $this->createdAt = $now;
    }

    public function getEvent(): CommunityEvent { return $this->event; }
    public function getUser(): User { return $this->user; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
