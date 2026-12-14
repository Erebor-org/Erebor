<?php

namespace App\Taverne\Draw;

use App\Taverne\Game\ArtisanRules;
use App\Taverne\TaverneVocabulary as V;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le vivier de la Chaîne d'artisan du jour : les objets (jusqu'au niveau 100) d'où part une
 * chaîne complète de quatre objets.
 */
final class ArtisanPool implements TargetPool
{
    public function __construct(
        private readonly ArtisanRules $rules,
        #[Autowire('%app.taverne.no_repeat_days%')] private readonly int $noRepeatDays = 120,
    ) {
    }

    public function game(): string
    {
        return V::ARTISAN;
    }

    public function candidates(string $level): array
    {
        return $this->rules->pool(ArtisanRules::maxLevel($level));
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
