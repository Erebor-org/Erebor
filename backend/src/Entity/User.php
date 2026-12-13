<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

#[ORM\Entity]
#[ORM\Table(name: '`user`')]  // <-- This escapes "user" to avoid conflict with PostgreSQL reserved keyword
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', unique: true)]
    private string $username;

    #[ORM\Column(type: 'json')]
    private array $roles = [];

    /** Null pour un compte créé par Discord : la connexion par identifiant lui est refusée. */
    #[ORM\Column(type: 'string', nullable: true)]
    private ?string $password = null;

    #[ORM\Column(type: 'string', nullable: true, options: ["default" => "user"])]
    private ?string $rank = 'user';

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $characterId = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTime $forceDisconnectAt = null;

    /** L'identifiant Discord (17 à 20 chiffres). Visible de la seule table ronde. */
    #[ORM\Column(type: 'string', length: 20, nullable: true, unique: true)]
    private ?string $discordId = null;

    /** Pseudo, nom affiché et avatar Discord : mis à jour à chaque connexion ou liaison. */
    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $discordUsername = null;

    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $discordGlobalName = null;

    #[ORM\Column(type: 'string', length: 64, nullable: true)]
    private ?string $discordAvatar = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $discordLinkedAt = null;

    /** Résultat du dernier contrôle d'appartenance au serveur Discord (affiché, jamais bloquant). */
    #[ORM\Column(type: 'boolean', nullable: true)]
    private ?bool $discordInGuild = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $discordCheckedAt = null;

    /**
     * Création du compte (lot 08, étape 7). Vide pour les comptes antérieurs : seuls les comptes
     * créés après la mise en ligne annoncent « Profil complété » dans le salon recrutement.
     */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): self
    {
        $this->username = $username;
        return $this;
    }

    public function getRoles(): array
    {
        $roles = $this->roles ?: ['ROLE_USER'];
        
        // Ensure ROLE_USER is always included
        if (!in_array('ROLE_USER', $roles)) {
            $roles[] = 'ROLE_USER';
        }
        
        // Symfony Security expects at least ROLE_USER
        return array_unique($roles);
    }

    public function setRoles(array $roles): self
    {
        $this->roles = $roles;
        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function hasPassword(): bool
    {
        return $this->password !== null && $this->password !== '';
    }

    public function setPassword(?string $password): self
    {
        $this->password = $password;
        return $this;
    }

    public function getRank(): ?string
    {
        return $this->rank;
    }

    public function setRank(?string $rank): self
    {
        $this->rank = $rank;
        return $this;
    }

    public function getCharacterId(): ?int
    {
        return $this->characterId;
    }

    public function setCharacterId(?int $characterId): self
    {
        $this->characterId = $characterId;
        return $this;
    }

    public function getForceDisconnectAt(): ?\DateTime
    {
        return $this->forceDisconnectAt;
    }

    public function setForceDisconnectAt(?\DateTime $forceDisconnectAt): self
    {
        $this->forceDisconnectAt = $forceDisconnectAt;
        return $this;
    }

    public function getDiscordId(): ?string { return $this->discordId; }
    public function setDiscordId(?string $discordId): self { $this->discordId = $discordId; return $this; }

    public function getDiscordUsername(): ?string { return $this->discordUsername; }
    public function setDiscordUsername(?string $discordUsername): self { $this->discordUsername = $discordUsername; return $this; }

    public function getDiscordGlobalName(): ?string { return $this->discordGlobalName; }
    public function setDiscordGlobalName(?string $discordGlobalName): self { $this->discordGlobalName = $discordGlobalName; return $this; }

    public function getDiscordAvatar(): ?string { return $this->discordAvatar; }
    public function setDiscordAvatar(?string $discordAvatar): self { $this->discordAvatar = $discordAvatar; return $this; }

    public function getDiscordLinkedAt(): ?\DateTimeImmutable { return $this->discordLinkedAt; }
    public function setDiscordLinkedAt(?\DateTimeImmutable $discordLinkedAt): self { $this->discordLinkedAt = $discordLinkedAt; return $this; }

    public function isDiscordInGuild(): ?bool { return $this->discordInGuild; }
    public function setDiscordInGuild(?bool $discordInGuild): self { $this->discordInGuild = $discordInGuild; return $this; }

    public function getDiscordCheckedAt(): ?\DateTimeImmutable { return $this->discordCheckedAt; }
    public function setDiscordCheckedAt(?\DateTimeImmutable $discordCheckedAt): self { $this->discordCheckedAt = $discordCheckedAt; return $this; }
    public function getCreatedAt(): ?\DateTimeImmutable { return $this->createdAt; }
    public function setCreatedAt(?\DateTimeImmutable $createdAt): self { $this->createdAt = $createdAt; return $this; }

    public function getUserIdentifier(): string
    {
        return $this->username;
    }

    public function eraseCredentials(): void
    {
        // If you store temporary sensitive data, clear it here
    }
    public function getSalt() {}

}
