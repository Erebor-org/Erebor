<?php

namespace App\Taverne\Draw;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Le vivier d'un jeu du jour : les cibles qu'on peut tirer pour un niveau (spec 10, § 4).
 */
#[AutoconfigureTag('app.taverne.pool')]
interface TargetPool
{
    public function game(): string;

    /** @return int[] les ids des cibles possibles (monstres, personnages…) */
    public function candidates(string $level): array;

    /** Une cible tirée ne revient pas avant ce nombre de jours (si le vivier le permet). */
    public function noRepeatDays(): int;

    /** Vrai si l'on tire d'abord les cibles jamais sorties (Erebordle : tous les membres y passent). */
    public function preferNeverDrawn(): bool;
}
