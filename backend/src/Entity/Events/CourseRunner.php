<?php

namespace App\Entity\Events;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un coureur de la course d'orientation (lot 12.2, spec 12.2 § 2) : l'équipe par équipes, le membre
 * en individuel (exactement l'un des deux, CHECK posé par la migration). Créé au top départ, à
 * partir des équipes ou des présents ; jamais avant.
 *
 * - `start_offset` : le décalage du parcours quand les départs sont décalés (CourseRoute).
 * - `finished_at` : l'arrivée (validation de la dernière étape) ; le chrono part de
 *   `community_event.course_started_at`.
 * - `abandoned_at` : l'abandon ; le coureur reste présent et se classe après les arrivés.
 */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_course_runner')]
#[ORM\UniqueConstraint(name: 'uniq_community_event_course_runner_team', columns: ['event_id', 'team_id'])]
#[ORM\UniqueConstraint(name: 'uniq_community_event_course_runner_user', columns: ['event_id', 'user_id'])]
class CourseRunner
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CommunityEvent::class)]
    #[ORM\JoinColumn(name: 'event_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CommunityEvent $event;

    #[ORM\ManyToOne(targetEntity: Team::class)]
    #[ORM\JoinColumn(name: 'team_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Team $team;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?User $user;

    #[ORM\Column(type: 'smallint', options: ['default' => 0])]
    private int $startOffset;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $abandonedAt = null;

    private function __construct(CommunityEvent $event, ?Team $team, ?User $user, int $startOffset)
    {
        $this->event = $event;
        $this->team = $team;
        $this->user = $user;
        $this->startOffset = $startOffset;
    }

    public static function forTeam(CommunityEvent $event, Team $team, int $startOffset): self
    {
        return new self($event, $team, null, $startOffset);
    }

    public static function forMember(CommunityEvent $event, User $user, int $startOffset): self
    {
        return new self($event, null, $user, $startOffset);
    }

    public function getId(): ?int { return $this->id; }
    public function getEvent(): CommunityEvent { return $this->event; }
    public function getTeam(): ?Team { return $this->team; }
    public function getUser(): ?User { return $this->user; }
    public function getStartOffset(): int { return $this->startOffset; }
    public function getFinishedAt(): ?\DateTimeImmutable { return $this->finishedAt; }
    public function setFinishedAt(?\DateTimeImmutable $at): self { $this->finishedAt = $at; return $this; }
    public function isFinished(): bool { return $this->finishedAt !== null; }
    public function getAbandonedAt(): ?\DateTimeImmutable { return $this->abandonedAt; }
    public function setAbandonedAt(?\DateTimeImmutable $at): self { $this->abandonedAt = $at; return $this; }
    public function isAbandoned(): bool { return $this->abandonedAt !== null; }
    /** Encore en course : ni arrivé ni abandonné. */
    public function isRunning(): bool { return $this->finishedAt === null && $this->abandonedAt === null; }
}
