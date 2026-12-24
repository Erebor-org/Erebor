<?php

namespace App\Tests\Controller;

use App\Entity\Characters;
use App\Entity\User;
use App\Tests\DatabaseTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Le correctif des accès (24 décembre 2026) : un compte sans personnage, ou dont le personnage est
 * archivé, ne lit plus rien de la guilde. Toutes les routes du routeur sont balayées : une route
 * ajoutée plus tard est fermée sans qu'on y pense, sauf si elle rejoint OPEN_ROUTES ici et
 * `app.member_access.open_paths` dans services.yaml.
 */
class ActiveMemberAccessTest extends DatabaseTestCase
{
    /** Ce qui reste ouvert à un compte sans membre actif : son propre compte, et les pages publiques. */
    private const OPEN_ROUTES = [
        'api_login', 'api_register', 'api_register_characters',
        'discord_start', 'discord_callback', 'discord_exchange', 'discord_ticket', 'discord_ticket_link',
        'password_reset_show', 'password_reset_apply',
        'get_user_profile', 'check_user_disconnect',
        'me_password', 'me_discord_link_start', 'me_discord_unlink',
    ];

    private function character(string $pseudo, bool $archived = false): Characters
    {
        $character = $this->makeCharacter($pseudo, $this->makeRank('Néophyte ' . $pseudo, 0));
        $character->setIsArchived($archived);
        $this->em->flush();

        return $character;
    }

    private function user(string $name, array $roles, ?Characters $character): User
    {
        $user = $this->makeUser($name, $roles, $character);
        $this->em->flush();

        return $user;
    }

    /** @return iterable<string, array{0: string, 1: string}> nom => [méthode, chemin rempli] */
    private function closedRoutes(): iterable
    {
        foreach (static::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            $path = $route->getPath();
            // Les images publiques (sans compte) et les routes internes de Symfony.
            if (str_starts_with($name, '_') || in_array($name, self::OPEN_ROUTES, true)
                || str_starts_with($path, '/media/') || str_starts_with($path, '/taverne/ornaments/')) {
                continue;
            }
            $path = preg_replace_callback('/\{(\w+)\}/', function (array $m) use ($route, $name): string {
                $requirement = $route->getRequirement($m[1]);
                foreach (['1', 'x', 'dofusdle', 'daily', 'character', 'day', '2026-12', '2026-12-24', str_repeat('a', 64)] as $value) {
                    if ($requirement === null || preg_match('#^(?:' . $requirement . ')$#', $value)) {
                        return $value;
                    }
                }
                foreach (explode('|', $requirement) as $value) {
                    if (preg_match('#^[\w-]+$#', $value)) {
                        return $value;
                    }
                }
                $this->fail("Valeur d'essai à ajouter pour {$m[1]} de $name ($requirement)");
            }, $path);

            yield $name => [$route->getMethods()[0] ?? 'GET', $path];
        }
    }

    public function testNothingOfTheGuildIsOpenWithoutAnActiveMember(): void
    {
        $without = $this->user('sanspersonnage', ['ROLE_USER'], null);
        $archived = $this->user('ancien', ['ROLE_USER'], $this->character('Ancien', true));
        $archivedAnimator = $this->user('ancienne-animatrice', ['ROLE_ANIMATEUR'], $this->character('Animatrice', true));

        $open = [];
        $count = 0;
        foreach ($this->closedRoutes() as $name => [$method, $path]) {
            ++$count;
            // Les trois comptes se relaient : la règle ne dépend pas de la route.
            $user = [$without, $archived, $archivedAnimator][$count % 3];
            $body = $this->requestAs($user, $method, $path, $method === 'GET' ? null : []);
            // Refusé par ce correctif, ou déjà par access_control (rôle insuffisant, sans corps JSON).
            $refused = $this->client->getResponse()->getStatusCode() === 403 && in_array($body['error'] ?? null, ['not_member', null], true);
            if (!$refused) {
                $open[] = sprintf('%s %s (%s) : %d', $method, $path, $name, $this->client->getResponse()->getStatusCode());
            }
        }

        $this->assertGreaterThan(200, $count, 'le balayage couvre toute l\'API');
        $this->assertSame([], $open);
    }

    public function testArchivingClosesTheAccessAtOnceAndReturningOpensIt(): void
    {
        $character = $this->character('Corbalt');
        $user = $this->user('corbalt', ['ROLE_USER'], $character);
        $db = $this->em->getConnection();

        $this->requestAs($user, 'GET', '/characters/');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertTrue($this->requestAs($user, 'GET', '/user/profile')['member']);

        $db->executeStatement('UPDATE characters SET is_archived = true WHERE id = ?', [$character->getId()]);
        $body = $this->requestAs($user, 'GET', '/characters/');
        $this->assertSame([403, 'not_member'], [$this->client->getResponse()->getStatusCode(), $body['error'] ?? null]);
        $this->assertFalse($this->requestAs($user, 'GET', '/user/profile')['member']);

        $db->executeStatement('UPDATE characters SET is_archived = false WHERE id = ?', [$character->getId()]);
        $this->requestAs($user, 'GET', '/characters/');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
    }

    /** Un rôle de gestion garde l'accès : un Meneur sans personnage doit pouvoir réparer un compte. */
    public function testManagementRolesKeepTheirAccess(): void
    {
        foreach (['ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS', 'ROLE_DAMS'] as $role) {
            $user = $this->user('sans-' . $role, [$role], null);
            $this->requestAs($user, 'GET', '/characters/');
            $this->assertSame(200, $this->client->getResponse()->getStatusCode(), $role);
        }
    }

    public function testTheAccountItselfStaysReachable(): void
    {
        $user = $this->user('ancien', ['ROLE_USER'], $this->character('Ancien', true));

        $profile = $this->requestAs($user, 'GET', '/user/profile');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertFalse($profile['member']);
        $this->requestAs($user, 'GET', '/user/check-disconnect');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $this->requestAs($user, 'POST', '/me/password', ['password' => 'court']);
        $this->assertSame(400, $this->client->getResponse()->getStatusCode(), 'le contrôleur répond');
        $this->requestAs($user, 'POST', '/auth/discord/ticket/link', ['ticket' => 'inconnu']);
        $this->assertSame(400, $this->client->getResponse()->getStatusCode(), 'le contrôleur répond');
    }

    public function testAnAccountCreatedWithoutCharacterIsNotAMember(): void
    {
        $this->client->request('POST', '/register', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['username' => 'visiteur', 'password' => 'secret-1']));
        $this->assertSame(201, $this->client->getResponse()->getStatusCode());
        $this->assertFalse(json_decode($this->client->getResponse()->getContent(), true)['user']['member']);
    }

    public function testAnonymousStillGets401(): void
    {
        $this->client->request('GET', '/characters/');
        $this->assertSame(401, $this->client->getResponse()->getStatusCode());
    }
}
