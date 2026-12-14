<?php

namespace App\Entity\Taverne;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un duel (Mêlée de sorts, Chaîne de zone). Le temps réel arrive avec la PR 10c ; la table est
 * posée dès la 10a.
 */
#[ORM\Entity]
#[ORM\Table(name: 'duel_match')]
#[ORM\Index(name: 'idx_duel_match_season', columns: ['game', 'season'])]
class DuelMatch
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'game', type: 'string', length: 8)]
    private string $game;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'player_a_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $playerA;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'player_b_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $playerB;

    #[ORM\Column(name: 'status', type: 'string', length: 8)]
    private string $status;

    #[ORM\Column(name: 'rounds', type: 'json', options: ['jsonb' => true])]
    private array $rounds = [];

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'winner_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $winner = null;

    #[ORM\Column(name: 'elo_a_before', type: 'integer', nullable: true)]
    private ?int $eloABefore = null;

    #[ORM\Column(name: 'elo_b_before', type: 'integer', nullable: true)]
    private ?int $eloBBefore = null;

    #[ORM\Column(name: 'elo_delta', type: 'integer', nullable: true)]
    private ?int $eloDelta = null;

    #[ORM\Column(name: 'season', type: 'string', length: 7)]
    private string $season;

    #[ORM\Column(name: 'started_at', type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(name: 'finished_at', type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    public function __construct(string $game, User $playerA, User $playerB, string $status, string $season)
    {
        $this->game = $game;
        $this->playerA = $playerA;
        $this->playerB = $playerB;
        $this->status = $status;
        $this->season = $season;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGame(): string
    {
        return $this->game;
    }

    public function setGame(string $game): static
    {
        $this->game = $game;

        return $this;
    }

    public function getPlayerA(): User
    {
        return $this->playerA;
    }

    public function setPlayerA(User $playerA): static
    {
        $this->playerA = $playerA;

        return $this;
    }

    public function getPlayerB(): User
    {
        return $this->playerB;
    }

    public function setPlayerB(User $playerB): static
    {
        $this->playerB = $playerB;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getRounds(): array
    {
        return $this->rounds;
    }

    public function setRounds(array $rounds): static
    {
        $this->rounds = $rounds;

        return $this;
    }

    public function getWinner(): ?User
    {
        return $this->winner;
    }

    public function setWinner(?User $winner): static
    {
        $this->winner = $winner;

        return $this;
    }

    public function getEloABefore(): ?int
    {
        return $this->eloABefore;
    }

    public function setEloABefore(?int $eloABefore): static
    {
        $this->eloABefore = $eloABefore;

        return $this;
    }

    public function getEloBBefore(): ?int
    {
        return $this->eloBBefore;
    }

    public function setEloBBefore(?int $eloBBefore): static
    {
        $this->eloBBefore = $eloBBefore;

        return $this;
    }

    public function getEloDelta(): ?int
    {
        return $this->eloDelta;
    }

    public function setEloDelta(?int $eloDelta): static
    {
        $this->eloDelta = $eloDelta;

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

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function setStartedAt(?\DateTimeImmutable $startedAt): static
    {
        $this->startedAt = $startedAt;

        return $this;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function setFinishedAt(?\DateTimeImmutable $finishedAt): static
    {
        $this->finishedAt = $finishedAt;

        return $this;
    }
}
