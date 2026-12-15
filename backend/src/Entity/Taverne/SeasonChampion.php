<?php

namespace App\Entity\Taverne;

use App\Entity\Characters;
use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un champion du mois (spec 10.1, § 11) : l'un des 3 premiers de l'Ascension d'une saison close,
 * écrit par SeasonService::close() le 1er du mois suivant. La Renommée du mois est figée ici :
 * le palmarès et le Panthéon ne bougent plus, même si un membre part. Une seule ligne par saison
 * et par rang : une clôture rejouée ne double rien.
 */
#[ORM\Entity]
#[ORM\Table(name: 'season_champion')]
#[ORM\Index(name: 'idx_season_champion_user', columns: ['user_id'])]
class SeasonChampion
{
    #[ORM\Id]
    #[ORM\Column(name: 'season', type: 'string', length: 7)]
    private string $season;

    #[ORM\Id]
    #[ORM\Column(name: 'rank', type: 'smallint')]
    private int $rank;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $user;

    #[ORM\ManyToOne(targetEntity: Characters::class)]
    #[ORM\JoinColumn(name: 'character_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Characters $character;

    #[ORM\Column(name: 'renown', type: 'integer')]
    private int $renown;

    #[ORM\Column(name: 'closed_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $closedAt;

    public function __construct(string $season, int $rank, ?User $user, ?Characters $character, int $renown, \DateTimeImmutable $closedAt)
    {
        $this->season = $season;
        $this->rank = $rank;
        $this->user = $user;
        $this->character = $character;
        $this->renown = $renown;
        $this->closedAt = $closedAt;
    }

    public function getSeason(): string
    {
        return $this->season;
    }

    public function getRank(): int
    {
        return $this->rank;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getCharacter(): ?Characters
    {
        return $this->character;
    }

    public function getRenown(): int
    {
        return $this->renown;
    }

    public function getClosedAt(): \DateTimeImmutable
    {
        return $this->closedAt;
    }
}
