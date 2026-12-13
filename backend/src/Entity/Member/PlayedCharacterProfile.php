<?php

namespace App\Entity\Member;

use App\Entity\Characters;
use App\Entity\Mule;
use App\Repository\Member\PlayedCharacterProfileRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ce qu'un membre dit d'un de ses personnages joués (le principal ou une mule) : niveau,
 * éléments, lien Dofusbook. Exactement un des deux liens est rempli (CHECK en base).
 * Suit le personnage lors de l'échange principal ↔ mule (CharactersController::performSwitch).
 */
#[ORM\Entity(repositoryClass: PlayedCharacterProfileRepository::class)]
#[ORM\Table(name: 'played_character_profile')]
class PlayedCharacterProfile
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Characters::class)]
    #[ORM\JoinColumn(name: 'character_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Characters $character = null;

    #[ORM\OneToOne(targetEntity: Mule::class)]
    #[ORM\JoinColumn(name: 'mule_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Mule $mule = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $level = null;

    /** @var string[] TERRE, FEU, EAU, AIR, NEUTRE */
    #[ORM\Column(type: 'json', options: ['jsonb' => true])]
    private array $elements = [];

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $dofusbookUrl = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    private function __construct()
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public static function forCharacter(Characters $character): self
    {
        $p = new self();
        $p->character = $character;

        return $p;
    }

    public static function forMule(Mule $mule): self
    {
        $p = new self();
        $p->mule = $mule;

        return $p;
    }

    public function getId(): ?int { return $this->id; }
    public function getCharacter(): ?Characters { return $this->character; }
    public function getMule(): ?Mule { return $this->mule; }

    public function getLevel(): ?int { return $this->level; }
    public function setLevel(?int $level): self { $this->level = $level; return $this->touch(); }

    /** @return string[] */
    public function getElements(): array { return $this->elements; }
    /** @param string[] $elements */
    public function setElements(array $elements): self { $this->elements = array_values($elements); return $this->touch(); }

    public function getDofusbookUrl(): ?string { return $this->dofusbookUrl; }
    public function setDofusbookUrl(?string $url): self { $this->dofusbookUrl = $url; return $this->touch(); }

    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    private function touch(): self
    {
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }
}
