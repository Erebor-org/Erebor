<?php

namespace App\Taverne;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le barème d'une partie du jour (spec 10, § 4) : 50 au premier essai, −5 par essai de plus,
 * −10 par indice, au minimum 10 si la réponse est trouvée, 0 sinon. Dofusdle Expert : le même
 * barème multiplié par `app.taverne.expert_weight` (1,5), arrondi à l'unité : 75 au plus,
 * 15 au minimum, 15 par indice.
 */
final class Scoring
{
    public const MAX = 50;
    public const PER_EXTRA_GUESS = 5;
    public const PER_HINT = 10;
    public const FLOOR = 10;

    public function __construct(
        #[Autowire('%app.taverne.expert_weight%')] private readonly float $expertWeight = 1.5,
    ) {
    }

    public function daily(bool $won, int $guesses, int $hints, string $game, string $level): int
    {
        if (!$won) {
            return 0;
        }
        $base = max(self::FLOOR, self::MAX - self::PER_EXTRA_GUESS * max(0, $guesses - 1) - self::PER_HINT * $hints);

        return (int) round($base * $this->weight($game, $level));
    }

    public function weight(string $game, string $level): float
    {
        return $game === TaverneVocabulary::DOFUSDLE && $level === TaverneVocabulary::LEVEL_EXPERT ? $this->expertWeight : 1.0;
    }

    /** Le plus haut score possible d'une énigme (50, ou 75 en Dofusdle Expert). */
    public function max(string $game, string $level): int
    {
        return (int) round(self::MAX * $this->weight($game, $level));
    }
}
