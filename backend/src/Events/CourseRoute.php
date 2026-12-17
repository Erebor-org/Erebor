<?php

namespace App\Events;

use App\Entity\Events\CourseStep;

/**
 * Le parcours d'un coureur de la course d'orientation (spec 12.2 § 2) : les étapes dans l'ordre.
 * Avec les départs décalés, les étapes intermédiaires (toutes sauf la dernière) tournent de
 * `start_offset` ; l'arrivée reste la dernière pour tout le monde. Classe pure : les étapes sont
 * comparées par identité (les mêmes objets de l'EntityManager).
 */
final class CourseRoute
{
    /** @param list<CourseStep> $steps */
    private function __construct(private readonly array $steps)
    {
    }

    /** @param list<CourseStep> $steps toutes les étapes de la course, dans l'ordre des positions */
    public static function of(array $steps, int $offset): self
    {
        $steps = array_values($steps);
        $middle = array_slice($steps, 0, -1);
        $n = count($middle);
        if ($n < 2 || $offset % $n === 0) {
            return new self($steps);
        }
        $shift = $offset % $n;

        return new self([...array_slice($middle, $shift), ...array_slice($middle, 0, $shift), $steps[count($steps) - 1]]);
    }

    /**
     * Les décalages distribués au top départ, à tour de rôle (coureur 1 : 0, coureur 2 : 1…), modulo
     * le nombre d'étapes intermédiaires. Tous à 0 sans départs décalés.
     *
     * @return list<int>
     */
    public static function offsets(int $runners, int $stepCount, bool $shifted): array
    {
        $middle = $stepCount - 1;
        $offsets = [];
        for ($i = 0; $i < $runners; $i++) {
            $offsets[] = $shifted && $middle >= 2 ? $i % $middle : 0;
        }

        return $offsets;
    }

    /** @return list<CourseStep> */
    public function steps(): array
    {
        return $this->steps;
    }

    public function first(): ?CourseStep
    {
        return $this->steps[0] ?? null;
    }

    /** L'étape qui suit, ou null après l'arrivée. */
    public function after(CourseStep $step): ?CourseStep
    {
        $i = $this->indexOf($step);

        return $i < 0 ? null : ($this->steps[$i + 1] ?? null);
    }

    public function isLast(CourseStep $step): bool
    {
        return $this->steps !== [] && $this->steps[count($this->steps) - 1] === $step;
    }

    /** La place de l'étape dans ce parcours (0 = la première), -1 si elle n'y est pas. */
    public function indexOf(CourseStep $step): int
    {
        $i = array_search($step, $this->steps, true);

        return $i === false ? -1 : $i;
    }

    public function count(): int
    {
        return count($this->steps);
    }
}
