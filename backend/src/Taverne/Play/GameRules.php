<?php

namespace App\Taverne\Play;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Les règles d'un jeu (spec 10, § 5) : comparaison d'un essai avec la cible (côté serveur,
 * toujours), indices, nombre d'essais. Dofusdle et Erebordle (`App\Taverne\Game`) ; les autres
 * jeux en 10b.
 *
 * Le retour d'un essai et un indice ne contiennent jamais la réponse ; seul answer() la donne,
 * et on ne l'appelle qu'une fois la partie finie. Une « énigme » est soit celle du jour, soit la
 * cible courante d'une course libre (`id` 0, `level` = la difficulté).
 */
#[AutoconfigureTag('app.taverne.rules')]
interface GameRules
{
    public function game(): string;

    /** Le nombre d'essais ratés qui fait perdre la partie (Norm : 15 partout). */
    public function maxGuesses(string $level): int;

    /** Le nombre d'indices du jeu (ils se débloquent dans l'ordre). */
    public function hintCount(): int;

    /**
     * Le nombre d'essais ratés après lequel le n-ième indice (à partir de 1) s'ouvre, en partie du
     * jour (spec 10, § 4 : les indices récompensent la persévérance, pas la vitesse). Le mode
     * libre n'est pas concerné : un indice y coûte du temps.
     */
    public function hintUnlockAfter(int $n): int;

    /**
     * Compare un essai à l'énigme. Les essais déjà joués (de la partie du jour, ou de la manche en
     * cours d'une course libre) disent où en est un jeu en plusieurs étapes : pièces trouvées,
     * maillon courant, manche bonus.
     *
     * @param array{id: int, game: string, level: string, day: string, answer_ref: int, data: array} $puzzle
     * @param array<int, array<string, mixed>> $guesses les essais gardés (GuessResult::entry())
     * @throws \App\Taverne\TaverneError si l'essai n'est pas valable (hors du vivier, inconnu…)
     */
    public function evaluate(array $puzzle, mixed $value, array $guesses = []): GuessResult;

    /**
     * Le n-ième indice (à partir de 1).
     *
     * @param array{id: int, game: string, level: string, day: string, answer_ref: int, data: array} $puzzle
     * Un indice de type `silhouette` n'a pas d'image : l'adresse (par jeton) est ajoutée par
     * PlayView, pour le membre et la partie.
     *
     * @return array<string, mixed> au moins `kind`
     */
    public function hint(array $puzzle, int $n): array;

    /**
     * La réponse, à montrer à la fin de la partie (ou pour les réponses d'hier).
     *
     * @return array<string, mixed> au moins `id` et `name`
     */
    public function answer(array $puzzle): array;

    /** L'image qu'une silhouette noircit (chemin relatif au pack), ou null. */
    public function silhouetteSource(array $puzzle): ?string;
}
