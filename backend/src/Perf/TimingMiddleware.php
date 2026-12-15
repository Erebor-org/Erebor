<?php

namespace App\Perf;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/**
 * Mesure chaque connexion et chaque requête SQL (QueryTimer). Deux appels à hrtime() par requête :
 * rien de mesurable à côté d'un aller-retour vers la base.
 */
#[AsMiddleware]
final class TimingMiddleware implements Middleware
{
    public function __construct(private readonly QueryTimer $timer)
    {
    }

    public function wrap(Driver $driver): Driver
    {
        $timer = $this->timer;

        return new class($driver, $timer) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly QueryTimer $timer)
            {
                parent::__construct($driver);
            }

            public function connect(#[\SensitiveParameter] array $params): Connection
            {
                $connection = $this->timer->connect(fn () => parent::connect($params));

                return new TimingConnection($connection, $this->timer);
            }
        };
    }
}
