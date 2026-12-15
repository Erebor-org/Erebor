<?php

namespace App\Taverne\Draw;

use App\Taverne\Game\FragmentRules;
use App\Taverne\Game\MonsterCatalog;
use App\Taverne\TaverneVocabulary as V;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le vivier de Fragment : les boss de donjon tirables (un par nom) et les classes qui ont une
 * illustration dans le pack, notées par l'opposé de leur id (voir FragmentRules).
 */
final class FragmentPool implements TargetPool
{
    public function __construct(
        private readonly MonsterCatalog $monsters,
        private readonly FragmentRules $rules,
        #[Autowire('%app.taverne.no_repeat_days%')] private readonly int $noRepeatDays = 120,
    ) {
    }

    public function game(): string
    {
        return V::FRAGMENT;
    }

    public function candidates(string $level): array
    {
        return array_merge(
            array_map(fn (int $id) => -$id, array_keys($this->rules->playableBreeds())),
            $this->monsters->pool(V::FRAGMENT_MONSTERS, V::FRAGMENT),
        );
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
