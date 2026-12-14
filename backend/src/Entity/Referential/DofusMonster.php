<?php

namespace App\Entity\Referential;

use Doctrine\ORM\Mapping as ORM;

/**
 * Un monstre du bestiaire (Dofusdle, Avis de recherche, Chaîne de zone), copié depuis dofusdb.
 * `type` et `is_visible` sont calculés à la synchro (MonsterRules) ; l'image est
 * images/monsters/{gfx_id}.webp du pack, jamais une adresse dofusdb.
 */
#[ORM\Entity]
#[ORM\Table(name: 'dofus_monster')]
#[ORM\Index(name: 'idx_dofus_monster_type', columns: ['type', 'is_visible'])]
#[ORM\Index(name: 'idx_dofus_monster_race', columns: ['race_id'])]
class DofusMonster
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    private int $id;

    #[ORM\Column(name: 'name', type: 'string', length: 150)]
    private string $name;

    #[ORM\Column(name: 'gfx_id', type: 'integer', nullable: true)]
    private ?int $gfxId = null;

    #[ORM\Column(name: 'race_id', type: 'integer', nullable: true)]
    private ?int $raceId = null;

    #[ORM\Column(name: 'super_race_id', type: 'integer', nullable: true)]
    private ?int $superRaceId = null;

    /** Le niveau du plus petit grade. */
    #[ORM\Column(name: 'level_min', type: 'smallint', nullable: true)]
    private ?int $levelMin = null;

    #[ORM\Column(name: 'level_max', type: 'smallint', nullable: true)]
    private ?int $levelMax = null;

    /** ARCHI, AVIS, BOSS, QUETE ou MONSTRE (TaverneVocabulary::MONSTER_TYPES). */
    #[ORM\Column(name: 'type', type: 'string', length: 8)]
    private string $type;

    /** Les zones (dofus_area) de ses sous-zones. */
    #[ORM\Column(name: 'area_ids', type: 'json', options: ['jsonb' => true])]
    private array $areaIds = [];

    #[ORM\Column(name: 'subarea_ids', type: 'json', options: ['jsonb' => true])]
    private array $subareaIds = [];

    /** Le donjon dont il est le boss, s'il y en a un. */
    #[ORM\Column(name: 'dungeon_id', type: 'integer', nullable: true)]
    private ?int $dungeonId = null;

    /** Les ids des objets qu'il laisse (Avis de recherche). */
    #[ORM\Column(name: 'drops', type: 'json', options: ['jsonb' => true])]
    private array $drops = [];

    /** Montré dans le bestiaire, avec au moins un grade et une image dans le pack : seuls ceux-là sont tirés. */
    #[ORM\Column(name: 'is_visible', type: 'boolean')]
    private bool $isVisible;

    #[ORM\Column(name: 'is_active', type: 'boolean', options: ['default' => true])]
    private bool $isActive;

    #[ORM\Column(name: 'synced_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $syncedAt;

    public function __construct(int $id, string $name, string $type, bool $isVisible, bool $isActive, \DateTimeImmutable $syncedAt)
    {
        $this->id = $id;
        $this->name = $name;
        $this->type = $type;
        $this->isVisible = $isVisible;
        $this->isActive = $isActive;
        $this->syncedAt = $syncedAt;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getGfxId(): ?int
    {
        return $this->gfxId;
    }

    public function setGfxId(?int $gfxId): static
    {
        $this->gfxId = $gfxId;

        return $this;
    }

    public function getRaceId(): ?int
    {
        return $this->raceId;
    }

    public function setRaceId(?int $raceId): static
    {
        $this->raceId = $raceId;

        return $this;
    }

    public function getSuperRaceId(): ?int
    {
        return $this->superRaceId;
    }

    public function setSuperRaceId(?int $superRaceId): static
    {
        $this->superRaceId = $superRaceId;

        return $this;
    }

    public function getLevelMin(): ?int
    {
        return $this->levelMin;
    }

    public function setLevelMin(?int $levelMin): static
    {
        $this->levelMin = $levelMin;

        return $this;
    }

    public function getLevelMax(): ?int
    {
        return $this->levelMax;
    }

    public function setLevelMax(?int $levelMax): static
    {
        $this->levelMax = $levelMax;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getAreaIds(): array
    {
        return $this->areaIds;
    }

    public function setAreaIds(array $areaIds): static
    {
        $this->areaIds = $areaIds;

        return $this;
    }

    public function getSubareaIds(): array
    {
        return $this->subareaIds;
    }

    public function setSubareaIds(array $subareaIds): static
    {
        $this->subareaIds = $subareaIds;

        return $this;
    }

    public function getDungeonId(): ?int
    {
        return $this->dungeonId;
    }

    public function setDungeonId(?int $dungeonId): static
    {
        $this->dungeonId = $dungeonId;

        return $this;
    }

    public function getDrops(): array
    {
        return $this->drops;
    }

    public function setDrops(array $drops): static
    {
        $this->drops = $drops;

        return $this;
    }

    public function isVisible(): bool
    {
        return $this->isVisible;
    }

    public function setVisible(bool $isVisible): static
    {
        $this->isVisible = $isVisible;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function getSyncedAt(): \DateTimeImmutable
    {
        return $this->syncedAt;
    }

    public function setSyncedAt(\DateTimeImmutable $syncedAt): static
    {
        $this->syncedAt = $syncedAt;

        return $this;
    }
}
