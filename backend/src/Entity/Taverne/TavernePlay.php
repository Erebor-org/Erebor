<?php

namespace App\Entity\Taverne;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une partie : celle du jour (une par membre et par énigme) ou une course libre de 90 s (sans
 * énigme du jour, sans Renommée). Les essais, les retours et l'état de la course sont tenus par
 * le serveur.
 */
#[ORM\Entity]
#[ORM\Table(name: 'taverne_play')]
#[ORM\Index(name: 'idx_taverne_play_ladder', columns: ['game', 'mode', 'difficulty', 'score'])]
#[ORM\Index(name: 'idx_taverne_play_user', columns: ['user_id', 'started_at'])]
#[ORM\Index(name: 'idx_taverne_play_status', columns: ['user_id', 'game', 'status'])]
#[ORM\UniqueConstraint(name: 'uniq_taverne_play_puzzle', columns: ['user_id', 'puzzle_id'])]
class TavernePlay
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: TavernePuzzle::class)]
    #[ORM\JoinColumn(name: 'puzzle_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?TavernePuzzle $puzzle = null;

    #[ORM\Column(name: 'game', type: 'string', length: 16)]
    private string $game;

    #[ORM\Column(name: 'mode', type: 'string', length: 8)]
    private string $mode;

    /** Niveau de Dofusdle ou difficulté du mode libre. */
    #[ORM\Column(name: 'difficulty', type: 'string', length: 10, nullable: true)]
    private ?string $difficulty = null;

    /** EN_COURS, GAGNEE, PERDUE ou ABANDON. */
    #[ORM\Column(name: 'status', type: 'string', length: 8)]
    private string $status;

    /** Les essais et leurs retours, dans l'ordre. */
    #[ORM\Column(name: 'guesses', type: 'json', options: ['jsonb' => true])]
    private array $guesses = [];

    #[ORM\Column(name: 'hints_used', type: 'smallint', options: ['default' => 0])]
    private int $hintsUsed = 0;

    #[ORM\Column(name: 'score', type: 'smallint', options: ['default' => 0])]
    private int $score = 0;

    /** L'état côté serveur (course libre : cible en cours, réponses trouvées). Jamais envoyé tel quel. */
    #[ORM\Column(name: 'state', type: 'json', options: ['jsonb' => true])]
    private array $state = [];

    #[ORM\Column(name: 'started_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(name: 'finished_at', type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    #[ORM\Column(name: 'duration_ms', type: 'integer', nullable: true)]
    private ?int $durationMs = null;

    public function __construct(User $user, string $game, string $mode, string $status, \DateTimeImmutable $startedAt)
    {
        $this->user = $user;
        $this->game = $game;
        $this->mode = $mode;
        $this->status = $status;
        $this->startedAt = $startedAt;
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

    public function getPuzzle(): ?TavernePuzzle
    {
        return $this->puzzle;
    }

    public function setPuzzle(?TavernePuzzle $puzzle): static
    {
        $this->puzzle = $puzzle;

        return $this;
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

    public function getMode(): string
    {
        return $this->mode;
    }

    public function setMode(string $mode): static
    {
        $this->mode = $mode;

        return $this;
    }

    public function getDifficulty(): ?string
    {
        return $this->difficulty;
    }

    public function setDifficulty(?string $difficulty): static
    {
        $this->difficulty = $difficulty;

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

    public function getGuesses(): array
    {
        return $this->guesses;
    }

    public function setGuesses(array $guesses): static
    {
        $this->guesses = $guesses;

        return $this;
    }

    public function getHintsUsed(): int
    {
        return $this->hintsUsed;
    }

    public function setHintsUsed(int $hintsUsed): static
    {
        $this->hintsUsed = $hintsUsed;

        return $this;
    }

    public function getScore(): int
    {
        return $this->score;
    }

    public function setScore(int $score): static
    {
        $this->score = $score;

        return $this;
    }

    public function getState(): array
    {
        return $this->state;
    }

    public function setState(array $state): static
    {
        $this->state = $state;

        return $this;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function setStartedAt(\DateTimeImmutable $startedAt): static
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

    public function getDurationMs(): ?int
    {
        return $this->durationMs;
    }

    public function setDurationMs(?int $durationMs): static
    {
        $this->durationMs = $durationMs;

        return $this;
    }
}
