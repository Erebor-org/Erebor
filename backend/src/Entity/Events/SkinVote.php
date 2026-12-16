<?php

namespace App\Entity\Events;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/** Un vote pour un skin (spec 12, § 9.4) : un par skin et par votant, secret jusqu'aux résultats. */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_skin_vote')]
#[ORM\Index(name: 'idx_community_event_skin_vote_voter', columns: ['voter_user_id'])]
class SkinVote
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: SkinEntry::class)]
    #[ORM\JoinColumn(name: 'entry_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private SkinEntry $entry;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'voter_user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $voter;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(SkinEntry $entry, User $voter, \DateTimeImmutable $now)
    {
        $this->entry = $entry;
        $this->voter = $voter;
        $this->createdAt = $now;
    }

    public function getEntry(): SkinEntry { return $this->entry; }
    public function getVoter(): User { return $this->voter; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
