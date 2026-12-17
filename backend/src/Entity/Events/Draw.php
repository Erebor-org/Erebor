<?php

namespace App\Entity\Events;

use App\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un tirage du Loto Skeunk (décision du 16 décembre 2026) : l'animateur fait tourner la roue des
 * nombres sur la page, puis saisit le numéro sorti. Le serveur l'enregistre avec les gagnants
 * (les présents qui ont cette prospection ; plusieurs = partage). Personne ? On relance.
 */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_draw')]
#[ORM\Index(name: 'idx_community_event_draw_event', columns: ['event_id'])]
class Draw
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CommunityEvent::class)]
    #[ORM\JoinColumn(name: 'event_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CommunityEvent $event;

    #[ORM\Column(type: 'smallint')]
    private int $number;

    /** Les bornes de la roue au moment du tirage (pour la rejouer chez les membres). */
    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $rangeMin;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $rangeMax;

    /** @var list<int> */
    #[ORM\Column(type: 'json')]
    private array $winnerUserIds;

    /** @var ?list<int> les équipes gagnantes (lot 12.1, par équipes) ; null en individuel */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $winnerTeamIds = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'drawn_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $drawnBy;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $drawnAt;

    /** @param list<int> $winnerUserIds */
    public function __construct(CommunityEvent $event, int $number, ?int $rangeMin, ?int $rangeMax, array $winnerUserIds, ?User $by, \DateTimeImmutable $now)
    {
        $this->event = $event;
        $this->number = $number;
        $this->rangeMin = $rangeMin;
        $this->rangeMax = $rangeMax;
        $this->winnerUserIds = array_values($winnerUserIds);
        $this->drawnBy = $by;
        $this->drawnAt = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getEvent(): CommunityEvent { return $this->event; }
    public function getNumber(): int { return $this->number; }
    public function getRangeMin(): ?int { return $this->rangeMin; }
    public function getRangeMax(): ?int { return $this->rangeMax; }
    /** @return list<int> */
    public function getWinnerUserIds(): array { return $this->winnerUserIds; }
    /** @return ?list<int> */
    public function getWinnerTeamIds(): ?array { return $this->winnerTeamIds; }
    /** @param ?list<int> $ids */
    public function setWinnerTeamIds(?array $ids): self { $this->winnerTeamIds = $ids === null ? null : array_values($ids); return $this; }
    public function hasWinner(): bool { return $this->winnerUserIds !== []; }
    public function getDrawnBy(): ?User { return $this->drawnBy; }
    public function getDrawnAt(): \DateTimeImmutable { return $this->drawnAt; }
}
