<?php

namespace App\Taverne\Play;

/**
 * Un jeu dont la partie peut être acquise avant sa fin (10b, Sortdle) : la classe trouvée, il
 * reste une manche bonus. Une partie acquise ne se perd plus : l'arrêter (« Garder mes points »)
 * ou la laisser en cours à minuit la termine gagnée, sans le bonus.
 */
interface BonusRound
{
    /**
     * @param array{id: int, game: string, level: string, day: string, answer_ref: int, data: array} $puzzle
     * @param array<int, array<string, mixed>> $guesses les essais gardés
     */
    public function settled(array $puzzle, array $guesses): bool;
}
