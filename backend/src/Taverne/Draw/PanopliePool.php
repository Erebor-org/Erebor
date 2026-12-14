<?php

namespace App\Taverne\Draw;

use App\Taverne\Game\PanoplieRules;
use App\Taverne\TaverneVocabulary as V;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le vivier de Panoplie du jour : les panoplies du niveau 100 à 200, d'au moins 4 pièces, hors
 * apparat, dont toutes les icônes sont dans le pack.
 */
final class PanopliePool implements TargetPool
{
    public function __construct(
        private readonly PanoplieRules $rules,
        #[Autowire('%app.taverne.no_repeat_days%')] private readonly int $noRepeatDays = 120,
    ) {
    }

    public function game(): string
    {
        return V::PANOPLIE;
    }

    public function candidates(string $level): array
    {
        return $this->rules->pool(...PanoplieRules::DAILY_LEVELS);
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
