<?php

namespace App\Taverne\Draw;

use App\Taverne\TaverneVocabulary as V;
use App\Taverne\Game\MonsterCatalog;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le vivier de Dofusdle : Normal = les boss de donjon (spec 10.1, § 2) ; Expert = tout le
 * bestiaire tirable, archimonstres et avis de recherche compris (spec 10, § 5). Seulement des monstres actifs, tirables et complets (spec 10.1, § 1), et
 * un seul par nom : deux homonymes rendraient la réponse ambiguë.
 */
final class DofusdlePool implements TargetPool
{
    public function __construct(
        private readonly MonsterCatalog $monsters,
        #[Autowire('%app.taverne.no_repeat_days%')] private readonly int $noRepeatDays = 120,
    ) {
    }

    public function game(): string
    {
        return V::DOFUSDLE;
    }

    public function candidates(string $level): array
    {
        return $this->monsters->pool(V::DOFUSDLE_POOLS[$level] ?? [], V::DOFUSDLE);
    }

    public function noRepeatDays(): int
    {
        return $this->noRepeatDays;
    }

    public function preferNeverDrawn(): bool
    {
        return false;
    }
}
