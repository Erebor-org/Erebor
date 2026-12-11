<?php

namespace App\Entity\Member;

use App\Entity\User;
use App\Repository\Member\MemberAvailabilityRepository;
use Doctrine\ORM\Mapping as ORM;

/** Un créneau où le membre joue d'habitude : jour (0 = lundi … 6 = dimanche) et moment. */
#[ORM\Entity(repositoryClass: MemberAvailabilityRepository::class)]
#[ORM\Table(name: 'member_availability')]
#[ORM\Index(name: 'idx_member_availability_day_slot', columns: ['day', 'slot'])]
class MemberAvailability
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Id]
    #[ORM\Column(type: 'smallint')]
    private int $day;

    /** MATIN, APRES_MIDI, SOIR ou NUIT. */
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 12)]
    private string $slot;

    public function __construct(User $user, int $day, string $slot)
    {
        $this->user = $user;
        $this->day = $day;
        $this->slot = $slot;
    }

    public function getUser(): User { return $this->user; }
    public function getDay(): int { return $this->day; }
    public function getSlot(): string { return $this->slot; }
}
