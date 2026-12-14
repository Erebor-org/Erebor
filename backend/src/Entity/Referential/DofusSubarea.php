<?php

namespace App\Entity\Referential;

use Doctrine\ORM\Mapping as ORM;

/**
 * Une sous-zone du jeu (colonne Zone de Dofusdle), copiée depuis dofusdb (id dofusdb). Sa zone
 * est `dofus_area` (colonne Région).
 */
#[ORM\Entity]
#[ORM\Table(name: 'dofus_subarea')]
#[ORM\Index(name: 'idx_dofus_subarea_area', columns: ['area_id'])]
class DofusSubarea
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    private int $id;

    #[ORM\Column(name: 'name', type: 'string', length: 150)]
    private string $name;

    #[ORM\Column(name: 'area_id', type: 'integer', nullable: true)]
    private ?int $areaId = null;

    #[ORM\Column(name: 'is_active', type: 'boolean', options: ['default' => true])]
    private bool $isActive;

    #[ORM\Column(name: 'synced_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $syncedAt;

    public function __construct(int $id, string $name, bool $isActive, \DateTimeImmutable $syncedAt)
    {
        $this->id = $id;
        $this->name = $name;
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

    public function getAreaId(): ?int
    {
        return $this->areaId;
    }

    public function setAreaId(?int $areaId): static
    {
        $this->areaId = $areaId;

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
