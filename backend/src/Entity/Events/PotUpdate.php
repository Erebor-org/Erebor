<?php

namespace App\Entity\Events;

use App\Entity\User;
use App\Events\PotItems;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une mise à jour de la cagnotte par l'animateur (décision du 16 décembre 2026 : un montant saisi,
 * sans liste de donateurs). On garde le total avant et après : une hausse (des kamas en plus ou
 * un objet ajouté) est annoncée sur Discord (`announced_at`, regroupée par 15 minutes), une baisse
 * ne l'est pas.
 */
#[ORM\Entity]
#[ORM\Table(name: 'community_event_pot_update')]
#[ORM\Index(name: 'idx_community_event_pot_update_event', columns: ['event_id', 'created_at'])]
class PotUpdate
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: CommunityEvent::class)]
    #[ORM\JoinColumn(name: 'event_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private CommunityEvent $event;

    #[ORM\Column(type: 'bigint')]
    private string $previousKamas;

    #[ORM\Column(type: 'bigint')]
    private string $kamas;

    #[ORM\Column(type: 'string', length: V::POT_ITEMS_MAX, nullable: true)]
    private ?string $previousItems;

    #[ORM\Column(type: 'string', length: V::POT_ITEMS_MAX, nullable: true)]
    private ?string $items;

    #[ORM\Column(type: 'string', length: V::POT_NOTE_MAX, nullable: true)]
    private ?string $note;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    /** Null : à annoncer (si c'est une hausse) ; sinon, l'heure de l'annonce ou du classement « rien à dire ». */
    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $announcedAt = null;

    public function __construct(CommunityEvent $event, int $previousKamas, int $kamas, ?string $previousItems, ?string $items, ?string $note, ?User $by, \DateTimeImmutable $now)
    {
        $this->event = $event;
        $this->previousKamas = (string) $previousKamas;
        $this->kamas = (string) $kamas;
        $this->previousItems = $previousItems;
        $this->items = $items;
        $this->note = $note;
        $this->createdBy = $by;
        $this->createdAt = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getEvent(): CommunityEvent { return $this->event; }
    public function getPreviousKamas(): int { return (int) $this->previousKamas; }
    public function getKamas(): int { return (int) $this->kamas; }
    public function getPreviousItems(): ?string { return $this->previousItems; }
    public function getItems(): ?string { return $this->items; }
    public function getNote(): ?string { return $this->note; }
    public function getCreatedBy(): ?User { return $this->createdBy; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getAnnouncedAt(): ?\DateTimeImmutable { return $this->announcedAt; }
    public function setAnnouncedAt(?\DateTimeImmutable $at): self { $this->announcedAt = $at; return $this; }
    /** Une hausse : des kamas en plus, ou au moins un objet ajouté (même sans kamas). */
    public function isIncrease(): bool { return $this->getKamas() > $this->getPreviousKamas() || $this->addedItems() !== []; }

    /** @return list<string> les objets ajoutés par cette mise à jour */
    public function addedItems(): array { return PotItems::added($this->previousItems, $this->items); }
}
