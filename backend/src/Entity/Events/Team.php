<?php

namespace App\Entity\Events;

use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une équipe d'un événement (lot 12.1, spec 12.1 § 3). Ses membres sont les inscriptions qui la
 * désignent (`community_event_registration.team_id`). Le capitaine est l'un d'eux.
 *
 * - `number` : l'ordre de création (équipes libres) ou du tirage ; « Équipe n » sans nom.
 * - `open` : true = on la rejoint sans invitation ; false (défaut) = sur invitation.
 * - `kamas_won` : le gain de l'équipe saisi aux résultats, partagé entre ses membres présents.
 * - Dissoute (`dissolved_at`), elle libère sa place ; une équipe d'un événement terminé n'est
 *   jamais supprimée.
 */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_team')]
#[ORM\UniqueConstraint(name: 'uniq_community_event_team_number', columns: ['event_id', 'number'])]
class Team
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CommunityEvent::class)]
    #[ORM\JoinColumn(name: 'event_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CommunityEvent $event;

    #[ORM\Column(type: 'smallint')]
    private int $number;

    #[ORM\Column(type: 'string', length: V::TEAM_NAME_MAX, nullable: true)]
    private ?string $name;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'captain_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $captain;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $open = false;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?string $kamasWon = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $dissolvedAt = null;

    public function __construct(CommunityEvent $event, int $number, ?string $name, ?User $captain, \DateTimeImmutable $now)
    {
        $this->event = $event;
        $this->number = $number;
        $this->name = $name;
        $this->captain = $captain;
        $this->createdAt = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getEvent(): CommunityEvent { return $this->event; }
    public function getNumber(): int { return $this->number; }
    public function getName(): ?string { return $this->name; }
    public function setName(?string $name): self { $this->name = $name; return $this; }
    public function getCaptain(): ?User { return $this->captain; }
    public function setCaptain(?User $captain): self { $this->captain = $captain; return $this; }
    public function isCaptain(User $user): bool { return $this->captain?->getId() === $user->getId(); }
    public function isOpen(): bool { return $this->open; }
    public function setOpen(bool $open): self { $this->open = $open; return $this; }
    public function getKamasWon(): ?int { return $this->kamasWon === null ? null : (int) $this->kamasWon; }
    public function setKamasWon(?int $kamas): self { $this->kamasWon = $kamas === null ? null : (string) $kamas; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getDissolvedAt(): ?\DateTimeImmutable { return $this->dissolvedAt; }
    public function isDissolved(): bool { return $this->dissolvedAt !== null; }
    public function dissolve(\DateTimeImmutable $now): self { $this->dissolvedAt = $now; $this->captain = null; return $this; }
}
