<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Lien de réinitialisation du mot de passe (lot 08, étape 6 : mot de passe oublié, sans e-mail).
 * Un Owner le génère dans la page Utilisateurs et l'envoie au membre en message privé Discord.
 * Seule l'empreinte SHA-256 du jeton est gardée ; 24 h, un seul usage (ligne supprimée), un
 * seul lien valable par compte (en générer un nouveau annule l'ancien). App\Account\PasswordResets.
 */
#[ORM\Entity]
#[ORM\Table(name: 'password_reset_ticket')]
#[ORM\Index(name: 'idx_password_reset_ticket_expires_at', columns: ['expires_at'])]
class PasswordResetTicket
{
    public const TTL = 86400;

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 64)]
    private string $tokenHash;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $expiresAt;

    public function __construct(string $tokenHash, User $user, ?User $createdBy, \DateTimeImmutable $now)
    {
        $this->tokenHash = $tokenHash;
        $this->user = $user;
        $this->createdBy = $createdBy;
        $this->createdAt = $now;
        $this->expiresAt = $now->modify(sprintf('+%d seconds', self::TTL));
    }

    public function getUser(): User { return $this->user; }
    public function getCreatedBy(): ?User { return $this->createdBy; }
    public function getExpiresAt(): \DateTimeImmutable { return $this->expiresAt; }

    public function isExpired(\DateTimeImmutable $now): bool
    {
        return $this->expiresAt <= $now;
    }
}
