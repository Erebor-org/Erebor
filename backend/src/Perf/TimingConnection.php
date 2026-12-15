<?php

namespace App\Perf;

use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

/** Connexion mesurée par TimingMiddleware. */
final class TimingConnection extends AbstractConnectionMiddleware
{
    public function __construct(Connection $connection, private readonly QueryTimer $timer)
    {
        parent::__construct($connection);
    }

    public function prepare(string $sql): Statement
    {
        return new TimingStatement(parent::prepare($sql), $this->timer);
    }

    public function query(string $sql): Result
    {
        return $this->timer->query(fn () => parent::query($sql));
    }

    public function exec(string $sql): int|string
    {
        return $this->timer->query(fn () => parent::exec($sql));
    }
}
