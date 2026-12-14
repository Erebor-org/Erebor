<?php

namespace App\Entity\Taverne;

use Doctrine\ORM\Mapping as ORM;

/**
 * La rareté réelle d'une récompense : la part des membres actifs qui l'ont (recalculée chaque
 * nuit).
 */
#[ORM\Entity]
#[ORM\Table(name: 'reward_rarity')]
class RewardRarity
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Reward::class)]
    #[ORM\JoinColumn(name: 'reward_code', referencedColumnName: 'code', nullable: false, onDelete: 'CASCADE')]
    private Reward $reward;

    #[ORM\Column(name: 'owners', type: 'integer')]
    private int $owners;

    #[ORM\Column(name: 'active_members', type: 'integer')]
    private int $activeMembers;

    #[ORM\Column(name: 'pct', type: 'float')]
    private float $pct;

    #[ORM\Column(name: 'computed_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $computedAt;

    public function __construct(Reward $reward, int $owners, int $activeMembers, float $pct, \DateTimeImmutable $computedAt)
    {
        $this->reward = $reward;
        $this->owners = $owners;
        $this->activeMembers = $activeMembers;
        $this->pct = $pct;
        $this->computedAt = $computedAt;
    }

    public function getReward(): Reward
    {
        return $this->reward;
    }

    public function getOwners(): int
    {
        return $this->owners;
    }

    public function setOwners(int $owners): static
    {
        $this->owners = $owners;

        return $this;
    }

    public function getActiveMembers(): int
    {
        return $this->activeMembers;
    }

    public function setActiveMembers(int $activeMembers): static
    {
        $this->activeMembers = $activeMembers;

        return $this;
    }

    public function getPct(): float
    {
        return $this->pct;
    }

    public function setPct(float $pct): static
    {
        $this->pct = $pct;

        return $this;
    }

    public function getComputedAt(): \DateTimeImmutable
    {
        return $this->computedAt;
    }

    public function setComputedAt(\DateTimeImmutable $computedAt): static
    {
        $this->computedAt = $computedAt;

        return $this;
    }
}
