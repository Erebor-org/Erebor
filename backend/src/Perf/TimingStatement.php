<?php

namespace App\Perf;

use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

/** Requête préparée mesurée par TimingMiddleware. */
final class TimingStatement extends AbstractStatementMiddleware
{
    public function __construct(Statement $statement, private readonly QueryTimer $timer)
    {
        parent::__construct($statement);
    }

    public function execute(): Result
    {
        return $this->timer->query(fn () => parent::execute());
    }
}
