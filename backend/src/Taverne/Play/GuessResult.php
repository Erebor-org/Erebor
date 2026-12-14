<?php

namespace App\Taverne\Play;

/** Le retour d'un essai : trouvé ou non, ce qui a été proposé (pour l'affichage) et le retour par colonne. */
final class GuessResult
{
    /**
     * @param array<string, mixed> $guess    ce qui a été proposé, tel qu'on le réaffiche (id, nom, image…)
     * @param array<string, mixed> $feedback le retour par colonne (vert, orange, rouge, flèches…)
     */
    public function __construct(
        public readonly bool $correct,
        public readonly array $guess,
        public readonly array $feedback,
    ) {
    }
}
