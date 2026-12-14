<?php

namespace App\Entity\Taverne;

use Doctrine\ORM\Mapping as ORM;

/**
 * Une énigme du jour (spec 10, § 3) : un jeu, un niveau (NORMAL ou EXPERT pour Dofusdle, NORMAL
 * pour les jeux à un seul niveau), un jour de Paris. `answer_ref` et `data` ne quittent jamais le
 * serveur avant la fin de la partie du membre.
 */
#[ORM\Entity]
#[ORM\Table(name: 'taverne_puzzle')]
#[ORM\Index(name: 'idx_taverne_puzzle_day', columns: ['day'])]
#[ORM\UniqueConstraint(name: 'uniq_taverne_puzzle_day', columns: ['game', 'level', 'day'])]
class TavernePuzzle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'game', type: 'string', length: 16)]
    private string $game;

    #[ORM\Column(name: 'level', type: 'string', length: 8)]
    private string $level;

    #[ORM\Column(name: 'day', type: 'date_immutable')]
    private \DateTimeImmutable $day;

    /** L'id de la cible : monstre, sort, personnage principal… */
    #[ORM\Column(name: 'answer_ref', type: 'integer')]
    private int $answerRef;

    /** Paramètres tirés et indices préparés (jamais envoyés tels quels au navigateur). */
    #[ORM\Column(name: 'data', type: 'json', options: ['jsonb' => true])]
    private array $data = [];

    /** Le jeu du jour dont la Renommée compte double. */
    #[ORM\Column(name: 'x2', type: 'boolean', options: ['default' => false])]
    private bool $x2 = false;

    #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $game, string $level, \DateTimeImmutable $day, int $answerRef, \DateTimeImmutable $createdAt)
    {
        $this->game = $game;
        $this->level = $level;
        $this->day = $day;
        $this->answerRef = $answerRef;
        $this->createdAt = $createdAt;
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

    public function getLevel(): string
    {
        return $this->level;
    }

    public function setLevel(string $level): static
    {
        $this->level = $level;

        return $this;
    }

    public function getDay(): \DateTimeImmutable
    {
        return $this->day;
    }

    public function setDay(\DateTimeImmutable $day): static
    {
        $this->day = $day;

        return $this;
    }

    public function getAnswerRef(): int
    {
        return $this->answerRef;
    }

    public function setAnswerRef(int $answerRef): static
    {
        $this->answerRef = $answerRef;

        return $this;
    }

    public function getData(): array
    {
        return $this->data;
    }

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function isX2(): bool
    {
        return $this->x2;
    }

    public function setX2(bool $x2): static
    {
        $this->x2 = $x2;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }
}
