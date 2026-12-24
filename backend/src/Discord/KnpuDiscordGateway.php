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
        #[Autowire('%env(DISCORD_ROLE_MEMBER_ID)%')] private string $memberRoleId = '',
        #[Autowire('%env(DISCORD_ROLE_FRIEND_ID)%')] private string $friendRoleId = '',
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
            ...$this->membership($token->getToken()),
        );
    }

    /**
     * Présence sur le serveur, rôle « membre », rôle des anciens. Null : on ne sait pas (serveur ou
     * rôle non configuré, Discord en panne). Des rôles, on ne garde que ces deux réponses.
     *
     * @return array{inGuild: ?bool, isMember: ?bool, isFriend: ?bool}
     */
    private function membership(string $accessToken): array
    {
        $unknown = ['inGuild' => null, 'isMember' => null, 'isFriend' => null];
        if (!self::isId($this->guildId)) {
            return $unknown;
        }
        try {
            $response = $this->discordClient->request('GET', sprintf('users/@me/guilds/%s/member', trim($this->guildId)), [
                'auth_bearer' => $accessToken,
            ]);
            $status = $response->getStatusCode();
            if ($status === 404) {
                return ['inGuild' => false, 'isMember' => false, 'isFriend' => false];
            }
            if ($status !== 200) {
                return $unknown;
            }
            $roles = $response->toArray()['roles'] ?? null;
        } catch (\Throwable $e) {
            $this->logger->warning('Discord : contrôle d\'appartenance au serveur impossible.', ['exception' => $e->getMessage()]);

            return $unknown;
        }
        $has = static fn (string $roleId): ?bool => is_array($roles) && self::isId($roleId) ? in_array(trim($roleId), $roles, true) : null;

        return ['inGuild' => true, 'isMember' => $has($this->memberRoleId), 'isFriend' => $has($this->friendRoleId)];
    }

    private static function isId(string $value): bool
    {
        return (bool) preg_match('/^\d{17,20}$/', trim($value));
    }

    private function provider(): \League\OAuth2\Client\Provider\AbstractProvider
    {
        return $this->clients->getClient('discord')->getOAuth2Provider();
    }
}
