<?php

namespace App\Entity\Events;

use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une étape de la course d'orientation (lot 12.2, spec 12.2 § 2) : un personnage placé en jeu par
 * un donneur, avec l'indice qui y mène. La dernière position est l'arrivée.
 *
 * Secrets (spec § 6) : `clue`, `backup_clue` et `zone` ne partent que vers le coureur qui a atteint
 * l'étape ; `password` vers le donneur de l'étape et les gestionnaires ; `place`, `map_x/y` et
 * `answer` sont publics seulement après la publication des résultats, si le parcours est dévoilé.
 * Seul CourseView les lit pour une réponse : jamais de sérialisation de l'entité.
 *
 * Le mot de passe est en clair (réponse 1 de l'étape 0) : le donneur doit le lire.
 */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_course_step')]
#[ORM\UniqueConstraint(name: 'uniq_community_event_course_step_position', columns: ['event_id', 'position'])]
class CourseStep
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CommunityEvent::class)]
    #[ORM\JoinColumn(name: 'event_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CommunityEvent $event;

    /** 1, 2, 3… dans l'ordre du parcours. */
    #[ORM\Column(type: 'smallint')]
    private int $position;

    #[ORM\Column(type: 'string', length: V::COURSE_CHARACTER_MAX)]
    private string $characterName;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'holder_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $holder = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $mapX = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $mapY = null;

    #[ORM\Column(type: 'string', length: V::COURSE_PLACE_MAX, nullable: true)]
    private ?string $place = null;

    #[ORM\Column(type: 'string', length: V::COURSE_CLUE_MAX, nullable: true)]
    private ?string $clue = null;

    #[ORM\Column(type: 'string', length: V::COURSE_CLUE_MAX, nullable: true)]
    private ?string $backupClue = null;

    #[ORM\Column(type: 'string', length: V::COURSE_ZONE_MAX, nullable: true)]
    private ?string $zone = null;

    #[ORM\Column(type: 'string', length: V::COURSE_ANSWER_MAX, nullable: true)]
    private ?string $answer = null;

    #[ORM\Column(type: 'string', length: V::COURSE_PASSWORD_MAX, nullable: true)]
    private ?string $password = null;

    public function __construct(CommunityEvent $event, int $position, string $characterName)
    {
        $this->event = $event;
        $this->position = $position;
        $this->characterName = $characterName;
    }

    public function getId(): ?int { return $this->id; }
    public function getEvent(): CommunityEvent { return $this->event; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): self { $this->position = $position; return $this; }
    public function getCharacterName(): string { return $this->characterName; }
    public function setCharacterName(string $name): self { $this->characterName = $name; return $this; }
    public function getHolder(): ?User { return $this->holder; }
    public function setHolder(?User $holder): self { $this->holder = $holder; return $this; }
    public function isHeldBy(User $user): bool { return $this->holder !== null && $this->holder->getId() === $user->getId(); }
    public function getMapX(): ?int { return $this->mapX; }
    public function getMapY(): ?int { return $this->mapY; }
    public function setMap(?int $x, ?int $y): self { $this->mapX = $x; $this->mapY = $y; return $this; }
    public function getPlace(): ?string { return $this->place; }
    public function setPlace(?string $place): self { $this->place = $place; return $this; }
    public function getClue(): ?string { return $this->clue; }
    public function setClue(?string $clue): self { $this->clue = $clue; return $this; }
    public function getBackupClue(): ?string { return $this->backupClue; }
    public function setBackupClue(?string $clue): self { $this->backupClue = $clue; return $this; }
    public function getZone(): ?string { return $this->zone; }
    public function setZone(?string $zone): self { $this->zone = $zone; return $this; }
    public function getAnswer(): ?string { return $this->answer; }
    public function setAnswer(?string $answer): self { $this->answer = $answer; return $this; }
    public function getPassword(): ?string { return $this->password; }
    public function setPassword(?string $password): self { $this->password = $password; return $this; }
}
