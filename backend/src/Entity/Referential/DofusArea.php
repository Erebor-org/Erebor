<?php

namespace App\Entity\Referential;

use App\Repository\Referential\DofusAreaRepository;
use Doctrine\ORM\Mapping as ORM;

/** Une zone de Dofus 3 (Astrub, Île de Frigost…), copiée depuis dofusdb (id dofusdb). */
#[ORM\Entity(repositoryClass: DofusAreaRepository::class)]
#[ORM\Table(name: 'dofus_area')]
class DofusArea
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    private int $id;

    #[ORM\Column(type: 'string', length: 150)]
    private string $name;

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

    public function getSyncedAt(): \DateTimeImmutable { return $this->syncedAt; }
    public function setSyncedAt(\DateTimeImmutable $syncedAt): self { $this->syncedAt = $syncedAt; return $this; }
}
