<?php

namespace App\Taverne;

use Doctrine\DBAL\Connection;

/**
 * Les étapes des commandes déjà faites pour un jour de Paris (`taverne_run`) : les commandes
 * passent souvent (toutes les 5 minutes pour minuit) et ne refont jamais une étape notée.
 */
final class TaverneRunLog
{
    public function __construct(private readonly Connection $db, private readonly ParisDay $paris)
    {
    }

    public function isDone(string $step, \DateTimeInterface $day): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM taverne_run WHERE step = ? AND day = ?', [$step, ParisDay::format($day)]);
    }

    /** Note l'étape ; faux si elle l'était déjà (une autre exécution l'a faite entre-temps). */
    public function markDone(string $step, \DateTimeInterface $day): bool
    {
        return $this->db->executeStatement(
            'INSERT INTO taverne_run (step, day, done_at) VALUES (?, ?, ?) ON CONFLICT DO NOTHING',
            [$step, ParisDay::format($day), $this->paris->now()->format(DATE_ATOM)],
        ) === 1;
    }
}
