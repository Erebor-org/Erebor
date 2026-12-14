<?php

namespace App\Taverne\Play;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Les règles d'un jeu (spec 10, § 5) : comparaison d'un essai avec la cible (côté serveur,
 * toujours), indices, nombre d'essais. Dofusdle et Erebordle à l'étape 3 ; les autres jeux en 10b.
 *
 * Le retour d'un essai et un indice ne contiennent jamais la réponse.
 */
#[AutoconfigureTag('app.taverne.rules')]
interface GameRules
{
    public function game(): string;

    public function maxGuesses(string $level): int;

    /** Le nombre d'indices du jeu (ils se débloquent dans l'ordre). */
    public function hintCount(): int;

    /**
     * Compare un essai à l'énigme.
     *
     * @param array{id: int, game: string, level: string, day: string, answer_ref: int, data: array} $puzzle
     * @throws \App\Taverne\TaverneError si l'essai n'est pas valable (hors du vivier, inconnu…)
     */
    public function evaluate(array $puzzle, mixed $value): GuessResult;

    /**
     * Le n-ième indice (à partir de 1).
     *
     * @param array{id: int, game: string, level: string, day: string, answer_ref: int, data: array} $puzzle
     * @return array<string, mixed>
     */
    public function hint(array $puzzle, int $n): array;
}
