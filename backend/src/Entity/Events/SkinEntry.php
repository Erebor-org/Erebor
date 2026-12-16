<?php

namespace App\Entity\Events;

use App\Entity\Media;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\Mapping as ORM;

/**
 * Le skin déposé par un inscrit à un concours (spec 12, § 9.4) : une image (média), un nom
 * facultatif, et ce que l'animateur décide (pénalité en votes avec sa raison, ou exclusion).
 */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_skin_entry')]
#[ORM\UniqueConstraint(name: 'uniq_community_event_skin_entry', columns: ['event_id', 'user_id'])]
class SkinEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CommunityEvent::class)]
    #[ORM\JoinColumn(name: 'event_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CommunityEvent $event;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Media::class)]
    #[ORM\JoinColumn(name: 'media_id', referencedColumnName: 'id', nullable: false)]
    private Media $media;

    #[ORM\Column(type: 'string', length: V::SKIN_TITLE_MAX, nullable: true)]
    private ?string $title;

    #[ORM\Column(type: 'smallint', options: ['default' => 0])]
    private int $penaltyVotes = 0;

    #[ORM\Column(type: 'string', length: V::PENALTY_REASON_MAX, nullable: true)]
    private ?string $penaltyReason = null;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $disqualified = false;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(CommunityEvent $event, User $user, Media $media, ?string $title, \DateTimeImmutable $now)
    {
        $this->event = $event;
        $this->user = $user;
        $this->media = $media;
        $this->title = $title;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getEvent(): CommunityEvent { return $this->event; }
    public function getUser(): User { return $this->user; }
    public function getMedia(): Media { return $this->media; }
    public function getTitle(): ?string { return $this->title; }
    public function replace(Media $media, ?string $title, \DateTimeImmutable $now): self
    {
        $this->media = $media;
        $this->title = $title;
        $this->updatedAt = $now;

        return $this;
    }
    public function getPenaltyVotes(): int { return $this->penaltyVotes; }
    public function getPenaltyReason(): ?string { return $this->penaltyReason; }
    public function setPenalty(int $votes, ?string $reason): self { $this->penaltyVotes = $votes; $this->penaltyReason = $reason; return $this; }
    public function isDisqualified(): bool { return $this->disqualified; }
    public function setDisqualified(bool $disqualified): self { $this->disqualified = $disqualified; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
}
