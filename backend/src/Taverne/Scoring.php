<?php

namespace App\Taverne;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le barème d'une partie du jour (spec 10, § 4), le même pour tous les jeux (10b) : 50, −5 par
 * essai raté, au minimum 10 si la réponse est trouvée, 0 sinon. Seuls les essais ratés comptent
 * (Dofusdle : tous les essais avant le bon) ; les indices sont gratuits (décision du 14 déc. 2026).
 * Des points bonus (Sortdle) s'ajoutent sans dépasser 50. Dofusdle Expert : le même barème multiplié par
 * `app.taverne.expert_weight` (1,5), arrondi à l'unité : 75 au plus, 15 au minimum.
 */
final class Scoring
{
    public const MAX = 50;
    public const PER_MISS = 5;
    public const FLOOR = 10;

    public function __construct(
        #[Autowire('%app.taverne.expert_weight%')] private readonly float $expertWeight = 1.5,
    ) {
    }

    public function daily(bool $won, int $misses, string $game, string $level, int $bonus = 0): int
    {
        if (!$won) {
            return 0;
        }
        $base = min(self::MAX, max(self::FLOOR, self::MAX - self::PER_MISS * max(0, $misses)) + max(0, $bonus));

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
