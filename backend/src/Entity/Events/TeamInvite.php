<?php

namespace App\Entity\Events;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une invitation dans une équipe (lot 12.1, spec 12.1 § 4). `accepted` : true (acceptée), false
 * (refusée), null avec `answered_at` (tombée : équipe pleine, autre équipe rejointe, clôture,
 * annulée par le capitaine), null sans `answered_at` (en attente). Une seule invitation en attente
 * par membre et par équipe (index unique partiel, dans la migration).
 */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_team_invite')]
#[ORM\Index(name: 'idx_community_event_team_invite_user', columns: ['user_id'])]
#[ORM\Index(name: 'idx_community_event_team_invite_team', columns: ['team_id'])]
#[ORM\UniqueConstraint(name: 'uniq_community_event_team_invite_pending', columns: ['team_id', 'user_id'], options: ['where' => '(answered_at IS NULL)'])]
class TeamInvite
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Team::class)]
    #[ORM\JoinColumn(name: 'team_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Team $team;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'invited_by', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $invitedBy;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $answeredAt = null;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $accepted = null;

    public function __construct(Team $team, User $user, ?User $invitedBy, \DateTimeImmutable $now)
    {
        $this->team = $team;
        $this->user = $user;
        $this->invitedBy = $invitedBy;
        $this->createdAt = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getTeam(): Team { return $this->team; }
    public function getUser(): User { return $this->user; }
    public function getInvitedBy(): ?User { return $this->invitedBy; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getAnsweredAt(): ?\DateTimeImmutable { return $this->answeredAt; }
    public function getAccepted(): ?bool { return $this->accepted; }
    public function isPending(): bool { return $this->answeredAt === null; }
    public function answer(bool $accepted, \DateTimeImmutable $now): self { $this->accepted = $accepted; $this->answeredAt = $now; return $this; }
    /** Tombée sans réponse (équipe pleine, autre équipe, clôture, annulée). */
    public function lapse(\DateTimeImmutable $now): self { $this->accepted = null; $this->answeredAt = $now; return $this; }
}
