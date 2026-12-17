<?php

namespace App\Events;

/**
 * Le hasard du tirage des équipes (spec 12.1 § 5) : `random_int`, mélange de Fisher-Yates.
 */
class TeamShuffler
{
    /**
     * @template T
     * @param list<T> $items
     * @return list<T>
     */
    public function shuffle(array $items): array
    {
        $items = array_values($items);
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }

        return $items;
    }

    /**
     * @template T
     * @param non-empty-list<T> $items
     * @return T
     */
    public function pick(array $items): mixed
    {
        return $items[random_int(0, count($items) - 1)];
    }
}
