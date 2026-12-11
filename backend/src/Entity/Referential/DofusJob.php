<?php

namespace App\Entity\Referential;

use App\Repository\Referential\DofusJobRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un métier de Dofus 3, copié depuis dofusdb par `app:dofusdb:sync` (l'id est celui de dofusdb).
 * La catégorie et le métier d'artisanat lié ne viennent pas de dofusdb : voir JobCatalog.
 */
#[ORM\Entity(repositoryClass: DofusJobRepository::class)]
#[ORM\Table(name: 'dofus_job')]
#[ORM\Index(name: 'idx_dofus_job_category', columns: ['category'])]
class DofusJob
{
    public const RECOLTE = 'RECOLTE';
    public const ARTISANAT = 'ARTISANAT';
    public const FORGEMAGIE = 'FORGEMAGIE';
    public const ELEVAGE = 'ELEVAGE';
    public const CATEGORIES = [self::RECOLTE, self::ARTISANAT, self::FORGEMAGIE, self::ELEVAGE];

    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    private int $id;

    #[ORM\Column(type: 'string', length: 100)]
    private string $name;

    /** Null pour un métier inconnu de JobCatalog (enregistré inactif). */
    #[ORM\Column(type: 'string', length: 16, nullable: true)]
    private ?string $category = null;

    /** Pour un métier de forgemagie : le métier d'artisanat dont il améliore les objets. */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'craft_job_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?DofusJob $craftJob = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $iconId = null;

    #[ORM\Column(type: 'smallint')]
    private int $position = 0;

    #[ORM\Column(type: 'boolean')]
    private bool $isActive = true;

    /** Date du dernier changement venu de dofusdb (création, mise à jour ou désactivation). */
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

    public function getCategory(): ?string { return $this->category; }
    public function setCategory(?string $category): self { $this->category = $category; return $this; }

    public function getCraftJob(): ?DofusJob { return $this->craftJob; }
    public function setCraftJob(?DofusJob $craftJob): self { $this->craftJob = $craftJob; return $this; }

    public function getIconId(): ?int { return $this->iconId; }
    public function setIconId(?int $iconId): self { $this->iconId = $iconId; return $this; }

    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): self { $this->position = $position; return $this; }

    public function isActive(): bool { return $this->isActive; }
    public function setIsActive(bool $isActive): self { $this->isActive = $isActive; return $this; }

    public function getSyncedAt(): \DateTimeImmutable { return $this->syncedAt; }
    public function setSyncedAt(\DateTimeImmutable $syncedAt): self { $this->syncedAt = $syncedAt; return $this; }
}
