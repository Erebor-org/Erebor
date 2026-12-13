<?php

namespace App\Entity\Member;

use App\Entity\Referential\DofusDungeon;
use App\Entity\User;
use App\Repository\Member\MemberDungeonRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * L'état d'un membre sur un donjon classique : PARTANT (bleu ✓), CARRY (or ★) ou CHERCHE
 * (rose, loupe). Sans état, pas de ligne. L'Expédition n'est possible qu'avec PARTANT ou CARRY,
 * sur un donjon qui en a une.
 */
#[ORM\Entity(repositoryClass: MemberDungeonRepository::class)]
#[ORM\Table(name: 'member_dungeon')]
#[ORM\Index(name: 'idx_member_dungeon_dungeon_status', columns: ['dungeon_id', 'status'])]
class MemberDungeon
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: DofusDungeon::class)]
    #[ORM\JoinColumn(name: 'dungeon_id', referencedColumnName: 'id')]
    private DofusDungeon $dungeon;

    #[ORM\Column(type: 'string', length: 8)]
    private string $status;

    #[ORM\Column(type: 'boolean')]
    private bool $withExpedition = false;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $user, DofusDungeon $dungeon, string $status, bool $withExpedition)
    {
        $this->user = $user;
        $this->dungeon = $dungeon;
        $this->status = $status;
        $this->withExpedition = $withExpedition;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getUser(): User { return $this->user; }
    public function getDungeon(): DofusDungeon { return $this->dungeon; }
    public function getStatus(): string { return $this->status; }
    public function isWithExpedition(): bool { return $this->withExpedition; }

    public function update(string $status, bool $withExpedition): self
    {
        if ($status !== $this->status || $withExpedition !== $this->withExpedition) {
            $this->status = $status;
            $this->withExpedition = $withExpedition;
            $this->updatedAt = new \DateTimeImmutable();
        }

        return $this;
    }

    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
}
