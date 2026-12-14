<?php

namespace App\Entity\Referential;

use Doctrine\ORM\Mapping as ORM;

/**
 * Une panoplie du jeu (Panoplie), copiée depuis dofusdb.
 */
#[ORM\Entity]
#[ORM\Table(name: 'dofus_item_set')]
class DofusItemSet
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    private int $id;

    #[ORM\Column(name: 'name', type: 'string', length: 200)]
    private string $name;

    #[ORM\Column(name: 'item_ids', type: 'json', options: ['jsonb' => true])]
    private array $itemIds = [];

    #[ORM\Column(name: 'level', type: 'smallint', nullable: true)]
    private ?int $level = null;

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

    public function getItemIds(): array
    {
        return $this->itemIds;
    }

    public function setItemIds(array $itemIds): static
    {
        $this->itemIds = $itemIds;

        return $this;
    }

    public function getLevel(): ?int
    {
        return $this->level;
    }

    public function setLevel(?int $level): static
    {
        $this->level = $level;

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
