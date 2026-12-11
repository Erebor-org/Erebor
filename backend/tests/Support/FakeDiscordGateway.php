<?php

namespace App\Tests\Support;

use App\Discord\DiscordGateway;
use App\Discord\DiscordIdentity;
use App\Discord\DiscordUnavailable;

/**
 * Discord sans réseau (config/services.yaml, when@test). Les tests disent quelle identité
 * renvoie chaque code ; un code inconnu fait comme un refus de Discord. Statique : le client de
 * test redémarre le noyau entre deux requêtes.
 */
final class FakeDiscordGateway implements DiscordGateway
{
    /** @var array<string, DiscordIdentity> */
    public static array $identities = [];
    public static bool $configured = true;
    /** @var string[] les `state` envoyés à Discord */
    public static array $states = [];

    public static function reset(): void
    {
        self::$identities = [];
        self::$configured = true;
        self::$states = [];
    }

    public function isConfigured(): bool
    {
        return self::$configured;
    }

    public function authorizationUrl(string $state): string
    {
        self::$states[] = $state;

        return 'https://discord.com/oauth2/authorize?' . http_build_query(['state' => $state, 'scope' => 'identify guilds.members.read']);
    }

    public function identify(string $code): DiscordIdentity
    {
        return self::$identities[$code] ?? throw new DiscordUnavailable('Code refusé.');
    }
}
