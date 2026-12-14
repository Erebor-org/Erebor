<?php

namespace App\Entity\Referential;

use Doctrine\ORM\Mapping as ORM;

/**
 * Un ornement du jeu, copié depuis dofusdb. `id` est l'id dofusdb (celui des ligues de Kolizéum),
 * `asset_id` le dossier du pack (ornaments/{asset_id}/) et le numéro employé par le catalogue des
 * récompenses.
 */
#[ORM\Entity]
#[ORM\Table(name: 'dofus_ornament')]
#[ORM\Index(name: 'idx_dofus_ornament_asset', columns: ['asset_id'])]
class DofusOrnament
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    private int $id;

    #[ORM\Column(name: 'asset_id', type: 'integer')]
    private int $assetId;

    #[ORM\Column(name: 'icon_id', type: 'integer', nullable: true)]
    private ?int $iconId = null;

    #[ORM\Column(name: 'name', type: 'string', length: 150)]
    private string $name;

    #[ORM\Column(name: 'is_active', type: 'boolean', options: ['default' => true])]
    private bool $isActive;

    #[ORM\Column(name: 'synced_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $syncedAt;

    public function __construct(int $id, int $assetId, string $name, bool $isActive, \DateTimeImmutable $syncedAt)
    {
        $this->id = $id;
        $this->assetId = $assetId;
        $this->name = $name;
        $this->isActive = $isActive;
        $this->syncedAt = $syncedAt;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getAssetId(): int
    {
        return $this->assetId;
    }

    public function setAssetId(int $assetId): static
    {
        $this->assetId = $assetId;

        return $this;
    }

    public function getIconId(): ?int
    {
        return $this->iconId;
    }

    public function setIconId(?int $iconId): static
    {
        $this->iconId = $iconId;

        return $this;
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
