<?php

namespace App\Taverne\Play;

/**
 * Un jeu dont le plateau est une image préparée par le serveur, qui change avec la partie
 * (Sortdle : l'icône floue qui se précise ; Fragment : le cadre qui s'élargit). L'image passe par
 * un jeton (TaverneController::image, genre `board`) ; son état se calcule toujours sur la
 * partie gardée côté serveur, jamais sur ce que dit le navigateur.
 */
interface BoardImage
{
    /**
     * L'image du plateau pour l'état de la partie, ou null si le jeu n'en montre pas à ce moment.
     *
     * @param array<int, array<string, mixed>> $guesses les essais gardés (de la manche, en libre)
     *
     * @return array{path: string, effect: string, params: array<string, int|float>}|null
     */
    public function boardImage(array $puzzle, array $guesses, bool $finished): ?array;
}
