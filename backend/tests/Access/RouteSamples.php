<?php

namespace App\Tests\Access;

use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

/** Toutes les routes de l'application, avec un chemin d'essai valide pour chacune. */
final class RouteSamples
{
    /**
     * @param array<string, string> $values valeurs préférées par nom de paramètre
     * @return iterable<string, array{0: list<string>, 1: string, 2: Route}> nom => [méthodes, chemin, route]
     */
    public static function all(RouterInterface $router, array $values = []): iterable
    {
        foreach ($router->getRouteCollection() as $name => $route) {
            if (str_starts_with($name, '_')) {
                continue;
            }
            $path = preg_replace_callback('/\{(\w+)\}/', static function (array $m) use ($route, $name, $values): string {
                $requirement = $route->getRequirement($m[1]);
                $candidates = [$values[$m[1]] ?? null, '1', 'x', 'dofusdle', 'daily', 'character', 'day', '2026-12', '2026-12-24', str_repeat('a', 64), ...explode('|', (string) $requirement)];
                foreach ($candidates as $value) {
                    if ($value !== null && ($requirement === null || (preg_match('#^[\w-]+$#', $value) && preg_match('#^(?:' . $requirement . ')$#', $value)))) {
                        return $value;
                    }
                }
                throw new \LogicException("Valeur d'essai à ajouter pour {$m[1]} de $name ($requirement)");
            }, $route->getPath());

            yield $name => [$route->getMethods() ?: ['GET'], $path, $route];
        }
    }
}
