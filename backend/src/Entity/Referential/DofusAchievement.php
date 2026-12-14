<?php

namespace App\Entity\Referential;

use App\Repository\Referential\DofusAchievementRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un succès d'un donjon classique, que l'on peut viser (Duo, challenges…), copié depuis dofusdb
 * (id dofusdb). La simple Victoire n'est jamais enregistrée : voir AchievementRules.
 */
#[ORM\Entity(repositoryClass: DofusAchievementRepository::class)]
#[ORM\Table(name: 'dofus_achievement')]
#[ORM\Index(name: 'idx_dofus_achievement_dungeon', columns: ['dungeon_id'])]
class DofusAchievement
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    private int $id;

    #[ORM\ManyToOne(targetEntity: DofusDungeon::class)]
    #[ORM\JoinColumn(name: 'dungeon_id', referencedColumnName: 'id', nullable: false)]
    private DofusDungeon $dungeon;

    /** Le nom complet de dofusdb, par exemple « Bouftou Royal (Duo) ». */
    #[ORM\Column(type: 'string', length: 255)]
    private string $name;

    /** Le nom affiché : « Duo », ou « Tengu Givrefoux · Duo » dans un donjon à plusieurs boss. */
    #[ORM\Column(type: 'string', length: 255)]
    private string $shortName;

    /** La description du challenge, paramètres remplis, listes à puces mises en ligne. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $challengeId = null;

    #[ORM\Column(type: 'smallint')]
    private int $points = 0;

    /** Icône du jeu : images/achievements/{iconId}.webp du pack dofus-assets. */
    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $iconId = null;

    #[ORM\Column(type: 'smallint')]
    private int $position = 0;

    #[ORM\Column(type: 'boolean')]
    private bool $isActive = true;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $syncedAt;

    public function __construct(int $id, DofusDungeon $dungeon)
    {
        $this->id = $id;
        $this->dungeon = $dungeon;
        $this->syncedAt = new \DateTimeImmutable();
    }

    public function getId(): int { return $this->id; }

    public function getDungeon(): DofusDungeon { return $this->dungeon; }
    public function setDungeon(DofusDungeon $dungeon): self { $this->dungeon = $dungeon; return $this; }

    public function getName(): string { return $this->name; }
    public function setName(string $name): self { $this->name = $name; return $this; }

    public function getShortName(): string { return $this->shortName; }
    public function setShortName(string $shortName): self { $this->shortName = $shortName; return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): self { $this->description = $description; return $this; }

    public function getChallengeId(): ?int { return $this->challengeId; }
    public function setChallengeId(?int $challengeId): self { $this->challengeId = $challengeId; return $this; }

    public function getPoints(): int { return $this->points; }
    public function setPoints(int $points): self { $this->points = $points; return $this; }

    public function getIconId(): ?int { return $this->iconId; }
    public function setIconId(?int $iconId): self { $this->iconId = $iconId; return $this; }

    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): self { $this->position = $position; return $this; }

    public function isActive(): bool { return $this->isActive; }
    public function setIsActive(bool $isActive): self { $this->isActive = $isActive; return $this; }

    public function getSyncedAt(): \DateTimeImmutable { return $this->syncedAt; }
    public function setSyncedAt(\DateTimeImmutable $syncedAt): self { $this->syncedAt = $syncedAt; return $this; }
}
