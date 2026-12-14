<?php

namespace App\Taverne\Play;

/**
 * La norme commune des jeux de la Taverne (10b, réponse de Damien du 14 déc. 2026 : « le même
 * nombre d'essais partout ») : 15 essais ratés font perdre, trois indices gratuits s'ouvrent après
 * 4, 8 et 12 essais ratés. Le barème est dans Scoring.
 */
final class Norm
{
    public const MAX_MISSES = 15;
    public const HINT_EVERY = 4;
    public const HINTS = 3;
}
