<?php

namespace App\Taverne\Draw;

use App\Taverne\Game\SortdleRules;
use App\Taverne\TaverneVocabulary as V;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le vivier de Sortdle du jour : tous les sorts de classe dont l'icône est dans le pack (le mode
 * libre Facile, à l'étape 6, se limite aux 11 premiers de chaque classe).
 */
final class SortdlePool implements TargetPool
{
    public function __construct(
        private readonly SortdleRules $rules,
        #[Autowire('%app.taverne.no_repeat_days%')] private readonly int $noRepeatDays = 120,
    ) {
    }

    public function game(): string
    {
        return V::SORTDLE;
    }

    public function candidates(string $level): array
    {
        // Mode libre Facile : les 11 premiers sorts de chaque classe ; sinon tous.
        return $this->rules->pool($level === V::DIFF_FACILE ? SortdleRules::EASY_ORDER : null);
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
