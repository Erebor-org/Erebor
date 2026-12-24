<?php

namespace App\Tests\Access;

use App\Service\AppSettings;
use App\Tests\DatabaseTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\AccessMapInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Lot 16, § 8 : la matrice des droits. `access-matrix.txt` dit, pour chaque route, le rôle exigé par
 * access_control et par #[IsGranted]. Une route nouvelle, sans règle ou dont le droit change fait
 * échouer le test : mettre le fichier à jour est alors un choix visible dans la PR.
 *
 *   UPDATE_ACCESS_MATRIX=1 php bin/phpunit --filter AccessMatrixTest
 */
class AccessMatrixTest extends DatabaseTestCase
{
    private const FILE = __DIR__ . '/access-matrix.txt';
    private const CLOSED = 'ROLE_ROUTE_SANS_REGLE';

    /** @return array<string, list<string>> « MÉTHODE nom » => exigences */
    private function required(): array
    {
        $map = static::getContainer()->get('security.access_map');
        $this->assertInstanceOf(AccessMapInterface::class, $map);
        $matrix = [];
        foreach (RouteSamples::all(static::getContainer()->get(RouterInterface::class)) as $name => [$methods, $path, $route]) {
            foreach ($methods as $method) {
                [$roles] = $map->getPatterns(Request::create($path, $method));
                $matrix["$method $name"] = array_values(array_unique([...($roles ?? [self::CLOSED]), ...$this->attributes($route->getDefault('_controller'))]));
            }
        }
        ksort($matrix);

        return $matrix;
    }

    /** @return list<string> */
    private function attributes(mixed $controller): array
    {
        if (!is_string($controller) || !str_contains($controller, '::')) {
            return [];
        }
        $method = new \ReflectionMethod(...explode('::', $controller));

        return array_map(
            static fn (\ReflectionAttribute $a) => (string) $a->newInstance()->attribute,
            [...$method->getDeclaringClass()->getAttributes(IsGranted::class), ...$method->getAttributes(IsGranted::class)],
        );
    }

    public function testEveryRouteHasItsRule(): void
    {
        $matrix = $this->required();
        $this->assertSame([], array_keys(array_filter($matrix, fn (array $r) => in_array(self::CLOSED, $r, true))), 'route(s) sans règle dans security.yaml');

        $text = implode("\n", array_map(fn (string $route, array $roles) => $route . ' : ' . implode(' + ', $roles), array_keys($matrix), $matrix)) . "\n";
        if (getenv('UPDATE_ACCESS_MATRIX')) {
            file_put_contents(self::FILE, $text);
        }
        $this->assertStringEqualsFile(self::FILE, $text);
    }

    /** Les deux réglages allumés : un visiteur, un voyageur et un ami essaient toute l'API. */
    public function testOnlyTheListedRoutesAnswerToOutsiders(): void
    {
        $settings = static::getContainer()->get(AppSettings::class);
        $settings->set(AppSettings::OPEN_TO_FRIENDS, true);
        $settings->set(AppSettings::OPEN_TO_TRAVELERS, true);
        $traveler = $this->makeUser('voyageur', ['ROLE_USER']);
        $friend = $this->makeUser('ami', ['ROLE_USER'])->setDiscordRoles(false, true);
        $this->em->flush();

        $public = $open = [];
        foreach ($this->required() as $route => $roles) {
            if (in_array('PUBLIC_ACCESS', $roles, true)) {
                $public[] = $route;
            } elseif ($roles === ['ROLE_VOYAGEUR'] || $roles === ['ROLE_AMI']) {
                $open[] = $route;
            }
        }
        $wrong = [];
        foreach (RouteSamples::all(static::getContainer()->get(RouterInterface::class)) as $name => [$methods, $path]) {
            foreach ($methods as $method) {
                $route = "$method $name";
                if (in_array($route, $public, true) || $name === '_logout_main') {
                    continue;
                }
                $this->client->request($method, $path);
                if ($this->client->getResponse()->getStatusCode() !== 401) {
                    $wrong[] = "$route, visiteur : " . $this->client->getResponse()->getStatusCode();
                }
                foreach (['voyageur' => $traveler, 'ami' => $friend] as $who => $user) {
                    $this->requestAs($user, $method, $path, $method === 'GET' ? null : []);
                    $refused = $this->client->getResponse()->getStatusCode() === 403;
                    if ($refused === in_array($route, $open, true)) {
                        $wrong[] = "$route, $who : " . $this->client->getResponse()->getStatusCode();
                    }
                }
            }
        }
        $this->assertSame([], $wrong);
        $this->assertSame([
            'DELETE me_discord_unlink', 'GET check_user_disconnect', 'GET get_user_profile', 'POST me_discord_link_start', 'POST me_password', 'PUT me_character',
        ], $open, 'ce qu\'un ami ou un voyageur peut appeler');
    }
}
