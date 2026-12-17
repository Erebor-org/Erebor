<?php

namespace App\Events;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Les points et les gains d'un événement (spec 12, § 5 et § 6).
 *
 * - Le barème « à la F1 » des places 1 à 10 (`app.events.points`), plus des points de
 *   participation pour chaque présent (`app.events.participation_points`). Un présent non classé
 *   n'a que la participation ; un événement « pour le plaisir » ne rapporte rien.
 * - Ex æquo : même place, mêmes points, et les places suivantes sont sautées (deux 3ᵉ, puis un 5ᵉ).
 * - Les gains : la cagnotte × le pourcentage de la place ; pour des places partagées, les
 *   pourcentages des places occupées sont additionnés puis divisés ; arrondi au millier.
 */
final class EventScoring
{
    public const DEFAULT_POINTS = [1 => 25, 2 => 18, 3 => 15, 4 => 12, 5 => 10, 6 => 8, 7 => 6, 8 => 4, 9 => 2, 10 => 1];
    public const DEFAULT_PARTICIPATION = 5;

    /** @param array<int, int> $placePoints */
    public function __construct(
        #[Autowire('%app.events.points%')] private readonly array $placePoints = self::DEFAULT_POINTS,
        #[Autowire('%app.events.participation_points%')] private readonly int $participation = self::DEFAULT_PARTICIPATION,
    ) {
    }

    /** @return array<int, int> le barème des places */
    public function scale(): array
    {
        return $this->placePoints;
    }

    public function participation(): int
    {
        return $this->participation;
    }

    /** Les points d'un présent : sa place (ou null s'il n'est pas classé), plus la participation. */
    public function points(?int $place, bool $countsForSeason): int
    {
        if (!$countsForSeason) {
            return 0;
        }

        return $this->participation + ($place !== null ? ($this->placePoints[$place] ?? 0) : 0);
    }

    /**
     * Vérifie un classement saisi : places de 1 à 10, la 1ʳᵉ occupée, et les places sautées après
     * un ex æquo (deux 3ᵉ → pas de 4ᵉ). Les présents non classés (null) sont ignorés.
     *
     * @param list<?int> $places
     */
    public static function assertValidPlaces(array $places): void
    {
        $counts = array_count_values(array_filter($places, fn ($p) => $p !== null));
        if ($counts === []) {
            return;
        }
        ksort($counts);
        foreach (array_keys($counts) as $place) {
            if ($place < 1 || $place > EventVocabulary::PLACES_MAX) {
                throw EventError::invalid(sprintf('Une place va de 1 à %d.', EventVocabulary::PLACES_MAX));
            }
        }
        $expected = 1;
        foreach ($counts as $place => $count) {
            if ($place < $expected) {
                throw EventError::invalid(sprintf('La %s place ne peut pas exister : la place d\'avant est partagée.', self::ordinal($place)));
            }
            if ($place > $expected) {
                throw EventError::invalid(sprintf('Il manque la %s place.', self::ordinal($expected)));
            }
            $expected = $place + $count;
        }
    }

    /**
     * Les gains proposés pour chaque classé : clé de la ligne → kamas (null si sa place ne
     * rapporte rien).
     *
     * @param array<int, int> $prizes    place → pourcentage
     * @param array<array-key, ?int> $places clé de la ligne → place
     * @return array<array-key, ?int>
     */
    public static function prizeShares(int $potKamas, array $prizes, array $places): array
    {
        $counts = array_count_values(array_filter($places, fn ($p) => $p !== null));
        $out = [];
        foreach ($places as $key => $place) {
            if ($place === null) {
                $out[$key] = null;
                continue;
            }
            $percent = 0;
            for ($p = $place; $p < $place + $counts[$place]; $p++) {
                $percent += $prizes[$p] ?? 0;
            }
            $out[$key] = $percent > 0 ? self::thousand($potKamas * $percent / (100 * $counts[$place])) : null;
        }

        return $out;
    }

    /**
     * La part de chaque membre d'une équipe (spec 12.1 § 7) : le gain de l'équipe partagé à parts
     * égales entre ses présents, arrondi au millier inférieur (le reste n'est pas distribué).
     */
    public static function memberShare(?int $teamKamas, int $members): ?int
    {
        if ($teamKamas === null || $members < 1) {
            return null;
        }

        return intdiv(intdiv($teamKamas, $members), 1000) * 1000;
    }

    private static function thousand(float $kamas): int
    {
        return (int) (round($kamas / 1000) * 1000);
    }

    private static function ordinal(int $n): string
    {
        return $n === 1 ? '1ʳᵉ' : $n . 'ᵉ';
    }
}
