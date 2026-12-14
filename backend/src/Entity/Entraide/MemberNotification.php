<?php

namespace App\Entity\Entraide;

use App\Entity\User;
use App\Repository\Entraide\MemberNotificationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une notification du site (la cloche, spec 09 § 6) : texte prêt à afficher dans `payload`,
 * avec les ids utiles et une image. Purgée après 30 jours par app:entraide:echeances.
 */
#[ORM\Entity(repositoryClass: MemberNotificationRepository::class)]
#[ORM\Table(name: 'member_notification')]
#[ORM\Index(name: 'idx_member_notification_user_read', columns: ['user_id', 'read_at'])]
#[ORM\Index(name: 'idx_member_notification_created', columns: ['created_at'])]
class MemberNotification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'string', length: 24)]
    private string $type;

    #[ORM\Column(type: 'json', options: ['jsonb' => true])]
    private array $payload;

    #[ORM\Column(type: 'string', length: 255)]
    private string $link;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, string $type, array $payload, string $link, \DateTimeImmutable $now)
    {
        $this->user = $user;
        $this->type = $type;
        $this->payload = $payload;
        $this->link = $link;
        $this->createdAt = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getType(): string { return $this->type; }
    public function getPayload(): array { return $this->payload; }
    public function getLink(): string { return $this->link; }
    public function getReadAt(): ?\DateTimeImmutable { return $this->readAt; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
