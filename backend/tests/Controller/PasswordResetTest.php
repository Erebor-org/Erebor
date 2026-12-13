<?php

namespace App\Tests\Controller;

use App\Controller\DiscordController;
use App\Entity\GuildEvent;
use App\Entity\User;
use App\Tests\DatabaseTestCase;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Mot de passe oublié (lot 08, étape 6c) : le lien à usage unique généré par un Owner, et le
 * nouveau mot de passe sans l'ancien juste après une connexion par Discord.
 */
class PasswordResetTest extends DatabaseTestCase
{
    private User $member;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // Un compteur de débit neuf pour chaque test (il est gardé sur fichiers).
        $this->client->setServerParameter('REMOTE_ADDR', sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254)));
        $character = $this->makeCharacter('Aragorn', $this->makeRank('Néophyte', 0));
        $this->em->flush();
        $this->member = $this->makeUser('aragorn', ['ROLE_USER'], $character);
        $this->owner = $this->makeUser('owner', ['ROLE_OWNERS']);
        $this->em->flush();
    }

    public function testOwnerIssuesALinkThatWorksOnce(): void
    {
        $issued = $this->requestAs($this->owner, 'POST', '/admin/users/' . $this->member->getId() . '/password-reset');
        $this->assertResponseIsSuccessful();
        $this->assertSame('aragorn', $issued['username']);
        $this->assertMatchesRegularExpression('#/mot-de-passe/[A-Za-z0-9_-]{43}$#', $issued['url']);
        $token = substr($issued['url'], strrpos($issued['url'], '/') + 1);
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM password_reset_ticket WHERE token_hash = ?', [$token]), 'seule l\'empreinte est gardée');

        // La page publique lit le lien, sans compte.
        $this->client->request('GET', "/password-reset/$token");
        $this->assertResponseIsSuccessful();
        $shown = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame(['aragorn', 'Aragorn'], [$shown['username'], $shown['pseudo']]);

        // Mot de passe trop court : refusé, le lien reste valable.
        $this->postJson("/password-reset/$token", ['password' => '123']);
        $this->assertResponseStatusCodeSame(400);

        $this->postJson("/password-reset/$token", ['password' => 'nouveau-secret']);
        $this->assertResponseIsSuccessful();
        $this->em->clear();
        $user = $this->em->find(User::class, $this->member->getId());
        $this->assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'nouveau-secret'));
        $this->assertNotNull($user->getForceDisconnectAt(), 'les sessions ouvertes sont coupées');

        // Un seul usage.
        $this->postJson("/password-reset/$token", ['password' => 'encore-autre']);
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('GET', "/password-reset/$token");
        $this->assertResponseStatusCodeSame(404);

        // Journal : génération et usage, dans la chronique de la table ronde seulement.
        $this->assertCount(1, $this->events(GuildEvent::PASSWORD_RESET_LINK));
        $this->assertCount(1, $this->events(GuildEvent::PASSWORD_RESET_DONE));
        $characterId = $user->getCharacterId();
        $lead = $this->makeUser('conseiller', ['ROLE_SUPER_ADMIN']);
        $this->em->flush();
        $this->assertContains(GuildEvent::PASSWORD_RESET_LINK, array_column($this->requestAs($lead, 'GET', "/characters/$characterId/chronicle"), 'type'));
        $this->assertNotContains(GuildEvent::PASSWORD_RESET_LINK, array_column($this->requestAs($user, 'GET', "/characters/$characterId/chronicle"), 'type'));
    }

    public function testANewLinkCancelsTheOldOneAndLinksExpire(): void
    {
        $first = $this->tokenOf($this->requestAs($this->owner, 'POST', '/admin/users/' . $this->member->getId() . '/password-reset'));
        $second = $this->tokenOf($this->requestAs($this->owner, 'POST', '/admin/users/' . $this->member->getId() . '/password-reset'));
        $this->client->request('GET', "/password-reset/$first");
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('GET', "/password-reset/$second");
        $this->assertResponseIsSuccessful();

        $this->em->getConnection()->executeStatement("UPDATE password_reset_ticket SET expires_at = NOW() - INTERVAL '1 minute'");
        $this->postJson("/password-reset/$second", ['password' => 'nouveau-secret']);
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/password-reset/pas-un-jeton');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testOnlyOwnersIssueLinksAndDamsIsProtected(): void
    {
        $id = $this->member->getId();
        foreach ([$this->makeUser('membre', ['ROLE_USER']), $this->makeUser('enroleur', ['ROLE_ADMIN']), $this->makeUser('table', ['ROLE_SUPER_ADMIN'])] as $user) {
            $this->em->flush();
            $this->requestAs($user, 'POST', "/admin/users/$id/password-reset");
            $this->assertResponseStatusCodeSame(403, $user->getUsername());
        }
        $this->client->request('POST', "/admin/users/$id/password-reset");
        $this->assertResponseStatusCodeSame(401);
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM password_reset_ticket'));

        $dams = $this->makeUser('dams', ['ROLE_DAMS']);
        $this->em->flush();
        $this->requestAs($this->owner, 'POST', '/admin/users/' . $dams->getId() . '/password-reset');
        $this->assertResponseStatusCodeSame(403, 'un Owner ne réinitialise pas ROLE_DAMS');
        $this->requestAs($dams, 'POST', '/admin/users/' . $dams->getId() . '/password-reset');
        $this->assertResponseIsSuccessful();
    }

    public function testPublicPagesAreRateLimited(): void
    {
        for ($i = 0; $i < 10; ++$i) {
            $this->client->request('GET', '/password-reset/inconnu');
        }
        $this->client->request('GET', '/password-reset/inconnu');
        $this->assertResponseStatusCodeSame(429);
    }

    /**
     * Derrière la passerelle du cluster (adresse privée), chaque visiteur a sa propre limite,
     * d'après X-Forwarded-For. Depuis une adresse publique, l'en-tête est ignoré : on ne
     * contourne pas la limite en l'inventant.
     */
    public function testTheLimitFollowsTheRealAddressBehindTheProxy(): void
    {
        $gateway = sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254));
        $this->client->setServerParameter('REMOTE_ADDR', $gateway);
        $visitor = fn (int $i) => sprintf('82.64.%d.%d', random_int(0, 255), $i + 1);

        // Douze visiteurs différents passent par la même passerelle : aucun n'est limité.
        for ($i = 0; $i < 12; ++$i) {
            $this->client->request('GET', '/password-reset/inconnu', [], [], ['HTTP_X_FORWARDED_FOR' => $visitor($i)]);
            $this->assertResponseStatusCodeSame(404);
        }
        // Un même visiteur reste limité à 10 par minute.
        $same = $visitor(100);
        for ($i = 0; $i < 10; ++$i) {
            $this->client->request('GET', '/password-reset/inconnu', [], [], ['HTTP_X_FORWARDED_FOR' => $same]);
        }
        $this->client->request('GET', '/password-reset/inconnu', [], [], ['HTTP_X_FORWARDED_FOR' => $same]);
        $this->assertResponseStatusCodeSame(429);

        // Une adresse publique qui envoie elle-même l'en-tête n'y gagne rien.
        $this->client->setServerParameter('REMOTE_ADDR', sprintf('8.8.%d.%d', random_int(0, 255), random_int(1, 254)));
        for ($i = 0; $i < 10; ++$i) {
            $this->client->request('GET', '/password-reset/inconnu', [], [], ['HTTP_X_FORWARDED_FOR' => $visitor($i)]);
        }
        $this->client->request('GET', '/password-reset/inconnu', [], [], ['HTTP_X_FORWARDED_FOR' => $visitor(200)]);
        $this->assertResponseStatusCodeSame(429);
    }

    public function testDiscordLoginAllowsANewPasswordWithoutTheOldOne(): void
    {
        $jwt = static::getContainer()->get(JWTTokenManagerInterface::class);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $this->member->setPassword($hasher->hashPassword($this->member, 'ancien-secret'));
        $this->em->flush();

        // Connexion par identifiant : l'ancien mot de passe reste exigé.
        $this->requestAs($this->member, 'POST', '/me/password', ['password' => 'nouveau-secret']);
        $this->assertResponseStatusCodeSame(403);

        // Jeton d'une connexion par Discord : plus besoin de l'ancien.
        $this->postJson('/me/password', ['password' => 'nouveau-secret'], $jwt->createFromPayload($this->member, ['amr' => DiscordController::AMR_DISCORD]));
        $this->assertResponseIsSuccessful();
        $this->em->clear();
        $this->assertTrue($hasher->isPasswordValid($this->em->find(User::class, $this->member->getId()), 'nouveau-secret'));

        // Après le délai, l'ancien est de nouveau exigé.
        $old = $jwt->createFromPayload($this->member, ['amr' => DiscordController::AMR_DISCORD, 'iat' => time() - DiscordController::DISCORD_RESET_WINDOW - 60]);
        $this->postJson('/me/password', ['password' => 'troisieme-secret'], $old);
        $this->assertResponseStatusCodeSame(403);
    }

    private function tokenOf(array $issued): string
    {
        return substr($issued['url'], strrpos($issued['url'], '/') + 1);
    }

    private function postJson(string $uri, array $body, ?string $token = null): void
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        $this->client->request('POST', $uri, [], [], $server, json_encode($body));
    }
}
