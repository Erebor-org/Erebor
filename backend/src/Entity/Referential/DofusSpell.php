<?php

namespace App\Entity\Referential;

use Doctrine\ORM\Mapping as ORM;

/**
 * Un sort de classe (Sortdle, Mêlée de sorts), copié depuis dofusdb. L'icône est
 * images/spells/sort_{icon_id}.webp du pack.
 */
#[ORM\Entity]
#[ORM\Table(name: 'dofus_spell')]
#[ORM\Index(name: 'idx_dofus_spell_breed', columns: ['breed_id'])]
class DofusSpell
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    private int $id;

    #[ORM\Column(name: 'name', type: 'string', length: 150)]
    private string $name;

    #[ORM\Column(name: 'icon_id', type: 'integer', nullable: true)]
    private ?int $iconId = null;

    #[ORM\Column(name: 'breed_id', type: 'integer', nullable: true)]
    private ?int $breedId = null;

    #[ORM\Column(name: 'description', type: 'text', nullable: true)]
    private ?string $description = null;

    /** Au grade 1 : le coût en PA (indice de Sortdle). */
    #[ORM\Column(name: 'ap_cost', type: 'smallint', nullable: true)]
    private ?int $apCost = null;

    /** Le niveau du personnage auquel le sort s'obtient. */
    #[ORM\Column(name: 'min_level', type: 'smallint', nullable: true)]
    private ?int $minLevel = null;

    /** Le rang du sort dans sa classe (1 à 22) : Sortdle Facile prend les 11 premiers. */
    #[ORM\Column(name: 'spell_order', type: 'smallint', nullable: true)]
    private ?int $spellOrder = null;

    /** Les éléments de dommages au grade 1 (« Terre », « Feu »…), vide pour un sort sans dommages. */
    #[ORM\Column(name: 'elements', type: 'json', options: ['jsonb' => true, 'default' => '[]'])]
    private array $elements = [];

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

    public function getIconId(): ?int
    {
        return $this->iconId;
    }

    public function setIconId(?int $iconId): static
    {
        $this->iconId = $iconId;

        return $this;
    }

    public function getBreedId(): ?int
    {
        return $this->breedId;
    }

    public function setBreedId(?int $breedId): static
    {
        $this->breedId = $breedId;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getApCost(): ?int
    {
        return $this->apCost;
    }

    public function getMinLevel(): ?int
    {
        return $this->minLevel;
    }

    public function getSpellOrder(): ?int
    {
        return $this->spellOrder;
    }

    /** @return string[] */
    public function getElements(): array
    {
        return $this->elements;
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
