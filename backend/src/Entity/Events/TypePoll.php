<?php

namespace App\Entity\Events;

use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\Mapping as ORM;

/** Le vote du prochain type d'événement (maquette Q1) : un seul ouvert à la fois. */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_type_poll')]
class TypePoll
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: V::TYPE_POLL_QUESTION_MAX)]
    private string $question;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $closesAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $question, \DateTimeImmutable $closesAt, ?User $by, \DateTimeImmutable $now)
    {
        $this->question = $question;
        $this->closesAt = $closesAt;
        $this->createdBy = $by;
        $this->createdAt = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getQuestion(): string { return $this->question; }
    public function setQuestion(string $question): self { $this->question = $question; return $this; }
    public function getClosesAt(): \DateTimeImmutable { return $this->closesAt; }
    public function setClosesAt(\DateTimeImmutable $at): self { $this->closesAt = $at; return $this; }
    public function getClosedAt(): ?\DateTimeImmutable { return $this->closedAt; }
    public function close(\DateTimeImmutable $now): self { $this->closedAt ??= $now; return $this; }
    public function isOpen(\DateTimeImmutable $now): bool { return $this->closedAt === null && $this->closesAt > $now; }
    public function getCreatedBy(): ?User { return $this->createdBy; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
