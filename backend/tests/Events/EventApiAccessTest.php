<?php

namespace App\Tests\Events;

use App\Events\EventVocabulary as V;
use Symfony\Component\Routing\RouterInterface;

/**
 * Lot 12, étape 2 : les droits de l'API (spec 12, § 7 et § 15). Toute route de gestion est
 * refusée à un membre et à un ROLE_ADMIN seul, et ouverte à l'animateur seul, à SUPER_ADMIN,
 * OWNERS et DAMS ; un brouillon est en 404 pour qui ne gère pas.
 */
class EventApiAccessTest extends EventsTestCase
{
    /** @return iterable<string, array{list<string>, bool}> */
    public static function roles(): iterable
    {
        yield 'membre' => [['ROLE_USER'], false];
        yield 'ROLE_ADMIN seul' => [['ROLE_ADMIN'], false];
        yield 'animateur seul' => [['ROLE_ANIMATEUR'], true];
        yield 'SUPER_ADMIN' => [['ROLE_SUPER_ADMIN'], true];
        yield 'OWNERS' => [['ROLE_OWNERS'], true];
        yield 'DAMS' => [['ROLE_DAMS'], true];
    }

    /**
     * Chaque route de gestion déclarée (relevée dans le routeur, pour qu'aucune n'échappe au
     * voter) : 403 sans le droit ; sinon, jamais 403.
     *
     * @dataProvider roles
     */
    public function testEveryManagementRouteChecksTheVoter(array $roles, bool $allowed): void
    {
        $user = $this->member('Testeur', $roles);
        $event = $this->event();
        $routes = [];
        foreach (static::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            if (!str_starts_with($name, 'admin_events_') && !str_starts_with($name, 'admin_media_')) {
                continue;
            }
            $path = strtr($route->getPath(), ['{id}' => (string) $event->getId(), '{slotId}' => '999999', '{userId}' => '999999', '{entryId}' => '999999', '{teamId}' => '999999', '{runnerId}' => '999999']);
            foreach ($route->getMethods() as $method) {
                $routes[] = [$method, $path];
            }
        }
        $this->assertGreaterThanOrEqual(30, count($routes), 'toutes les routes de gestion sont relevées');

        foreach ($routes as [$method, $path]) {
            $this->requestAs($user, $method, $path, $method === 'GET' ? null : []);
            if ($allowed) {
                $this->assertNotSame(403, $this->status(), "$method $path");
            } else {
                $this->assertSame(403, $this->status(), "$method $path");
            }
        }
    }

    /** @dataProvider roles */
    public function testADraftIsOnlyVisibleToManagers(array $roles, bool $allowed): void
    {
        $user = $this->member('Lecteur', $roles);
        $draft = $this->event(V::QUIZ, ['setStatus' => V::DRAFT]);
        $published = $this->event();
        $slug = $draft->getSlug();

        foreach (['GET' => ["/events/$slug", "/events/$slug.ics", "/events/$slug/draws", "/events/$slug/skins"], 'POST' => ["/events/$slug/registration"]] as $method => $uris) {
            foreach ($uris as $uri) {
                $this->requestAs($user, $method, $uri, $method === 'POST' ? [] : null);
                if ($allowed) {
                    // /draws et /skins répondent 404 « pas un loto / pas un skin », avec ce message-là.
                    $error = json_decode($this->client->getResponse()->getContent() ?: '{}', true)['message'] ?? '';
                    $this->assertFalse($this->status() === 404 && $error === 'Événement introuvable.', "$method $uri");
                } else {
                    $this->assertSame(404, $this->status(), "$method $uri");
                }
            }
        }
        if ($allowed) {
            $this->assertSame($slug, $this->requestAs($user, 'GET', "/events/$slug")['slug']);
        }

        // La liste des membres ne montre jamais un brouillon, même aux gestionnaires.
        $list = $this->requestAs($user, 'GET', '/events');
        $slugs = array_column(array_merge($list['upcoming'], $list['live'], $list['done']), 'slug');
        $this->assertContains($published->getSlug(), $slugs);
        $this->assertNotContains($slug, $slugs);
    }

    public function testMembersOnlyNeedAnAccount(): void
    {
        $member = $this->member('Membre');
        $this->client->request('GET', '/events');
        $this->assertSame(401, $this->status());
        $this->client->request('GET', '/admin/events');
        $this->assertSame(401, $this->status());

        $this->requestAs($member, 'GET', '/events');
        $this->assertSame(200, $this->status());
        $this->requestAs($member, 'GET', '/events/ranking');
        $this->assertSame(200, $this->status());
    }

    public function testWritingNeedsAnActiveMainCharacter(): void
    {
        $event = $this->event();
        // Un rôle de gestion : sans personnage, un simple compte est arrêté avant (MemberAccessListener).
        $sans = $this->makeUser('sans-perso', ['ROLE_ADMIN']);
        $this->em->flush();
        $response = $this->requestAs($sans, 'POST', '/events/' . $event->getSlug() . '/registration', []);
        $this->assertSame(403, $this->status());
        $this->assertSame('no_character', $response['error']);

        // La lecture reste permise.
        $this->requestAs($sans, 'GET', '/events/' . $event->getSlug());
        $this->assertSame(200, $this->status());
    }

    public function testReservedWordsAreNeverAnEventPage(): void
    {
        $member = $this->member('Curieux');
        foreach (['/events/classement', '/events/classement/', '/events/gestion/registration', '/events/type-polls', '/events/ideas', '/events/next.ics'] as $uri) {
            $this->requestAs($member, 'GET', $uri);
            $this->assertContains($this->status(), [404, 405], $uri . " → " . $this->client->getResponse()->headers->get("Location"));
        }
        $this->requestAs($member, 'GET', '/events/next');
        $this->assertSame(200, $this->status());
    }
}
