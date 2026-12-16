<?php

namespace App\Entity\Events;

use Doctrine\ORM\Mapping as ORM;

/** Un créneau proposé par le sondage de date (spec 12, § 9.2 et § 9.7). */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_poll_slot')]
#[ORM\Index(name: 'idx_community_event_poll_slot_event', columns: ['event_id'])]
class PollSlot
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CommunityEvent::class)]
    #[ORM\JoinColumn(name: 'event_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CommunityEvent $event;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $startsAt;

    #[ORM\Column(type: 'smallint')]
    private int $position;

    public function __construct(CommunityEvent $event, \DateTimeImmutable $startsAt, int $position)
    {
        $this->event = $event;
        $this->startsAt = $startsAt;
        $this->position = $position;
    }

    public function getId(): ?int { return $this->id; }
    public function getEvent(): CommunityEvent { return $this->event; }
    public function getStartsAt(): \DateTimeImmutable { return $this->startsAt; }
    public function setStartsAt(\DateTimeImmutable $at): self { $this->startsAt = $at; return $this; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): self { $this->position = $position; return $this; }
}
