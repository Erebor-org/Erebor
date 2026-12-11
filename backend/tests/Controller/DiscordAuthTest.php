<?php

namespace App\Tests\Controller;

use App\Discord\DiscordIdentity;
use App\Entity\GuildEvent;
use App\Entity\User;
use App\Tests\DatabaseTestCase;
use App\Tests\Support\FakeDiscordGateway;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Discord : connexion et liaison (lot 08, spec § 5 et § 7), sur un faux Discord
 * (FakeDiscordGateway) : le flux OAuth, les tickets, les codes d'échange, le `state`, les
 * conflits, la déliaison et la connexion par identifiant d'un compte sans mot de passe.
 */
class DiscordAuthTest extends DatabaseTestCase
{
    private const ARAGORN = '123456789012345678';
    private const INCONNU = '876543210987654321';

    protected function setUp(): void
    {
        parent::setUp();
        FakeDiscordGateway::reset();
        // Un compteur de débit neuf pour chaque test (il est gardé sur fichiers).
        $this->client->setServerParameter('REMOTE_ADDR', sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254)));
        FakeDiscordGateway::$identities = [
            'code-aragorn' => new DiscordIdentity(self::ARAGORN, 'aragorn', 'Aragorn', str_repeat('a', 32), true),
            'code-inconnu' => new DiscordIdentity(self::INCONNU, 'gimli', null, null, false),
        ];
    }

    public function testLoginWithALinkedAccountGoesThroughAOneTimeCode(): void
    {
        $rank = $this->makeRank('Néophyte', 0);
        $main = $this->makeCharacter('Aragorn', $rank);
        $this->em->flush();
        $user = $this->makeUser('aragorn', ['ROLE_USER'], $main)
            ->setDiscordId(self::ARAGORN)->setDiscordUsername('ancien-pseudo')
            ->setForceDisconnectAt(new \DateTime('-1 hour'));
        $this->em->flush();

        $back = $this->discordLogin('code-aragorn');
        $this->assertSame('/connexion/discord', $back['path']);
        $this->assertArrayHasKey('code', $back['query']);
        $this->assertArrayNotHasKey('token', $back['query'], 'le JWT ne passe jamais dans l\'URL');

        $this->client->request('POST', '/auth/discord/exchange', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['code' => $back['query']['code']]));
        $this->assertResponseIsSuccessful();
        $session = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertNotEmpty($session['token']);
        $this->assertSame('aragorn', $session['user']['username']);
        $this->assertSame('Aragorn', $session['user']['character']['pseudo'], 'même forme que /login');

        $db = $this->em->getConnection();
        $row = $db->fetchAssociative('SELECT discord_username, discord_in_guild, force_disconnect_at FROM "user" WHERE id = ?', [$user->getId()]);
        $this->assertSame('aragorn', $row['discord_username'], 'pseudo mis à jour à chaque connexion');
        $this->assertTrue($row['discord_in_guild']);
        $this->assertNull($row['force_disconnect_at']);

        // Le code ne sert qu'une fois.
        $this->client->request('POST', '/auth/discord/exchange', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['code' => $back['query']['code']]));
        $this->assertSame(400, $this->client->getResponse()->getStatusCode());

        // Le JWT émis ouvre bien les routes protégées.
        $this->client->request('GET', '/user/profile', [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $session['token']]);
        $this->assertResponseIsSuccessful();
    }

    public function testExpiredCodeIsRefused(): void
    {
        $user = $this->makeUser('aragorn', ['ROLE_USER'])->setDiscordId(self::ARAGORN);
        $this->em->flush();
        $back = $this->discordLogin('code-aragorn');
        $this->em->getConnection()->executeStatement("UPDATE discord_auth_ticket SET expires_at = now() - interval '1 second'");

        $this->client->request('POST', '/auth/discord/exchange', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['code' => $back['query']['code']]));
        $this->assertSame(400, $this->client->getResponse()->getStatusCode());
    }

    public function testUnknownDiscordGetsATicketThenRegistersWithoutPassword(): void
    {
        $rank = $this->makeRank('Néophyte', 0);
        $free = $this->makeCharacter('Gimli', $rank);
        $this->em->flush();

        $back = $this->discordLogin('code-inconnu');
        $this->assertSame('/connexion/discord', $back['path']);
        $ticket = $back['query']['ticket'];

        $this->client->request('POST', '/auth/discord/ticket', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['ticket' => $ticket]));
        $this->assertResponseIsSuccessful();
        $who = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame('gimli', $who['username']);
        $this->assertArrayNotHasKey('id', $who);
        $this->assertFalse($who['inGuild'], 'la page « Discord non relié » montre la présence sur le serveur');

        $this->client->request('POST', '/register', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'username' => 'gimli', 'discordTicket' => $ticket, 'characterId' => $free->getId(),
        ]));
        $this->assertSame(201, $this->client->getResponse()->getStatusCode());
        $created = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertNotEmpty($created['token']);

        $row = $this->em->getConnection()->fetchAssociative('SELECT password, discord_id, discord_in_guild, character_id FROM "user" WHERE username = ?', ['gimli']);
        $this->assertNull($row['password'], 'compte créé sans mot de passe');
        $this->assertSame(self::INCONNU, $row['discord_id']);
        $this->assertFalse($row['discord_in_guild'], 'affiché, jamais bloquant');
        $this->assertSame($free->getId(), $row['character_id']);

        // Le ticket ne sert qu'une fois.
        $this->client->request('POST', '/register', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['username' => 'gimli2', 'discordTicket' => $ticket]));
        $this->assertSame(400, $this->client->getResponse()->getStatusCode());

        // Ensuite, Discord le reconnaît.
        $this->assertArrayHasKey('code', $this->discordLogin('code-inconnu')['query']);
    }

    public function testPasswordLoginIsRefusedForAnAccountWithoutPassword(): void
    {
        $this->makeUser('gimli', ['ROLE_USER'])->setPassword(null)->setDiscordId(self::INCONNU);
        $this->em->flush();

        $this->client->request('POST', '/login', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['username' => 'gimli', 'password' => '']));
        $this->assertSame(401, $this->client->getResponse()->getStatusCode());
        $this->assertSame('discord_only', json_decode($this->client->getResponse()->getContent(), true)['code']);
    }

    public function testExistingAccountLinksTheTicket(): void
    {
        $rank = $this->makeRank('Néophyte', 0);
        $main = $this->makeCharacter('Gimli', $rank);
        $this->em->flush();
        $user = $this->makeUser('gimli', ['ROLE_USER'], $main);
        $this->em->flush();
        $ticket = $this->discordLogin('code-inconnu')['query']['ticket'];

        $this->client->request('POST', '/auth/discord/ticket/link', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['ticket' => $ticket]));
        $this->assertSame(401, $this->client->getResponse()->getStatusCode(), 'il faut d\'abord se connecter');

        $account = $this->requestAs($user, 'POST', '/auth/discord/ticket/link', ['ticket' => $ticket]);
        $this->assertResponseIsSuccessful();
        $this->assertTrue($account['discordLinked']);
        $this->assertSame('gimli', $account['discord']['username']);
        $this->assertSame(self::INCONNU, $this->em->getConnection()->fetchOne('SELECT discord_id FROM "user" WHERE id = ?', [$user->getId()]));

        $events = $this->events(GuildEvent::DISCORD_LINKED);
        $this->assertCount(1, $events);
        $this->assertSame($main->getId(), $events[0]['character_id']);
        $this->assertSame('Relie son compte Discord.', $this->chronicleText($user, $main->getId(), 'discord.linked'));

        $this->requestAs($user, 'POST', '/auth/discord/ticket/link', ['ticket' => $ticket]);
        $this->assertSame(400, $this->client->getResponse()->getStatusCode(), 'ticket déjà utilisé');
    }

    public function testADiscordLinkedToAnotherAccountIsRefused(): void
    {
        $this->makeUser('aragorn', ['ROLE_USER'])->setDiscordId(self::ARAGORN);
        $intruder = $this->makeUser('intrus', ['ROLE_USER']);
        $this->em->flush();

        // Par le profil : retour sur /profil?discord=pris.
        $back = $this->discordLinkFromProfile($intruder, 'code-aragorn');
        $this->assertSame(['path' => '/profil', 'query' => ['discord' => 'pris']], $back);
        $this->assertNull($this->em->getConnection()->fetchOne('SELECT discord_id FROM "user" WHERE id = ?', [$intruder->getId()]));

        // À l'inscription, si le Discord a été relié entre-temps : 409.
        $ticket = $this->discordLogin('code-inconnu')['query']['ticket'];
        $this->makeUser('rapide', ['ROLE_USER'])->setDiscordId(self::INCONNU);
        $this->em->flush();
        $this->client->request('POST', '/register', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['username' => 'lent', 'discordTicket' => $ticket]));
        $this->assertSame(409, $this->client->getResponse()->getStatusCode());
        $this->assertSame('discord_taken', json_decode($this->client->getResponse()->getContent(), true)['code']);

        // Par un ticket, sur un compte déjà relié à un autre Discord : 409.
        FakeDiscordGateway::$identities['code-autre'] = new DiscordIdentity('111111111111111111', 'legolas', null, null, null);
        $ticket = $this->discordLogin('code-autre')['query']['ticket'];
        $aragorn = $this->em->getRepository(User::class)->findOneBy(['username' => 'aragorn']);
        $this->requestAs($aragorn, 'POST', '/auth/discord/ticket/link', ['ticket' => $ticket]);
        $this->assertSame(409, $this->client->getResponse()->getStatusCode());
    }

    public function testInvalidStateIsRefused(): void
    {
        // Pas de cookie : le state ne vient pas de ce navigateur.
        $this->client->request('GET', '/auth/discord/start?mode=login');
        $state = FakeDiscordGateway::$states[0];
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/auth/discord/callback?' . http_build_query(['code' => 'code-aragorn', 'state' => $state]));
        $this->assertSame(['erreur' => 'etat'], $this->location()['query']);

        // Un state inventé.
        $this->client->request('GET', '/auth/discord/start?mode=login');
        $this->client->request('GET', '/auth/discord/callback?' . http_build_query(['code' => 'code-aragorn', 'state' => 'invente']));
        $this->assertSame(['erreur' => 'etat'], $this->location()['query']);

        // Un state déjà utilisé.
        $this->client->request('GET', '/auth/discord/start?mode=login');
        $state = end(FakeDiscordGateway::$states);
        $this->client->request('GET', '/auth/discord/callback?' . http_build_query(['code' => 'code-inconnu', 'state' => $state]));
        $this->assertArrayHasKey('ticket', $this->location()['query']);
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('erebor_discord_state', $state, null, '/auth/discord'));
        $this->client->request('GET', '/auth/discord/callback?' . http_build_query(['code' => 'code-inconnu', 'state' => $state]));
        $this->assertSame(['erreur' => 'etat'], $this->location()['query']);
        $this->client->getCookieJar()->clear();

        // Refus sur Discord, ou code refusé par Discord.
        $this->client->request('GET', '/auth/discord/start?mode=login');
        $this->client->request('GET', '/auth/discord/callback?' . http_build_query(['error' => 'access_denied', 'state' => end(FakeDiscordGateway::$states)]));
        $this->assertSame(['erreur' => 'annule'], $this->location()['query']);
        $this->assertSame(['erreur' => 'discord'], $this->discordLogin('code-faux')['query']);
    }

    public function testLinkFromTheProfileThenUnlink(): void
    {
        $rank = $this->makeRank('Néophyte', 0);
        $main = $this->makeCharacter('Aragorn', $rank);
        $this->em->flush();
        $user = $this->makeUser('aragorn', ['ROLE_USER'], $main);
        $this->em->flush();

        $this->assertSame(['path' => '/profil', 'query' => ['discord' => 'relie']], $this->discordLinkFromProfile($user, 'code-aragorn'));
        $user = $this->em->getRepository(User::class)->find($user->getId());
        $this->assertSame(self::ARAGORN, $user->getDiscordId());
        $this->assertNotNull($user->getDiscordLinkedAt());

        // L'intention de liaison ne sert qu'une fois.
        $url = $this->requestAs($user, 'POST', '/me/discord/link/start')['url'];
        $this->client->request('GET', $url);
        $this->client->request('GET', $url);
        $this->assertSame(['discord' => 'expire'], $this->location()['query']);

        $account = $this->requestAs($user, 'DELETE', '/me/discord');
        $this->assertResponseIsSuccessful();
        $this->assertFalse($account['discordLinked']);
        $this->assertCount(1, $this->events(GuildEvent::DISCORD_UNLINKED));
    }

    public function testUnlinkNeedsAPassword(): void
    {
        $user = $this->makeUser('gimli', ['ROLE_USER'])->setPassword(null)->setDiscordId(self::INCONNU);
        $this->em->flush();

        $this->requestAs($user, 'DELETE', '/me/discord');
        $this->assertSame(409, $this->client->getResponse()->getStatusCode());
        $this->assertSame('discord_no_password', json_decode($this->client->getResponse()->getContent(), true)['code']);

        $this->requestAs($user, 'POST', '/me/password', ['password' => 'court']);
        $this->assertSame(400, $this->client->getResponse()->getStatusCode());
        $account = $this->requestAs($user, 'POST', '/me/password', ['password' => 'un-bon-mot-de-passe']);
        $this->assertResponseIsSuccessful();
        $this->assertTrue($account['hasPassword']);

        // Changer ensuite exige l'ancien.
        $user = $this->em->getRepository(User::class)->find($user->getId());
        $this->requestAs($user, 'POST', '/me/password', ['password' => 'encore-un-autre']);
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
        $this->requestAs($user, 'POST', '/me/password', ['password' => 'encore-un-autre', 'currentPassword' => 'un-bon-mot-de-passe']);
        $this->assertResponseIsSuccessful();

        $this->requestAs($user, 'DELETE', '/me/discord');
        $this->assertResponseIsSuccessful();

        // Et le nouveau mot de passe ouvre /login.
        $this->client->request('POST', '/login', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['username' => 'gimli', 'password' => 'encore-un-autre']));
        $this->assertResponseIsSuccessful();
    }

    public function testOwnersUnlinkFromTheUsersPage(): void
    {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $member = $this->makeUser('aragorn', ['ROLE_USER'])->setDiscordId(self::ARAGORN)->setDiscordUsername('aragorn')->setDiscordInGuild(false);
        $member->setPassword($hasher->hashPassword($member, 'secret1'));
        $discordOnly = $this->makeUser('gimli', ['ROLE_USER'])->setPassword(null)->setDiscordId(self::INCONNU);
        $admin = $this->makeUser('enroleur', ['ROLE_SUPER_ADMIN']);
        $owner = $this->makeUser('proprio', ['ROLE_OWNERS']);
        $this->em->flush();

        $list = $this->requestAs($owner, 'GET', '/admin/users');
        $row = array_values(array_filter($list, fn ($u) => $u['username'] === 'aragorn'))[0];
        $this->assertSame(['id' => self::ARAGORN, 'username' => 'aragorn', 'inGuild' => false], array_intersect_key($row['discord'], array_flip(['id', 'username', 'inGuild'])));
        $this->assertTrue($row['hasPassword']);

        $this->requestAs($admin, 'DELETE', "/admin/users/{$member->getId()}/discord");
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
        $this->requestAs($owner, 'DELETE', "/admin/users/{$discordOnly->getId()}/discord");
        $this->assertSame(409, $this->client->getResponse()->getStatusCode(), 'il ne pourrait plus se connecter');

        $this->requestAs($owner, 'DELETE', "/admin/users/{$member->getId()}/discord");
        $this->assertResponseIsSuccessful();
        $this->assertNull($this->em->getConnection()->fetchOne('SELECT discord_id FROM "user" WHERE id = ?', [$member->getId()]));
    }

    public function testNotConfigured(): void
    {
        FakeDiscordGateway::$configured = false;
        $user = $this->makeUser('aragorn', ['ROLE_USER']);
        $this->em->flush();

        $this->client->request('GET', '/auth/discord/start?mode=login');
        $this->assertSame(['path' => '/connexion/discord', 'query' => ['erreur' => 'indisponible']], $this->location());
        $this->requestAs($user, 'POST', '/me/discord/link/start');
        $this->assertSame(503, $this->client->getResponse()->getStatusCode());
    }

    public function testRateLimit(): void
    {
        for ($i = 0; $i < 30; ++$i) {
            $this->client->request('GET', '/auth/discord/start?mode=login');
            $this->assertSame(302, $this->client->getResponse()->getStatusCode());
        }
        $this->client->request('GET', '/auth/discord/start?mode=login');
        $this->assertSame(429, $this->client->getResponse()->getStatusCode());
        $this->client->request('POST', '/auth/discord/exchange', [], [], ['CONTENT_TYPE' => 'application/json'], '{}');
        $this->assertSame(429, $this->client->getResponse()->getStatusCode(), 'toutes les routes /auth/discord');
    }

    public function testTicketTableKeepsOnlyHashesAndPurgesExpired(): void
    {
        $this->client->request('GET', '/auth/discord/start?mode=login');
        $state = FakeDiscordGateway::$states[0];
        $db = $this->em->getConnection();
        $this->assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM discord_auth_ticket WHERE token_hash = ?', [$state]));
        $this->assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM discord_auth_ticket WHERE token_hash = ?', [hash('sha256', $state)]));

        $db->executeStatement("UPDATE discord_auth_ticket SET expires_at = now() - interval '1 second'");
        $this->client->request('GET', '/auth/discord/start?mode=login');
        $this->assertSame(1, (int) $db->fetchOne('SELECT COUNT(*) FROM discord_auth_ticket'), 'le state expiré est purgé à l\'écriture suivante');
    }

    /** start → Discord → callback, comme le navigateur (le cookie du state suit). */
    private function discordLogin(string $code): array
    {
        $this->client->request('GET', '/auth/discord/start?mode=login');
        $this->assertSame(302, $this->client->getResponse()->getStatusCode());
        $this->assertStringStartsWith('https://discord.com/oauth2/authorize', $this->client->getResponse()->headers->get('Location'));
        $state = end(FakeDiscordGateway::$states);
        $this->client->request('GET', '/auth/discord/callback?' . http_build_query(['code' => $code, 'state' => $state]));

        return $this->location();
    }

    private function discordLinkFromProfile(User $user, string $code): array
    {
        $url = $this->requestAs($user, 'POST', '/me/discord/link/start')['url'];
        $this->assertStringContainsString('/auth/discord/start?mode=link&intent=', $url);
        $this->client->request('GET', $url);
        $this->assertSame(302, $this->client->getResponse()->getStatusCode());
        $this->client->request('GET', '/auth/discord/callback?' . http_build_query(['code' => $code, 'state' => end(FakeDiscordGateway::$states)]));

        return $this->location();
    }

    /** @return array{path: string, query: array} la redirection vers le front */
    private function location(): array
    {
        $response = $this->client->getResponse();
        $this->assertSame(302, $response->getStatusCode(), (string) $response->getContent());
        $url = parse_url($response->headers->get('Location'));
        parse_str($url['query'] ?? '', $query);

        return ['path' => $url['path'], 'query' => $query];
    }

    private function chronicleText(User $viewer, int $characterId, string $type): ?string
    {
        foreach ($this->requestAs($viewer, 'GET', "/characters/$characterId/chronicle") as $entry) {
            if (($entry['type'] ?? null) === $type) {
                return $entry['text'];
            }
        }

        return null;
    }
}
