<?php

namespace App\Discord;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Discord par knpu/oauth2-client-bundle et wohali/oauth2-discord-new. Le client est utilisé sans
 * session (le `state` est géré par DiscordFlow) ; l'appartenance au serveur est lue avec
 * GET /users/@me/guilds/{DISCORD_GUILD_ID}/member, puis le jeton d'accès est oublié.
 */
final class KnpuDiscordGateway implements DiscordGateway
{
    public const SCOPES = ['identify', 'guilds.members.read'];

    public function __construct(
        private ClientRegistry $clients,
        private HttpClientInterface $discordClient,
        private LoggerInterface $logger,
        #[Autowire('%env(DISCORD_CLIENT_ID)%')] private string $clientId,
        #[Autowire('%env(DISCORD_CLIENT_SECRET)%')] private string $clientSecret,
        #[Autowire('%env(DISCORD_GUILD_ID)%')] private string $guildId,
    ) {
    }

    public function isConfigured(): bool
    {
        return trim($this->clientId) !== '' && trim($this->clientSecret) !== '';
    }

    public function authorizationUrl(string $state): string
    {
        return $this->provider()->getAuthorizationUrl(['scope' => self::SCOPES, 'state' => $state, 'prompt' => 'none']);
    }

    public function identify(string $code): DiscordIdentity
    {
        try {
            $provider = $this->provider();
            $token = $provider->getAccessToken('authorization_code', ['code' => $code]);
            $owner = $provider->getResourceOwner($token)->toArray();
        } catch (\Throwable $e) {
            $this->logger->warning('Discord OAuth : échange du code refusé.', ['exception' => $e->getMessage()]);
            throw new DiscordUnavailable('Discord n\'a pas validé la connexion.', 0, $e);
        }

        return new DiscordIdentity(
            (string) ($owner['id'] ?? ''),
            (string) ($owner['username'] ?? ''),
            $owner['global_name'] ?? null,
            $owner['avatar'] ?? null,
            $this->inGuild($token->getToken()),
        );
    }

    /** Affiché seulement, jamais bloquant : null si le contrôle n'a pas pu se faire. */
    private function inGuild(string $accessToken): ?bool
    {
        if (!preg_match('/^\d{17,20}$/', trim($this->guildId))) {
            return null;
        }
        try {
            $status = $this->discordClient->request('GET', sprintf('users/@me/guilds/%s/member', trim($this->guildId)), [
                'auth_bearer' => $accessToken,
            ])->getStatusCode();
        } catch (\Throwable $e) {
            $this->logger->warning('Discord : contrôle d\'appartenance au serveur impossible.', ['exception' => $e->getMessage()]);

            return null;
        }

        return match ($status) {
            200 => true,
            404 => false,
            default => null,
        };
    }

    private function provider(): \League\OAuth2\Client\Provider\AbstractProvider
    {
        return $this->clients->getClient('discord')->getOAuth2Provider();
    }
}
