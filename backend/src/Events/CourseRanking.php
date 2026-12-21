<?php

namespace App\Events;

/**
 * Le classement de la course d'orientation (spec 12.2 § 3), le même pour le direct et pour les
 * résultats : d'abord les coureurs arrivés, au chrono (de `course_started_at` à l'arrivée, à la
 * seconde) ; puis les autres (abandons compris), au nombre d'étapes passées, puis à l'heure de leur
 * dernière validation (la plus tôt d'abord). Les ex æquo partagent la place (1, 1, 3). Classe pure.
 */
final class CourseRanking
{
    /**
     * @template K of array-key
     * @param list<array{key: K, finishedAt: ?\DateTimeImmutable, validated: int, lastValidatedAt: ?\DateTimeImmutable}> $rows
     * @return list<array{key: K, place: int, chrono: ?int}>
     */
    public static function rank(\DateTimeImmutable $startedAt, array $rows): array
    {
        $sortable = array_map(fn (array $r) => [
            'key' => $r['key'],
            'chrono' => $r['finishedAt'] !== null ? max(0, $r['finishedAt']->getTimestamp() - $startedAt->getTimestamp()) : null,
            'sort' => $r['finishedAt'] !== null
                ? [0, max(0, $r['finishedAt']->getTimestamp() - $startedAt->getTimestamp()), 0]
                : [1, -$r['validated'], $r['lastValidatedAt']?->getTimestamp() ?? PHP_INT_MAX],
        ], $rows);
        usort($sortable, fn ($a, $b) => $a['sort'] <=> $b['sort']);

        $out = [];
        $previous = null;
        $place = 0;
        foreach ($sortable as $i => $row) {
            if ($row['sort'] !== $previous) {
                $place = $i + 1;
                $previous = $row['sort'];
            }
            $out[] = ['key' => $row['key'], 'place' => $place, 'chrono' => $row['chrono']];
        }

        return $out;
    }

    /** Un chrono lisible : « 36:04 », « 1:13:08 ». */
    public static function chronoText(int $seconds): string
    {
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%02d:%02d', $m, $s);
    }
}
