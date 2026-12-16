<?php

namespace App\Entity\Events;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/** Le vote d'un membre au vote du prochain type : un par membre et par sondage. */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_type_vote')]
#[ORM\Index(name: 'idx_community_event_type_vote_option', columns: ['option_id'])]
class TypeVote
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: TypePoll::class)]
    #[ORM\JoinColumn(name: 'poll_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private TypePoll $poll;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: TypeOption::class)]
    #[ORM\JoinColumn(name: 'option_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private TypeOption $option;

    public function __construct(TypePoll $poll, User $user, TypeOption $option)
    {
        $this->poll = $poll;
        $this->user = $user;
        $this->option = $option;
    }

    public function getPoll(): TypePoll { return $this->poll; }
    public function getUser(): User { return $this->user; }
    public function getOption(): TypeOption { return $this->option; }
    public function setOption(TypeOption $option): self { $this->option = $option; return $this; }
}
