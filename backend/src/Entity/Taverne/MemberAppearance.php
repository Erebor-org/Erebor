<?php

namespace App\Entity\Taverne;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * L'apparence choisie par un membre (page Apparence) : skin, titre, ornement, accord du titre,
 * favoris, et le choix de masquer son pseudo dans les classements.
 */
#[ORM\Entity]
#[ORM\Table(name: 'member_appearance')]
class MemberAppearance
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /** Une pose du jeu de la classe du principal : « 120_1 » (cosmetics/idles). */
    #[ORM\Column(name: 'skin', type: 'string', length: 16, nullable: true)]
    private ?string $skin = null;

    #[ORM\Column(name: 'title_code', type: 'string', length: 32, nullable: true)]
    private ?string $titleCode = null;

    #[ORM\Column(name: 'ornament_code', type: 'string', length: 32, nullable: true)]
    private ?string $ornamentCode = null;

    #[ORM\Column(name: 'title_gender', type: 'string', length: 1, options: ['default' => 'M'])]
    private string $titleGender = 'M';

    #[ORM\Column(name: 'favorites', type: 'json', options: ['jsonb' => true])]
    private array $favorites = [];

    /** « Un membre d'Erebor » dans les classements. */
    #[ORM\Column(name: 'ladder_hidden', type: 'boolean', options: ['default' => false])]
    private bool $ladderHidden = false;

    #[ORM\Column(name: 'updated_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $user, \DateTimeImmutable $updatedAt)
    {
        $this->user = $user;
        $this->updatedAt = $updatedAt;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getSkin(): ?string
    {
        return $this->skin;
    }

    public function setSkin(?string $skin): static
    {
        $this->skin = $skin;

        return $this;
    }

    public function getTitleCode(): ?string
    {
        return $this->titleCode;
    }

    public function setTitleCode(?string $titleCode): static
    {
        $this->titleCode = $titleCode;

        return $this;
    }

    public function getOrnamentCode(): ?string
    {
        return $this->ornamentCode;
    }

    public function setOrnamentCode(?string $ornamentCode): static
    {
        $this->ornamentCode = $ornamentCode;

        return $this;
    }

    public function getTitleGender(): string
    {
        return $this->titleGender;
    }

    public function setTitleGender(string $titleGender): static
    {
        $this->titleGender = $titleGender;

        return $this;
    }

    public function getFavorites(): array
    {
        return $this->favorites;
    }

    public function setFavorites(array $favorites): static
    {
        $this->favorites = $favorites;

        return $this;
    }

    public function isLadderHidden(): bool
    {
        return $this->ladderHidden;
    }

    public function setLadderHidden(bool $ladderHidden): static
    {
        $this->ladderHidden = $ladderHidden;

        return $this;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }
}
