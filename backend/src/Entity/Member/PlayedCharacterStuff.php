<?php

namespace App\Entity\Member;

use App\Repository\Member\PlayedCharacterStuffRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un stuff Dofusbook d'un personnage joué (lot 08.1, spec 08.1 § 1) : un nom court et un lien
 * dofusbook.net ou d-bk.net. Au plus 5 par personnage, dont un seul mis en avant (index unique
 * partiel en base, vérifié aussi par MemberStuffService).
 *
 * Pend du profil du personnage joué, pas du personnage : le profil suit déjà le personnage lors de
 * l'échange principal ↔ mule (CharactersController::performSwitch), ses stuffs avec lui.
 */
#[ORM\Entity(repositoryClass: PlayedCharacterStuffRepository::class)]
#[ORM\Table(name: 'played_character_stuff')]
#[ORM\Index(name: 'idx_played_character_stuff_position', columns: ['profile_id', 'position'])]
#[ORM\UniqueConstraint(name: 'uniq_played_character_stuff_featured', columns: ['profile_id'], options: ['where' => 'is_featured'])]
class PlayedCharacterStuff
{
    public const MAX_PER_CHARACTER = 5;
    public const LABEL_MAX = 60;
    /** Le nom des liens repris du lot 08 et de ceux saisis dans le parcours (décision du 21 décembre 2026). */
    public const DEFAULT_LABEL = 'Mon stuff';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: PlayedCharacterProfile::class, inversedBy: 'stuffs')]
    #[ORM\JoinColumn(name: 'profile_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private PlayedCharacterProfile $profile;

    #[ORM\Column(type: 'string', length: 60)]
    private string $label;

    #[ORM\Column(type: 'string', length: 255)]
    private string $url;

    #[ORM\Column(name: 'is_featured', type: 'boolean')]
    private bool $featured = false;

    #[ORM\Column(type: 'smallint')]
    private int $position = 0;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(PlayedCharacterProfile $profile, string $label, string $url)
    {
        $this->profile = $profile;
        $this->label = $label;
        $this->url = $url;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): ?int { return $this->id; }
    public function getProfile(): PlayedCharacterProfile { return $this->profile; }

    public function getLabel(): string { return $this->label; }
    public function setLabel(string $label): self { $this->label = $label; return $this->touch(); }

    public function getUrl(): string { return $this->url; }
    public function setUrl(string $url): self { $this->url = $url; return $this->touch(); }

    public function isFeatured(): bool { return $this->featured; }
    public function setFeatured(bool $featured): self { $this->featured = $featured; return $this->touch(); }

    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): self { $this->position = $position; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    private function touch(): self
    {
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }
}
