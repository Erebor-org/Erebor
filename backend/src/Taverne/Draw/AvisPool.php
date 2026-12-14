<?php

namespace App\Taverne\Draw;

use App\Taverne\Game\MonsterCatalog;
use App\Taverne\TaverneVocabulary as V;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le vivier de l'Avis de recherche : les monstres recherchés et les boss de donjon tirables, un par
 * nom, dont on connaît une zone (l'affiche la montre d'emblée). Les autres restent des essais valables.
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
        return $this->monsters->pool(V::AVIS_POOL, withZone: true);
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
