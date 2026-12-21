<?php

namespace App\Entity\Events;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Le passage d'un coureur à une étape (lot 12.2, spec 12.2 § 2) : créé quand l'étape devient son
 * étape en cours (`started_at`), validé quand il l'a trouvée (`validated_at`, `method`,
 * `validated_by`). Les aides vues y sont notées (`backup_seen_at`, `zone_seen_at`), ainsi que les
 * mots de passe ratés (`failed_attempts`).
 *
 * L'étape en cours d'un coureur = son passage non validé ; il en a au plus un.
 */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_checkpoint')]
#[ORM\UniqueConstraint(name: 'uniq_community_event_checkpoint', columns: ['runner_id', 'step_id'])]
#[ORM\Index(name: 'idx_community_event_checkpoint_step', columns: ['step_id', 'validated_at'])]
class CourseCheckpoint
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CourseRunner::class)]
    #[ORM\JoinColumn(name: 'runner_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CourseRunner $runner;

    #[ORM\ManyToOne(targetEntity: CourseStep::class)]
    #[ORM\JoinColumn(name: 'step_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CourseStep $step;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $backupSeenAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $zoneSeenAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $validatedAt = null;

    /** CODE (mot de passe), HOLDER (le donneur), MANAGER (l'animateur). */
    #[ORM\Column(type: 'string', length: 8, nullable: true)]
    private ?string $method = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'validated_by', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $validatedBy = null;

    #[ORM\Column(type: 'smallint', options: ['default' => 0])]
    private int $failedAttempts = 0;

    public function __construct(CourseRunner $runner, CourseStep $step, \DateTimeImmutable $startedAt)
    {
        $this->runner = $runner;
        $this->step = $step;
        $this->startedAt = $startedAt;
    }

    public function getId(): ?int { return $this->id; }
    public function getRunner(): CourseRunner { return $this->runner; }
    public function getStep(): CourseStep { return $this->step; }
    public function getStartedAt(): \DateTimeImmutable { return $this->startedAt; }
    public function getBackupSeenAt(): ?\DateTimeImmutable { return $this->backupSeenAt; }
    public function setBackupSeenAt(?\DateTimeImmutable $at): self { $this->backupSeenAt = $at; return $this; }
    public function getZoneSeenAt(): ?\DateTimeImmutable { return $this->zoneSeenAt; }
    public function setZoneSeenAt(?\DateTimeImmutable $at): self { $this->zoneSeenAt = $at; return $this; }
    public function getValidatedAt(): ?\DateTimeImmutable { return $this->validatedAt; }
    public function isValidated(): bool { return $this->validatedAt !== null; }
    public function getMethod(): ?string { return $this->method; }
    public function getValidatedBy(): ?User { return $this->validatedBy; }
    public function validate(string $method, ?User $by, \DateTimeImmutable $at): self
    {
        $this->validatedAt = $at;
        $this->method = $method;
        $this->validatedBy = $by;

        return $this;
    }
    /** L'annulation de l'animateur : l'étape redevient en cours. */
    public function unvalidate(): self
    {
        $this->validatedAt = null;
        $this->method = null;
        $this->validatedBy = null;

        return $this;
    }
    public function getFailedAttempts(): int { return $this->failedAttempts; }
    public function failedAttempt(): self { $this->failedAttempts = min(32767, $this->failedAttempts + 1); return $this; }
}
