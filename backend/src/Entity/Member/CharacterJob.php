<?php

namespace App\Entity\Member;

use App\Entity\Characters;
use App\Entity\Mule;
use App\Entity\Referential\DofusJob;
use App\Repository\Member\CharacterJobRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un métier d'un personnage joué (le principal ou une mule : exactement un des deux, CHECK en
 * base). L'index (job_id, level DESC) prépare l'annuaire : « qui a Bricoleur 200 ? ».
 */
#[ORM\Entity(repositoryClass: CharacterJobRepository::class)]
#[ORM\Table(name: 'character_job')]
#[ORM\UniqueConstraint(name: 'uniq_character_job_character', columns: ['character_id', 'job_id'])]
#[ORM\UniqueConstraint(name: 'uniq_character_job_mule', columns: ['mule_id', 'job_id'])]
#[ORM\Index(name: 'idx_character_job_job_level', columns: ['job_id', 'level'])]
class CharacterJob
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Characters::class)]
    #[ORM\JoinColumn(name: 'character_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Characters $character = null;

    #[ORM\ManyToOne(targetEntity: Mule::class)]
    #[ORM\JoinColumn(name: 'mule_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Mule $mule = null;

    #[ORM\ManyToOne(targetEntity: DofusJob::class)]
    #[ORM\JoinColumn(name: 'job_id', referencedColumnName: 'id', nullable: false)]
    private DofusJob $job;

    #[ORM\Column(type: 'smallint')]
    private int $level;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(?Characters $character, ?Mule $mule, DofusJob $job, int $level)
    {
        if (($character === null) === ($mule === null)) {
            throw new \InvalidArgumentException('Un métier appartient à un personnage ou à une mule, pas aux deux.');
        }
        $this->character = $character;
        $this->mule = $mule;
        $this->job = $job;
        $this->level = $level;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getCharacter(): ?Characters { return $this->character; }
    public function getMule(): ?Mule { return $this->mule; }
    public function getJob(): DofusJob { return $this->job; }

    public function getLevel(): int { return $this->level; }
    public function setLevel(int $level): self
    {
        if ($level !== $this->level) {
            $this->level = $level;
            $this->updatedAt = new \DateTimeImmutable();
        }

        return $this;
    }

    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
}
