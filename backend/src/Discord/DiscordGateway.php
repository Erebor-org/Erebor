<?php

namespace App\Discord;

/**
 * L'accès à Discord pour le flux OAuth (lot 08). Une interface, pour que les tests remplacent
 * Discord par App\Tests\Support\FakeDiscordGateway (config/services.yaml, when@test).
 */
interface DiscordGateway
{
    /** Faux tant que DISCORD_CLIENT_ID et DISCORD_CLIENT_SECRET ne sont pas renseignés. */
    public function isConfigured(): bool;

    /** L'adresse de la page d'autorisation Discord (identify et guilds.members.read). */
    public function authorizationUrl(string $state): string;

    /**
     * Échange le code d'autorisation, lit l'identité et l'appartenance au serveur, puis oublie
     * le jeton d'accès.
     *
     * @throws DiscordUnavailable
     */
    public function identify(string $code): DiscordIdentity;
}
