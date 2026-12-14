<?php

namespace App\Entity\Taverne;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une récompense obtenue. `season` est vide sauf pour une récompense de saison, que l'on peut
 * obtenir une fois par mois.
 */
#[ORM\Entity]
#[ORM\Table(name: 'member_reward')]
#[ORM\Index(name: 'idx_member_reward_code', columns: ['reward_code'])]
#[ORM\UniqueConstraint(name: 'uniq_member_reward', columns: ['user_id', 'reward_code', 'season'])]
class MemberReward
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Reward::class)]
    #[ORM\JoinColumn(name: 'reward_code', referencedColumnName: 'code', nullable: false, onDelete: 'CASCADE')]
    private Reward $reward;

    #[ORM\Column(name: 'season', type: 'string', length: 7, options: ['default' => ''])]
    private string $season = '';

    #[ORM\Column(name: 'obtained_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $obtainedAt;

    public function __construct(User $user, Reward $reward, \DateTimeImmutable $obtainedAt)
    {
        $this->user = $user;
        $this->reward = $reward;
        $this->obtainedAt = $obtainedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getReward(): Reward
    {
        return $this->reward;
    }

    public function setReward(Reward $reward): static
    {
        $this->reward = $reward;

        return $this;
    }

    public function getSeason(): string
    {
        return $this->season;
    }

    public function setSeason(string $season): static
    {
        $this->season = $season;

        return $this;
    }

    public function getObtainedAt(): \DateTimeImmutable
    {
        return $this->obtainedAt;
    }

    public function setObtainedAt(\DateTimeImmutable $obtainedAt): static
    {
        $this->obtainedAt = $obtainedAt;

        return $this;
    }
}
