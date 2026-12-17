<?php

namespace App\Taverne\Game;

use App\Dofus\DofusAssets;
use App\Taverne\Play\GameRules;
use App\Taverne\Play\GuessResult;
use App\Taverne\Play\Norm;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;

/**
 * Dofusdle (spec 10, § 5 ; plan, § 3.6) : deviner un monstre. Colonnes Région, Zone (vert :
 * mêmes ensembles, orange : au moins une en commun), Niveau (↑↓ sur le niveau du plus petit
 * grade), Famille (orange : même super-famille), Type. Indices : première lettre, zone exacte,
 * silhouette (ordre du 14 déc. 2026). 15 essais ;
 * en partie du jour, un indice gratuit s'ouvre tous les 4 essais ratés (décision du 14 déc. 2026).
 *
 * Un essai est un monstre **du vivier du niveau** (Normal : les boss de donjon seulement, spec
 * 10.1, § 2 ; Expert : tout le bestiaire), donné
 * par son id ou son nom ; deux homonymes comptent pour un (le plus petit id, comme au tirage).
 *
 * Un essai dont toutes les colonnes sont vertes gagne (décision du 17 décembre 2026) : certains
 * monstres ont exactement les mêmes colonnes (Blops royaux, Gelées royales, Tynril, Dopeuls de
 * Temple…) et rien ne les départage. L'essai porte alors `twin` ; la fin montre la vraie réponse.
 */
final class DofusdleRules implements GameRules
{
    public const MAX_GUESSES = Norm::MAX_MISSES;
    public const HINT_EVERY = Norm::HINT_EVERY;
    private const ZONES_SHOWN = 3;

    public function __construct(private readonly MonsterCatalog $monsters, private readonly DofusAssets $assets)
    {
    }

    public function game(): string
    {
        return V::DOFUSDLE;
    }

    public function maxGuesses(string $level): int
    {
        return self::MAX_GUESSES;
    }

    /** Essais ratés après lesquels le n-ième indice s'ouvre (partie du jour) : 4, 8, 12. */
    public function hintUnlockAfter(int $n): int
    {
        return self::HINT_EVERY * $n;
    }

    public function hintCount(): int
    {
        return 3;
    }

    public function evaluate(array $puzzle, mixed $value, array $guesses = []): GuessResult
    {
        $level = $puzzle['level'];
        $guess = $this->monster($this->resolve($value, $level, $puzzle['answer_ref']));
        $answer = $this->monster($puzzle['answer_ref']);
        $same = Feedback::fold($guess['name']) === Feedback::fold($answer['name']);

        [$levelState, $arrow] = Feedback::compare($guess['level'], $answer['level']);
        $family = $guess['raceId'] === $answer['raceId'] ? Feedback::GOOD
            : ($guess['superRaceId'] !== null && $guess['superRaceId'] === $answer['superRaceId'] ? Feedback::PARTIAL : Feedback::BAD);
        $feedback = [
            'region' => Feedback::cell($guess['areas'], Feedback::sets($guess['areaIds'], $answer['areaIds'])),
            'zone' => Feedback::cell($guess['subareas'], Feedback::sets($guess['subareaIds'], $answer['subareaIds'])),
            'level' => Feedback::cell($guess['level'], $levelState, $arrow),
            'family' => Feedback::cell($guess['race'], $family),
            'type' => Feedback::cell(V::MONSTER_TYPES[$guess['type']] ?? $guess['type'], $guess['type'] === $answer['type'] ? Feedback::GOOD : Feedback::BAD),
        ];
        $twin = !$same && array_filter($feedback, fn (array $cell) => $cell['state'] !== Feedback::GOOD) === [];

        return new GuessResult($same || $twin, [
            'id' => $guess['id'],
            'name' => $guess['name'],
            'image' => $this->assets->monster($guess['gfxId']),
        ] + ($twin ? ['twin' => true] : []), $feedback);
    }

    public function hint(array $puzzle, int $n): array
    {
        $answer = $this->monster($puzzle['answer_ref']);

        return match ($n) {
            1 => ['kind' => 'letter', 'label' => 'Première lettre', 'value' => Feedback::firstLetter($answer['name'])],
            2 => ['kind' => 'zone', 'label' => 'Zone exacte', 'value' => array_slice($answer['subareas'], 0, self::ZONES_SHOWN), 'more' => max(0, count($answer['subareas']) - self::ZONES_SHOWN),
                'empty' => $answer['subareas'] === [] ? 'Ce monstre n\'a pas de zone connue.' : null],
            default => ['kind' => 'silhouette', 'label' => 'Silhouette'],
        };
    }

    public function answer(array $puzzle): array
    {
        $m = $this->monster($puzzle['answer_ref']);

        return ['id' => $m['id'], 'name' => $m['name'], 'image' => $this->assets->monster($m['gfxId']), 'type' => V::MONSTER_TYPES[$m['type']] ?? $m['type'], 'level' => $m['level']];
    }

    public function silhouetteSource(array $puzzle): ?string
    {
        $gfx = $this->monster($puzzle['answer_ref'])['gfxId'];

        return $gfx !== null ? sprintf('images/monsters/%d.webp', $gfx) : null;
    }

    /**
     * L'id du monstre essayé, ramené au représentant de son nom dans le vivier du niveau.
     *
     * @throws TaverneError hors du vivier ou inconnu
     */
    public function resolve(mixed $value, string $level, ?int $answer = null): int
    {
        $types = V::DOFUSDLE_POOLS[$level] ?? throw TaverneError::invalid('Niveau inconnu.');

        return $this->monsters->resolve($value, $types, $level === V::LEVEL_NORMAL
            ? 'En Normal, seuls les boss de donjon sont en jeu.'
            : 'Ce monstre n\'est pas en jeu.', V::DOFUSDLE, $answer);
    }

    private function monster(int $id): array
    {
        return $this->monsters->get($id);
    }
}
