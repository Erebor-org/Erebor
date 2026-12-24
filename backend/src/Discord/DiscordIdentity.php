<?php

namespace App\Discord;

/**
 * Ce que l'on garde d'un compte Discord au retour d'OAuth : jamais l'e-mail, jamais le jeton.
 * `inGuild` : null quand le contrôle n'a pas pu se faire (serveur non configuré, Discord en panne).
 * `isMember`, `isFriend` (lot 16) : porte le rôle « membre » ou celui des anciens ; null si on ne sait pas.
 */
final class DiscordIdentity
{
    public function __construct(
        public readonly string $id,
        public readonly string $username,
        public readonly ?string $globalName,
        public readonly ?string $avatar,
        public readonly ?bool $inGuild,
        public readonly ?bool $isMember = null,
        public readonly ?bool $isFriend = null,
    ) {
        if (!preg_match('/^\d{17,20}$/', $id)) {
            throw new \InvalidArgumentException('Identifiant Discord invalide.');
        }
    }

    public function toArray(): array
    {
        return ['id' => $this->id, 'username' => $this->username, 'globalName' => $this->globalName, 'avatar' => $this->avatar, 'inGuild' => $this->inGuild, 'isMember' => $this->isMember, 'isFriend' => $this->isFriend];
    }

    public static function fromArray(array $data): self
    {
        return new self((string) ($data['id'] ?? ''), (string) ($data['username'] ?? ''), $data['globalName'] ?? null, $data['avatar'] ?? null, $data['inGuild'] ?? null, $data['isMember'] ?? null, $data['isFriend'] ?? null);
    }

    /** L'avatar sur le CDN Discord, ou null (avatar par défaut, dessiné par le front). */
    public static function avatarUrl(?string $id, ?string $avatar): ?string
    {
        if ($id === null || $avatar === null || !preg_match('/^(a_)?[0-9a-f]{32}$/', $avatar)) {
            return null;
        }

        return sprintf('https://cdn.discordapp.com/avatars/%s/%s.png?size=128', $id, $avatar);
    }
}
