<?php

namespace App\Entity\Events;

use App\Entity\Characters;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\Mapping as ORM;

/**
 * Le résultat d'un présent (spec 12, § 5) : sa place (null = présent non classé), ses points
 * figés à la publication, ses gains et leur remise. Un compte supprimé laisse son résultat
 * (user_id nul, « Ancien membre ») pour ne pas fausser l'historique.
 */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_result')]
#[ORM\UniqueConstraint(name: 'uniq_community_event_result', columns: ['event_id', 'user_id'])]
#[ORM\Index(name: 'idx_community_event_result_user', columns: ['user_id'])]
#[ORM\Index(name: 'idx_community_event_result_team', columns: ['team_id'])]
class Result
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CommunityEvent::class)]
    #[ORM\JoinColumn(name: 'event_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CommunityEvent $event;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $user;

    #[ORM\ManyToOne(targetEntity: Characters::class)]
    #[ORM\JoinColumn(name: 'character_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Characters $character;

    /** L'équipe du membre (lot 12.1), pour grouper et afficher ; null en individuel. */
    #[ORM\ManyToOne(targetEntity: Team::class)]
    #[ORM\JoinColumn(name: 'team_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Team $team = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $place;

    #[ORM\Column(type: 'smallint')]
    private int $points = 0;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?string $kamasWon = null;

    #[ORM\Column(type: 'string', length: V::ITEMS_WON_MAX, nullable: true)]
    private ?string $itemsWon = null;

    #[ORM\Column(type: 'string', length: V::NOTE_MAX, nullable: true)]
    private ?string $note = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $deliveredAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'delivered_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $deliveredBy = null;

    public function __construct(CommunityEvent $event, ?User $user, ?Characters $character, ?int $place)
    {
        $this->event = $event;
        $this->user = $user;
        $this->character = $character;
        $this->place = $place;
    }

    public function getId(): ?int { return $this->id; }
    public function getEvent(): CommunityEvent { return $this->event; }
    public function getUser(): ?User { return $this->user; }
    public function getCharacter(): ?Characters { return $this->character; }
    public function setCharacter(?Characters $character): self { $this->character = $character; return $this; }
    public function getTeam(): ?Team { return $this->team; }
    public function setTeam(?Team $team): self { $this->team = $team; return $this; }
    public function getPlace(): ?int { return $this->place; }
    public function setPlace(?int $place): self { $this->place = $place; return $this; }
    public function getPoints(): int { return $this->points; }
    public function setPoints(int $points): self { $this->points = $points; return $this; }
    public function getKamasWon(): ?int { return $this->kamasWon === null ? null : (int) $this->kamasWon; }
    public function setKamasWon(?int $kamas): self { $this->kamasWon = $kamas === null ? null : (string) $kamas; return $this; }
    public function getItemsWon(): ?string { return $this->itemsWon; }
    public function setItemsWon(?string $items): self { $this->itemsWon = $items; return $this; }
    public function getNote(): ?string { return $this->note; }
    public function setNote(?string $note): self { $this->note = $note; return $this; }
    public function getDeliveredAt(): ?\DateTimeImmutable { return $this->deliveredAt; }
    public function getDeliveredBy(): ?User { return $this->deliveredBy; }
    public function setDelivered(?User $by, ?\DateTimeImmutable $at): self { $this->deliveredBy = $by; $this->deliveredAt = $at; return $this; }
}
