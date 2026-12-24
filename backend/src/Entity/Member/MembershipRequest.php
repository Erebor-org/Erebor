<?php

namespace App\Entity\Member;

use App\Entity\Characters;
use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Lot 16 : « Je suis dans la guilde » ou « J'ai quitté la guilde », sans le rôle Discord qui le
 * prouve. Un enrôleur valide ou refuse depuis « Les portes ». Une seule demande en attente par
 * compte (index uniq_membership_request_pending). Le personnage visé est toujours de la guilde.
 */
#[ORM\Entity]
#[ORM\Table(name: 'membership_request')]
#[ORM\Index(name: 'idx_membership_request_state', columns: ['state', 'created_at'])]
class MembershipRequest
{
    public const KIND_MEMBER = 'MEMBRE';
    public const KIND_FORMER = 'ANCIEN';

    public const PENDING = 'EN_ATTENTE';
    public const ACCEPTED = 'VALIDEE';
    public const REFUSED = 'REFUSEE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Characters::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Characters $character;

    #[ORM\Column(type: 'string', length: 16)]
    private string $kind;

    #[ORM\Column(type: 'string', length: 16)]
    private string $state = self::PENDING;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $decidedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $decidedBy = null;

    public function __construct(User $user, Characters $character, string $kind)
    {
        if (!in_array($kind, [self::KIND_MEMBER, self::KIND_FORMER], true)) {
            throw new \InvalidArgumentException(sprintf('Type de demande inconnu : %s.', $kind));
        }
        $this->user = $user;
        $this->character = $character;
        $this->kind = $kind;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function decide(bool $accepted, User $by): void
    {
        if ($this->state !== self::PENDING) {
            throw new \LogicException('Cette demande a déjà reçu une réponse.');
        }
        $this->state = $accepted ? self::ACCEPTED : self::REFUSED;
        $this->decidedAt = new \DateTimeImmutable();
        $this->decidedBy = $by;
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getCharacter(): Characters { return $this->character; }
    public function getKind(): string { return $this->kind; }
    public function getState(): string { return $this->state; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getDecidedAt(): ?\DateTimeImmutable { return $this->decidedAt; }
    public function getDecidedBy(): ?User { return $this->decidedBy; }
}
