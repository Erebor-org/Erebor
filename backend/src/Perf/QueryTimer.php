<?php

namespace App\Perf;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Compte, pour la requête HTTP en cours, les connexions à la base et les requêtes SQL, et le temps
 * passé à les attendre (audit des lenteurs, docs/audits/performance-etape0.md). Alimenté par
 * TimingMiddleware, lu par SlowRequestListener.
 */
final class QueryTimer implements ResetInterface
{
    private int $queries = 0;
    private float $queryMs = 0.0;
    private int $connections = 0;
    private float $connectMs = 0.0;

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function query(callable $operation): mixed
    {
        $start = hrtime(true);
        try {
            return $operation();
        } finally {
            ++$this->queries;
            $this->queryMs += (hrtime(true) - $start) / 1e6;
        }
    }

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function connect(callable $operation): mixed
    {
        $start = hrtime(true);
        try {
            return $operation();
        } finally {
            ++$this->connections;
            $this->connectMs += (hrtime(true) - $start) / 1e6;
        }
    }

    /** @return array{sqlQueries: int, sqlMs: int, dbConnections: int, dbConnectMs: int} */
    public function summary(): array
    {
        return [
            'sqlQueries' => $this->queries,
            'sqlMs' => (int) round($this->queryMs),
            'dbConnections' => $this->connections,
            'dbConnectMs' => (int) round($this->connectMs),
        ];
    }

    public function reset(): void
    {
        $this->queries = 0;
        $this->queryMs = 0.0;
        $this->connections = 0;
        $this->connectMs = 0.0;
    }
}
