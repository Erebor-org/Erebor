<?php

namespace App\Entity\Events;

use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\Mapping as ORM;

/**
 * Le journal de la course (lot 12.2, réponse 6 de l'étape 0) : ce qu'un passage ne garde pas.
 * Une validation annulée (CANCEL, avec l'étape et l'heure annulée dans `text`), un abandon
 * (ABANDON), un message de l'animateur à tous les coureurs (MESSAGE). Le fil de la régie le mêle
 * aux passages (validations, aides vues). Visible des seuls gestionnaires.
 */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_course_log')]
#[ORM\Index(name: 'idx_community_event_course_log_event', columns: ['event_id', 'at'])]
class CourseLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CommunityEvent::class)]
    #[ORM\JoinColumn(name: 'event_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CommunityEvent $event;

    #[ORM\ManyToOne(targetEntity: CourseRunner::class)]
    #[ORM\JoinColumn(name: 'runner_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?CourseRunner $runner;

    #[ORM\Column(type: 'string', length: 8)]
    private string $kind;

    #[ORM\ManyToOne(targetEntity: CourseStep::class)]
    #[ORM\JoinColumn(name: 'step_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?CourseStep $step;

    #[ORM\Column(type: 'string', length: V::COURSE_MESSAGE_MAX, nullable: true)]
    private ?string $text;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'by_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $by;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $at;

    public function __construct(CommunityEvent $event, string $kind, ?CourseRunner $runner, ?CourseStep $step, ?string $text, ?User $by, \DateTimeImmutable $at)
    {
        $this->event = $event;
        $this->kind = $kind;
        $this->runner = $runner;
        $this->step = $step;
        $this->text = $text;
        $this->by = $by;
        $this->at = $at;
    }

    public function getId(): ?int { return $this->id; }
    public function getEvent(): CommunityEvent { return $this->event; }
    public function getKind(): string { return $this->kind; }
    public function getRunner(): ?CourseRunner { return $this->runner; }
    public function getStep(): ?CourseStep { return $this->step; }
    public function getText(): ?string { return $this->text; }
    public function getBy(): ?User { return $this->by; }
    public function getAt(): \DateTimeImmutable { return $this->at; }
}
