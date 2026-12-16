<?php

namespace App\Entity\Events;

use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\Mapping as ORM;

/** Une idée d'événement proposée par un membre (maquette Q1), lue par les animateurs. */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_idea')]
#[ORM\Index(name: 'idx_community_event_idea_created', columns: ['created_at'])]
class Idea
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'string', length: V::IDEA_MAX)]
    private string $text;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $seenAt = null;

    public function __construct(User $user, string $text, \DateTimeImmutable $now)
    {
        $this->user = $user;
        $this->text = $text;
        $this->createdAt = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getText(): string { return $this->text; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getSeenAt(): ?\DateTimeImmutable { return $this->seenAt; }
    public function markSeen(\DateTimeImmutable $now): self { $this->seenAt ??= $now; return $this; }
}
