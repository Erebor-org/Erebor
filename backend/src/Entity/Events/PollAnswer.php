<?php

namespace App\Entity\Events;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/** La réponse d'un membre à un créneau du sondage : YES, MAYBE ou NO. */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_poll_answer')]
class PollAnswer
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: PollSlot::class)]
    #[ORM\JoinColumn(name: 'slot_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private PollSlot $slot;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'string', length: 5)]
    private string $answer;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(PollSlot $slot, User $user, string $answer, \DateTimeImmutable $now)
    {
        $this->slot = $slot;
        $this->user = $user;
        $this->answer = $answer;
        $this->updatedAt = $now;
    }

    public function getSlot(): PollSlot { return $this->slot; }
    public function getUser(): User { return $this->user; }
    public function getAnswer(): string { return $this->answer; }
    public function setAnswer(string $answer, \DateTimeImmutable $now): self { $this->answer = $answer; $this->updatedAt = $now; return $this; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
}
