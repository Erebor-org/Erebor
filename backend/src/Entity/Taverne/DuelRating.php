<?php

namespace App\Entity\Taverne;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * La cote Elo d'un membre pour un duel et une saison (départ 1 200, remise à 1 200 chaque mois :
 * la saison passée reste ici).
 */
#[ORM\Entity]
#[ORM\Table(name: 'duel_rating')]
class DuelRating
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Id]
    #[ORM\Column(name: 'game', type: 'string', length: 8)]
    private string $game;

    #[ORM\Id]
    #[ORM\Column(name: 'season', type: 'string', length: 7)]
    private string $season;

    #[ORM\Column(name: 'elo', type: 'integer', options: ['default' => 1200])]
    private int $elo = 1200;

    #[ORM\Column(name: 'wins', type: 'integer', options: ['default' => 0])]
    private int $wins = 0;

    #[ORM\Column(name: 'losses', type: 'integer', options: ['default' => 0])]
    private int $losses = 0;

    #[ORM\Column(name: 'peak', type: 'integer', options: ['default' => 1200])]
    private int $peak = 1200;

    public function __construct(User $user, string $game, string $season)
    {
        $this->user = $user;
        $this->game = $game;
        $this->season = $season;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getGame(): string
    {
        return $this->game;
    }

    public function getSeason(): string
    {
        return $this->season;
    }

    public function getElo(): int
    {
        return $this->elo;
    }

    public function setElo(int $elo): static
    {
        $this->elo = $elo;

        return $this;
    }

    public function getWins(): int
    {
        return $this->wins;
    }

    public function setWins(int $wins): static
    {
        $this->wins = $wins;

        return $this;
    }

    public function getLosses(): int
    {
        return $this->losses;
    }

    public function setLosses(int $losses): static
    {
        $this->losses = $losses;

        return $this;
    }

    public function getPeak(): int
    {
        return $this->peak;
    }

    public function setPeak(int $peak): static
    {
        $this->peak = $peak;

        return $this;
    }
}
