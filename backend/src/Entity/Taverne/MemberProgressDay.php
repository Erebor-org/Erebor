<?php

namespace App\Entity\Taverne;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Les cumuls d'un membre à la fin d'un jour de Paris (courbe de progression), écrits chaque nuit.
 */
#[ORM\Entity]
#[ORM\Table(name: 'member_progress_day')]
class MemberProgressDay
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Id]
    #[ORM\Column(name: 'day', type: 'date_immutable')]
    private \DateTimeImmutable $day;

    #[ORM\Column(name: 'renown_games', type: 'integer')]
    private int $renownGames;

    #[ORM\Column(name: 'renown_help', type: 'integer')]
    private int $renownHelp;

    #[ORM\Column(name: 'days_played', type: 'integer')]
    private int $daysPlayed;

    #[ORM\Column(name: 'rewards_count', type: 'integer')]
    private int $rewardsCount;

    public function __construct(User $user, \DateTimeImmutable $day, int $renownGames, int $renownHelp, int $daysPlayed, int $rewardsCount)
    {
        $this->user = $user;
        $this->day = $day;
        $this->renownGames = $renownGames;
        $this->renownHelp = $renownHelp;
        $this->daysPlayed = $daysPlayed;
        $this->rewardsCount = $rewardsCount;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getDay(): \DateTimeImmutable
    {
        return $this->day;
    }

    public function getRenownGames(): int
    {
        return $this->renownGames;
    }

    public function setRenownGames(int $renownGames): static
    {
        $this->renownGames = $renownGames;

        return $this;
    }

    public function getRenownHelp(): int
    {
        return $this->renownHelp;
    }

    public function setRenownHelp(int $renownHelp): static
    {
        $this->renownHelp = $renownHelp;

        return $this;
    }

    public function getDaysPlayed(): int
    {
        return $this->daysPlayed;
    }

    public function setDaysPlayed(int $daysPlayed): static
    {
        $this->daysPlayed = $daysPlayed;

        return $this;
    }

    public function getRewardsCount(): int
    {
        return $this->rewardsCount;
    }

    public function setRewardsCount(int $rewardsCount): static
    {
        $this->rewardsCount = $rewardsCount;

        return $this;
    }
}
