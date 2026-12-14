<?php

namespace App\Entity\Taverne;

use Doctrine\ORM\Mapping as ORM;

/**
 * Une récompense du catalogue (titre, ornement ou les deux), écrite par `app:taverne:catalogue`
 * depuis RewardCatalog. `condition` = {type, seuil} ; la série dit quelle règle la vérifie.
 */
#[ORM\Entity]
#[ORM\Table(name: 'reward')]
class Reward
{
    #[ORM\Id]
    #[ORM\Column(name: 'code', type: 'string', length: 32)]
    private string $code;

    #[ORM\Column(name: 'series', type: 'string', length: 16)]
    private string $series;

    #[ORM\Column(name: 'tier', type: 'smallint')]
    private int $tier;

    /** Dossier du pack ornaments/{asset_id}/. */
    #[ORM\Column(name: 'ornament_asset_id', type: 'integer', nullable: true)]
    private ?int $ornamentAssetId = null;

    #[ORM\Column(name: 'title_m', type: 'string', length: 80, nullable: true)]
    private ?string $titleM = null;

    #[ORM\Column(name: 'title_f', type: 'string', length: 80, nullable: true)]
    private ?string $titleF = null;

    #[ORM\Column(name: 'rarity', type: 'string', length: 10)]
    private string $rarity;

    #[ORM\Column(name: 'condition', type: 'json', options: ['jsonb' => true])]
    private array $condition = [];

    /** Affichée « ??? » tant qu'elle n'est pas obtenue. */
    #[ORM\Column(name: 'hidden', type: 'boolean', options: ['default' => false])]
    private bool $hidden = false;

    /** Gagnée pour une saison (Gargandyas, Légende) : peut l'être chaque mois. */
    #[ORM\Column(name: 'seasonal', type: 'boolean', options: ['default' => false])]
    private bool $seasonal = false;

    #[ORM\Column(name: 'sort', type: 'integer')]
    private int $sort;

    public function __construct(string $code, string $series, int $tier, string $rarity, int $sort)
    {
        $this->code = $code;
        $this->series = $series;
        $this->tier = $tier;
        $this->rarity = $rarity;
        $this->sort = $sort;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getSeries(): string
    {
        return $this->series;
    }

    public function setSeries(string $series): static
    {
        $this->series = $series;

        return $this;
    }

    public function getTier(): int
    {
        return $this->tier;
    }

    public function setTier(int $tier): static
    {
        $this->tier = $tier;

        return $this;
    }

    public function getOrnamentAssetId(): ?int
    {
        return $this->ornamentAssetId;
    }

    public function setOrnamentAssetId(?int $ornamentAssetId): static
    {
        $this->ornamentAssetId = $ornamentAssetId;

        return $this;
    }

    public function getTitleM(): ?string
    {
        return $this->titleM;
    }

    public function setTitleM(?string $titleM): static
    {
        $this->titleM = $titleM;

        return $this;
    }

    public function getTitleF(): ?string
    {
        return $this->titleF;
    }

    public function setTitleF(?string $titleF): static
    {
        $this->titleF = $titleF;

        return $this;
    }

    public function getRarity(): string
    {
        return $this->rarity;
    }

    public function setRarity(string $rarity): static
    {
        $this->rarity = $rarity;

        return $this;
    }

    public function getCondition(): array
    {
        return $this->condition;
    }

    public function setCondition(array $condition): static
    {
        $this->condition = $condition;

        return $this;
    }

    public function isHidden(): bool
    {
        return $this->hidden;
    }

    public function setHidden(bool $hidden): static
    {
        $this->hidden = $hidden;

        return $this;
    }

    public function isSeasonal(): bool
    {
        return $this->seasonal;
    }

    public function setSeasonal(bool $seasonal): static
    {
        $this->seasonal = $seasonal;

        return $this;
    }

    public function getSort(): int
    {
        return $this->sort;
    }

    public function setSort(int $sort): static
    {
        $this->sort = $sort;

        return $this;
    }
}
