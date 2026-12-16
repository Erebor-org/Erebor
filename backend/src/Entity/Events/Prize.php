<?php

namespace App\Entity\Events;

use Doctrine\ORM\Mapping as ORM;

/** La part de la cagnotte d'une place (spec 12, § 6) : un pourcentage, la somme ≤ 100. */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_prize')]
#[ORM\UniqueConstraint(name: 'uniq_community_event_prize', columns: ['event_id', 'place'])]
class Prize
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CommunityEvent::class)]
    #[ORM\JoinColumn(name: 'event_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CommunityEvent $event;

    #[ORM\Column(type: 'smallint')]
    private int $place;

    #[ORM\Column(type: 'smallint')]
    private int $percent;

    public function __construct(CommunityEvent $event, int $place, int $percent)
    {
        $this->event = $event;
        $this->place = $place;
        $this->percent = $percent;
    }

    public function getEvent(): CommunityEvent { return $this->event; }
    public function getPlace(): int { return $this->place; }
    public function getPercent(): int { return $this->percent; }
}
