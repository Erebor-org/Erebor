<?php

namespace App\Taverne\Play;

/**
 * Un jeu dont le plateau montre des informations dès le départ (l'affiche de l'Avis de
 * recherche : zone et niveau). Elles ne sont envoyées qu'une fois la partie ouverte (« Jouer »),
 * et jamais la réponse.
 */
interface BoardData
{
    /**
     * @param array<int, array<string, mixed>> $guesses les essais gardés
     *
     * @return array<string, mixed>
     */
    public function boardData(array $puzzle, array $guesses, bool $finished): array;
}
