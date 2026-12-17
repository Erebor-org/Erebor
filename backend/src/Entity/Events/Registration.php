<?php

namespace App\Entity\Events;

use App\Entity\Characters;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\Mapping as ORM;

/**
 * L'inscription d'un membre à un événement (spec 12, § 4), avec son personnage principal au moment
 * de l'inscription. Une seule ligne par membre et par événement : se désinscrire la passe en
 * WITHDRAWN, se réinscrire la reprend (en fin de liste d'attente si c'est plein).
 *
 * `present` : null tant que l'animateur n'a pas pointé (compté présent à la publication).
 * `registered_at` sert aussi d'ordre à la liste d'attente.
 */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_registration')]
#[ORM\UniqueConstraint(name: 'uniq_community_event_registration', columns: ['event_id', 'user_id'])]
#[ORM\Index(name: 'idx_community_event_registration_queue', columns: ['event_id', 'status', 'registered_at'])]
#[ORM\Index(name: 'idx_community_event_registration_team', columns: ['team_id'])]
class Registration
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

    #[ORM\ManyToOne(targetEntity: Characters::class)]
    #[ORM\JoinColumn(name: 'character_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Characters $character;

    /** L'équipe (lot 12.1) : null en individuel, et en tirage avant le tirage. */
    #[ORM\ManyToOne(targetEntity: Team::class)]
    #[ORM\JoinColumn(name: 'team_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Team $team = null;

    #[ORM\Column(type: 'string', length: 10)]
    private string $status;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $present = null;

    /** La prospection déclarée (loto). */
    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $prospection = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $registeredAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $withdrawnAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $dmRemindedAt = null;

    public function __construct(CommunityEvent $event, User $user, ?Characters $character, string $status, \DateTimeImmutable $now)
    {
        $this->event = $event;
        $this->user = $user;
        $this->character = $character;
        $this->status = $status;
        $this->registeredAt = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getEvent(): CommunityEvent { return $this->event; }
    public function getUser(): User { return $this->user; }
    public function getCharacter(): ?Characters { return $this->character; }
    public function getStatus(): string { return $this->status; }
    public function isRegistered(): bool { return $this->status === V::REGISTERED; }
    public function isWaitlisted(): bool { return $this->status === V::WAITLIST; }
    public function isActive(): bool { return $this->status !== V::WITHDRAWN; }
    public function getPresent(): ?bool { return $this->present; }
    public function setPresent(?bool $present): self { $this->present = $present; return $this; }
    /** Présent à la publication : pointé présent, ou pas encore pointé. */
    public function countsAsPresent(): bool { return $this->status === V::REGISTERED && $this->present !== false; }
    public function getProspection(): ?int { return $this->prospection; }
    public function setProspection(?int $prospection): self { $this->prospection = $prospection; return $this; }
    public function getTeam(): ?Team { return $this->team; }
    public function setTeam(?Team $team): self { $this->team = $team; return $this; }
    public function getRegisteredAt(): \DateTimeImmutable { return $this->registeredAt; }
    public function getWithdrawnAt(): ?\DateTimeImmutable { return $this->withdrawnAt; }
    public function getDmRemindedAt(): ?\DateTimeImmutable { return $this->dmRemindedAt; }
    public function setDmRemindedAt(?\DateTimeImmutable $at): self { $this->dmRemindedAt = $at; return $this; }

    /** Une nouvelle inscription (ou une réinscription) : en fin de file. */
    public function register(string $status, ?Characters $character, \DateTimeImmutable $now): self
    {
        $this->status = $status;
        $this->character = $character;
        $this->registeredAt = $now;
        $this->withdrawnAt = null;
        $this->present = null;

        return $this;
    }

    public function promote(): self { $this->status = V::REGISTERED; return $this; }

    public function withdraw(\DateTimeImmutable $now): self
    {
        $this->status = V::WITHDRAWN;
        $this->withdrawnAt = $now;

        return $this;
    }
}
