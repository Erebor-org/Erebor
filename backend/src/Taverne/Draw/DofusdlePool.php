<?php

namespace App\Taverne\Draw;

use App\Taverne\TaverneVocabulary as V;
use App\Taverne\Game\MonsterCatalog;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le vivier de Dofusdle : aux deux niveaux, seuls des boss de donjon tombent en énigme (décision du
 * 15 décembre 2026, V::DRAWN_MONSTERS) ; Expert garde tout le bestiaire en essais. Seulement des
 * monstres actifs, tirables et complets (spec 10.1, § 1), et un seul par nom : deux homonymes
 * rendraient la réponse ambiguë.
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
        return $this->monsters->pool(array_values(array_intersect(V::DOFUSDLE_POOLS[$level] ?? [], V::DRAWN_MONSTERS)), V::DOFUSDLE);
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
