<?php

namespace App\Taverne\Draw;

use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le vivier d'Erebordle : les personnages principaux des membres actifs (non archivés), tous par
 * défaut (décision du 14 décembre). On tire d'abord ceux qui ne sont jamais sortis ; ensuite, pas
 * deux fois le même en 30 jours.
 */
final class ErebordlePool implements TargetPool
{
    public function __construct(
        private readonly Connection $db,
        #[Autowire('%app.taverne.erebordle_no_repeat_days%')] private readonly int $noRepeatDays = 30,
    ) {
    }

    public function game(): string
    {
        return V::EREBORDLE;
    }

    public function candidates(string $level): array
    {
        return array_map('intval', $this->db->fetchFirstColumn('SELECT id FROM characters WHERE is_archived = false ORDER BY id'));
    }

    public function noRepeatDays(): int
    {
        return $this->noRepeatDays;
    }

    public function preferNeverDrawn(): bool
    {
        return true;
    }
}
