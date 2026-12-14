<?php

namespace App\Entity\Referential;

use Doctrine\ORM\Mapping as ORM;

/**
 * Un type d'objet (Amulette, Coiffe, Épée, Laine…), copié depuis dofusdb : le nom des
 * emplacements de Panoplie. Le super-type regroupe (toutes les armes, tous les anneaux).
 */
#[ORM\Entity]
#[ORM\Table(name: 'dofus_item_type')]
class DofusItemType
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    private int $id;

    #[ORM\Column(name: 'name', type: 'string', length: 100)]
    private string $name;

    #[ORM\Column(name: 'super_type_id', type: 'integer', nullable: true)]
    private ?int $superTypeId = null;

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

    public function getSuperTypeId(): ?int
    {
        return $this->superTypeId;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getSyncedAt(): \DateTimeImmutable
    {
        return $this->syncedAt;
    }
}
