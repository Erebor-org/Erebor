<?php

namespace App\Entity;

use App\Repository\DiscordAuthTicketRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Les jetons courts du flux Discord (lot 08, décision du 11 décembre 2026 : une table, pas le
 * cache, qui est un dossier par pod). Seule l'empreinte SHA-256 du jeton est gardée ; chaque
 * jeton ne sert qu'une fois (ligne supprimée à l'usage) et les jetons expirés sont purgés à
 * chaque écriture (App\Discord\DiscordTickets).
 */
#[ORM\Entity(repositoryClass: DiscordAuthTicketRepository::class)]
#[ORM\Table(name: 'discord_auth_ticket')]
#[ORM\Index(name: 'idx_discord_auth_ticket_expires_at', columns: ['expires_at'])]
class DiscordAuthTicket
{
    /** Le `state` OAuth (10 min) : mode login ou link, et le compte pour link. */
    public const STATE = 'STATE';
    /** « Lier mon Discord » depuis le profil : ouvre /auth/discord/start (60 s). */
    public const LINK_INTENT = 'LINK_INTENT';
    /** Le code échangé contre le JWT (60 s). */
    public const CODE = 'CODE';
    /** Un Discord relié à aucun compte : son identité, en attente (30 min, le temps de remplir sa fiche). */
    public const TICKET = 'TICKET';

    public const TTL = [
        self::STATE => 600,
        self::LINK_INTENT => 60,
        self::CODE => 60,
        self::TICKET => 1800,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 64)]
    private string $tokenHash;

    #[ORM\Column(type: 'string', length: 16)]
    private string $kind;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column(type: 'json', options: ['jsonb' => true])]
    private array $payload = [];

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $tokenHash, string $kind, ?User $user, array $payload, \DateTimeImmutable $now)
    {
        $this->tokenHash = $tokenHash;
        $this->kind = $kind;
        $this->user = $user;
        $this->payload = $payload;
        $this->createdAt = $now;
        $this->expiresAt = $now->modify(sprintf('+%d seconds', self::TTL[$kind]));
    }

    public function getKind(): string { return $this->kind; }
    public function getUser(): ?User { return $this->user; }
    public function getPayload(): array { return $this->payload; }
    public function getExpiresAt(): \DateTimeImmutable { return $this->expiresAt; }

    public function isExpired(\DateTimeImmutable $now): bool
    {
        return $this->expiresAt <= $now;
    }
}
