<?php

namespace App\Events;

/**
 * Le classement de la saison (spec 12, § 5), à part de celui de la Taverne : la somme des points
 * figés à la publication ; départage aux victoires, puis aux podiums, puis au décompte « à la F1 »
 * des 2ᵉ, 3ᵉ… places ; sinon ex æquo (même rang, le suivant saute).
 */
final class EventRanking
{
    /**
     * @param iterable<array{user_id: int, place: ?int, points: int, kamas_won: ?int}> $rows un résultat par ligne
     * @return list<array{userId: int, rank: int, points: int, wins: int, podiums: int, participations: int, kamas: int, places: array<int, int>}>
     */
    public static function rank(iterable $rows): array
    {
        $members = [];
        foreach ($rows as $row) {
            $id = (int) $row['user_id'];
            $m = $members[$id] ??= ['userId' => $id, 'rank' => 0, 'points' => 0, 'wins' => 0, 'podiums' => 0, 'participations' => 0, 'kamas' => 0, 'places' => array_fill(1, EventVocabulary::PLACES_MAX, 0)];
            $place = $row['place'] !== null ? (int) $row['place'] : null;
            $m['points'] += (int) $row['points'];
            $m['participations']++;
            $m['kamas'] += (int) ($row['kamas_won'] ?? 0);
            if ($place !== null) {
                $m['places'][$place]++;
                $m['wins'] += $place === 1 ? 1 : 0;
                $m['podiums'] += $place <= 3 ? 1 : 0;
            }
            $members[$id] = $m;
        }
        $list = array_values($members);
        usort($list, fn (array $a, array $b) => self::compare($a, $b) ?: $a['userId'] <=> $b['userId']);
        foreach ($list as $i => $m) {
            $list[$i]['rank'] = $i > 0 && self::compare($list[$i - 1], $m) === 0 ? $list[$i - 1]['rank'] : $i + 1;
        }

        return $list;
    }

    /** < 0 si $a passe devant $b. */
    private static function compare(array $a, array $b): int
    {
        $order = [$b['points'] <=> $a['points'], $b['wins'] <=> $a['wins'], $b['podiums'] <=> $a['podiums']];
        for ($p = 2; $p <= EventVocabulary::PLACES_MAX; $p++) {
            $order[] = $b['places'][$p] <=> $a['places'][$p];
        }
        foreach ($order as $c) {
            if ($c !== 0) {
                return $c;
            }
        }

        return 0;
    }
}
