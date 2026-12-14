<?php

namespace App\Entity\Referential;

use App\Repository\Referential\DofusDungeonRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un donjon de Dofus 3, copié depuis dofusdb (id dofusdb). Le site ne montre que les donjons
 * CLASSIQUE ; les Expéditions, les donjons « (Aventure) » et ceux d'événement sont gardés pour
 * calculer `hasExpedition` et pointer vers leur donjon de base.
 */
#[ORM\Entity(repositoryClass: DofusDungeonRepository::class)]
#[ORM\Table(name: 'dofus_dungeon')]
#[ORM\Index(name: 'idx_dofus_dungeon_kind_level', columns: ['kind', 'optimal_level'])]
#[ORM\Index(name: 'idx_dofus_dungeon_area', columns: ['area_id'])]
class DofusDungeon
{
    public const CLASSIQUE = 'CLASSIQUE';
    public const EXPEDITION = 'EXPEDITION';
    public const AVENTURE = 'AVENTURE';
    public const EVENEMENT = 'EVENEMENT';
    public const KINDS = [self::CLASSIQUE, self::EXPEDITION, self::AVENTURE, self::EVENEMENT];

    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    private int $id;

    #[ORM\Column(type: 'string', length: 150)]
    private string $name;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $slug = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $optimalLevel = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $minLevel = null;

    #[ORM\ManyToOne(targetEntity: DofusArea::class)]
    #[ORM\JoinColumn(name: 'area_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?DofusArea $area = null;

    #[ORM\Column(type: 'string', length: 16)]
    private string $kind = self::CLASSIQUE;

    /** Pour une Expédition ou un donjon « (Aventure) » : le donjon classique du même nom. */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'base_dungeon_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?DofusDungeon $baseDungeon = null;

    #[ORM\Column(type: 'boolean')]
    private bool $hasExpedition = false;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $bossMonsterId = null;

    #[ORM\Column(type: 'string', length: 150, nullable: true)]
    private ?string $bossName = null;

    /** Image du boss : images/monsters/{bossGfxId}.webp du pack (secours : frontend/public/img/donjons/{bossGfxId}.png). */
    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $bossGfxId = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isActive = true;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $syncedAt;

    public function __construct(int $id)
    {
        $this->id = $id;
        $this->syncedAt = new \DateTimeImmutable();
    }

    public function getId(): int { return $this->id; }

    public function getName(): string { return $this->name; }
    public function setName(string $name): self { $this->name = $name; return $this; }

    public function getSlug(): ?string { return $this->slug; }
    public function setSlug(?string $slug): self { $this->slug = $slug; return $this; }

    public function getOptimalLevel(): ?int { return $this->optimalLevel; }
    public function setOptimalLevel(?int $optimalLevel): self { $this->optimalLevel = $optimalLevel; return $this; }

    public function getMinLevel(): ?int { return $this->minLevel; }
    public function setMinLevel(?int $minLevel): self { $this->minLevel = $minLevel; return $this; }

    public function getArea(): ?DofusArea { return $this->area; }
    public function setArea(?DofusArea $area): self { $this->area = $area; return $this; }

    public function getKind(): string { return $this->kind; }
    public function setKind(string $kind): self { $this->kind = $kind; return $this; }

    public function getBaseDungeon(): ?DofusDungeon { return $this->baseDungeon; }
    public function setBaseDungeon(?DofusDungeon $baseDungeon): self { $this->baseDungeon = $baseDungeon; return $this; }

    public function hasExpedition(): bool { return $this->hasExpedition; }
    public function setHasExpedition(bool $hasExpedition): self { $this->hasExpedition = $hasExpedition; return $this; }

    public function getBossMonsterId(): ?int { return $this->bossMonsterId; }
    public function setBossMonsterId(?int $bossMonsterId): self { $this->bossMonsterId = $bossMonsterId; return $this; }

    public function getBossName(): ?string { return $this->bossName; }
    public function setBossName(?string $bossName): self { $this->bossName = $bossName; return $this; }

    public function getBossGfxId(): ?int { return $this->bossGfxId; }
    public function setBossGfxId(?int $bossGfxId): self { $this->bossGfxId = $bossGfxId; return $this; }

    public function isActive(): bool { return $this->isActive; }
    public function setIsActive(bool $isActive): self { $this->isActive = $isActive; return $this; }

    public function getSyncedAt(): \DateTimeImmutable { return $this->syncedAt; }
    public function setSyncedAt(\DateTimeImmutable $syncedAt): self { $this->syncedAt = $syncedAt; return $this; }
}
