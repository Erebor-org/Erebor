<?php

namespace App\Entity\Entraide;

use App\Entity\Characters;
use App\Entity\Mule;
use App\Entity\User;
use App\Repository\Entraide\HelpRequestMemberRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * La participation d'un membre à une demande (spec 09, § 2) : une seule ligne par membre et par
 * demande, mise à jour à chaque changement (INVITE, EN_ATTENTE, ACCEPTE, REFUSE, RETIRE).
 * L'auteur n'a pas de ligne : il est toujours dans le groupe.
 *
 * Le personnage choisi est le principal ou une mule (au plus un des deux, CHECK en base), vide
 * tant qu'une invitation n'est pas acceptée.
 */
#[ORM\Entity(repositoryClass: HelpRequestMemberRepository::class)]
#[ORM\Table(name: 'help_request_member')]
#[ORM\Index(name: 'idx_help_request_member_user_status', columns: ['user_id', 'status'])]
class HelpRequestMember
{
    public const MESSAGE_MAX = 200;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: HelpRequest::class)]
    #[ORM\JoinColumn(name: 'request_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private HelpRequest $request;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Characters::class)]
    #[ORM\JoinColumn(name: 'character_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Characters $character = null;

    #[ORM\ManyToOne(targetEntity: Mule::class)]
    #[ORM\JoinColumn(name: 'mule_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Mule $mule = null;

    #[ORM\Column(type: 'string', length: 10)]
    private string $status;

    #[ORM\Column(type: 'string', length: 16, nullable: true)]
    private ?string $withdrawnReason = null;

    /** La sortie qui a pris le créneau (retrait CONFLIT_CRENEAU). */
    #[ORM\ManyToOne(targetEntity: HelpRequest::class)]
    #[ORM\JoinColumn(name: 'conflict_request_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?HelpRequest $conflictRequest = null;

    #[ORM\Column(type: 'string', length: self::MESSAGE_MAX, nullable: true)]
    private ?string $message = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'invited_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $invitedBy = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $remindedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $decidedAt = null;

    public function __construct(HelpRequest $request, User $user, string $status, \DateTimeImmutable $now)
    {
        $this->request = $request;
        $this->user = $user;
        $this->status = $status;
        $this->createdAt = $now;
    }

    public function getRequest(): HelpRequest { return $this->request; }
    public function getUser(): User { return $this->user; }

    public function getCharacter(): ?Characters { return $this->character; }
    public function getMule(): ?Mule { return $this->mule; }
    public function getPlayed(): Characters|Mule|null { return $this->character ?? $this->mule; }
    public function setPlayed(Characters|Mule|null $played): self
    {
        $this->character = $played instanceof Characters ? $played : null;
        $this->mule = $played instanceof Mule ? $played : null;

        return $this;
    }

    public function getStatus(): string { return $this->status; }

    /** Change le statut ; le motif et la sortie en conflit ne valent que pour un retrait. */
    public function moveTo(string $status, \DateTimeImmutable $at, ?string $reason = null, ?HelpRequest $conflict = null): self
    {
        $this->status = $status;
        $this->withdrawnReason = $reason;
        $this->conflictRequest = $conflict;
        $this->decidedAt = $at;

        return $this;
    }

    public function getWithdrawnReason(): ?string { return $this->withdrawnReason; }
    public function getConflictRequest(): ?HelpRequest { return $this->conflictRequest; }

    public function getMessage(): ?string { return $this->message; }
    public function setMessage(?string $message): self { $this->message = $message; return $this; }

    public function getInvitedBy(): ?User { return $this->invitedBy; }
    public function setInvitedBy(?User $user): self { $this->invitedBy = $user; return $this; }

    public function getRemindedAt(): ?\DateTimeImmutable { return $this->remindedAt; }
    public function setRemindedAt(?\DateTimeImmutable $at): self { $this->remindedAt = $at; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getDecidedAt(): ?\DateTimeImmutable { return $this->decidedAt; }
}
