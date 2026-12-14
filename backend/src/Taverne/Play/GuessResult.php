<?php

namespace App\Taverne\Play;

/**
 * Le retour d'un essai : ce qui a été proposé (pour l'affichage), le retour par colonne, et ce que
 * l'essai fait à la partie (10b : les jeux en plusieurs étapes).
 *
 * - `correct` : la partie est gagnée (Dofusdle : le bon monstre ; Panoplie : la dernière pièce).
 * - `miss` : l'essai compte comme raté (barème, indices, fin de partie). Par défaut, tout essai
 *   qui ne gagne pas ; une pièce trouvée de Panoplie, un maillon de la Chaîne ou un essai de la
 *   manche bonus de Sortdle ne sont pas ratés.
 * - `bonus` : des points ajoutés au score de la partie, sans dépasser le maximum (Sortdle).
 */
final class GuessResult
{
    public readonly bool $miss;

    /**
     * @param array<string, mixed> $guess    ce qui a été proposé, tel qu'on le réaffiche (id, nom, image…) ;
     *                                       `step` sépare les étapes pour le refus des essais répétés
     * @param array<string, mixed> $feedback le retour par colonne (vert, orange, rouge, flèches…)
     */
    public function __construct(
        public readonly bool $correct,
        public readonly array $guess,
        public readonly array $feedback,
        ?bool $miss = null,
        public readonly int $bonus = 0,
    ) {
        $this->miss = $miss ?? !$correct;
    }

    /** L'essai tel qu'on le garde dans la partie (taverne_play.guesses). */
    public function entry(): array
    {
        $entry = ['guess' => $this->guess, 'feedback' => $this->feedback, 'correct' => $this->correct, 'miss' => $this->miss];
        if ($this->bonus !== 0) {
            $entry['bonus'] = $this->bonus;
        }

        return $entry;
    }

    /** Les essais ratés d'une liste d'essais gardés (les anciens, sans `miss` : ceux qui n'ont pas gagné). */
    public static function misses(array $guesses): int
    {
        return count(array_filter($guesses, fn (array $g) => (bool) ($g['miss'] ?? !($g['correct'] ?? false))));
    }

    /** Les points bonus gagnés par une liste d'essais gardés. */
    public static function bonus(array $guesses): int
    {
        return array_sum(array_map(fn (array $g) => (int) ($g['bonus'] ?? 0), $guesses));
    }
}
