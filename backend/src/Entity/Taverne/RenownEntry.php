<?php

namespace App\Entity\Taverne;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une ligne du registre de la Renommée, seule source des classements (spec 10, § 3) : jamais
 * modifiée, jamais un compteur. Une même source (partie, sortie…) ne s'inscrit qu'une fois par
 * membre.
 */
#[ORM\Entity]
#[ORM\Table(name: 'renown_entry')]
#[ORM\Index(name: 'idx_renown_entry_season', columns: ['ladder', 'season', 'user_id'])]
#[ORM\Index(name: 'idx_renown_entry_day', columns: ['ladder', 'day'])]
#[ORM\UniqueConstraint(name: 'uniq_renown_entry_source', columns: ['user_id', 'ladder', 'source', 'ref_id'])]
class RenownEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /** JEUX ou ENTRAIDE : jamais mélangés. */
    #[ORM\Column(name: 'ladder', type: 'string', length: 10)]
    private string $ladder;

    #[ORM\Column(name: 'points', type: 'integer')]
    private int $points;

    /** DAILY, X2, SORTIE… */
    #[ORM\Column(name: 'source', type: 'string', length: 10)]
    private string $source;

    /** La partie, la demande d'entraide… à l'origine des points. */
    #[ORM\Column(name: 'ref_id', type: 'integer')]
    private int $refId;

    #[ORM\Column(name: 'day', type: 'date_immutable')]
    private \DateTimeImmutable $day;

    /** YYYY-MM (heure de Paris). */
    #[ORM\Column(name: 'season', type: 'string', length: 7)]
    private string $season;

    #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, string $ladder, int $points, string $source, int $refId, \DateTimeImmutable $day, string $season, \DateTimeImmutable $createdAt)
    {
        $this->user = $user;
        $this->ladder = $ladder;
        $this->points = $points;
        $this->source = $source;
        $this->refId = $refId;
        $this->day = $day;
        $this->season = $season;
        $this->createdAt = $createdAt;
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

    public function getLadder(): string
    {
        return $this->ladder;
    }

    public function setLadder(string $ladder): static
    {
        $this->ladder = $ladder;

        return $this;
    }

    public function getPoints(): int
    {
        return $this->points;
    }

    public function setPoints(int $points): static
    {
        $this->points = $points;

        return $this;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function setSource(string $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function getRefId(): int
    {
        return $this->refId;
    }

    public function setRefId(int $refId): static
    {
        $this->refId = $refId;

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

    public function getSeason(): string
    {
        return $this->season;
    }

    public function setSeason(string $season): static
    {
        $this->season = $season;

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
