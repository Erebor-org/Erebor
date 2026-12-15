<?php

namespace App\Taverne\Draw;

use App\Taverne\Game\MonsterCatalog;
use App\Taverne\TaverneVocabulary as V;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le vivier de l'Avis de recherche : les boss de donjon tirables (seuls des boss tombent en énigme,
 * décision du 15 décembre 2026 ; les recherchés restent des essais), un par nom, complets pour
 * l'affiche (zone, niveau, famille, un butin avec icône : spec 10.1, § 1).
 */
final class AvisPool implements TargetPool
{
    public function __construct(
        private readonly MonsterCatalog $monsters,
        #[Autowire('%app.taverne.no_repeat_days%')] private readonly int $noRepeatDays = 120,
    ) {
    }

    public function game(): string
    {
        return V::AVIS;
    }

    public function candidates(string $level): array
    {
        return $this->monsters->pool(array_values(array_intersect(V::AVIS_POOL, V::DRAWN_MONSTERS)), V::AVIS);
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
