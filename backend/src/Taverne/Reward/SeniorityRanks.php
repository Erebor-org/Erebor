<?php

namespace App\Taverne\Reward;

use App\Taverne\ParisDay;
use Doctrine\DBAL\Connection;

/**
 * Les rangs d'ancienneté (Néophyte … Légende) et leurs récompenses RANG_* (titre et ornement).
 *
 * Le rang se calcule comme sur l'accueil : le seuil le plus haut atteint, avec au moins un jour,
 * parmi les rangs « classiques » (pas ceux de la table ronde). Un rang atteint **débloque** sa
 * récompense, même si le membre n'a jamais joué à la Taverne : son titre et son ornement sont
 * ceux que ses fiches montrent par défaut (décision du 15 décembre 2026), tant qu'il n'en a pas
 * équipé d'autres.
 */
final class SeniorityRanks
{
    public function __construct(
        private readonly Connection $db,
        private readonly ParisDay $paris,
    ) {
    }

    /**
     * Les rangs que l'ancienneté donne, du seuil le plus haut au plus bas.
     *
     * @return list<array{name: string, days: int}>
     */
    public function ladder(): array
    {
        return self::ladderOf($this->db->fetchAllAssociative('SELECT name, required_days, lead FROM ranks'));
    }

    /** La date du jour (Paris), pour calculer l'ancienneté en SQL : `CAST(:today AS date) - recruited_at`. */
    public function today(): string
    {
        return ParisDay::format($this->paris->today());
    }

    /**
     * Les récompenses RANG_* que l'ancienneté d'un compte débloque.
     *
     * @return string[]
     */
    public function reachedCodesOf(int $userId): array
    {
        $days = $this->db->fetchOne(
            'SELECT CAST(:today AS date) - c.recruited_at::date FROM "user" u JOIN characters c ON c.id = u.character_id WHERE u.id = :id',
            ['today' => $this->today(), 'id' => $userId],
        );

        return $days === false || $days === null ? [] : self::reachedCodes($this->ladder(), (int) $days);
    }

    /**
     * @param array<array{name: string, required_days: mixed, lead: mixed}> $ranks lignes de la table ranks
     * @return list<array{name: string, days: int}>
     */
    public static function ladderOf(array $ranks): array
    {
        $ladder = [];
        foreach ($ranks as $r) {
            if (!$r['lead'] && $r['required_days'] !== null) {
                $ladder[] = ['name' => $r['name'], 'days' => (int) $r['required_days']];
            }
        }
        usort($ladder, fn ($a, $b) => $b['days'] <=> $a['days']);

        return $ladder;
    }

    /** Le rang d'ancienneté : le seuil le plus haut atteint, avec au moins un jour (règle de l'accueil). */
    public static function rankOf(array $ladder, ?int $days): ?string
    {
        if ($days === null) {
            return null;
        }
        foreach ($ladder as $step) {
            if ($step['days'] <= max($days, 1)) {
                return $step['name'];
            }
        }

        return null;
    }

    /**
     * Les codes RANG_* de tous les rangs atteints (le rang actuel et ceux d'avant).
     *
     * @return string[]
     */
    public static function reachedCodes(array $ladder, ?int $days): array
    {
        if ($days === null) {
            return [];
        }
        $out = [];
        foreach ($ladder as $step) {
            if ($step['days'] <= max($days, 1) && isset(RewardCatalog::RANK_TITLES[$step['name']])) {
                $out[] = RewardCatalog::rankCode($step['name']);
            }
        }

        return $out;
    }

    /**
     * La récompense d'un rang : son code, son titre accordé (`M` | `F`) et son ornement. Null pour
     * un rang qui n'a pas de récompense.
     *
     * @return array{code: string, title: string, ornament: int}|null
     */
    public static function look(?string $rank, string $gender): ?array
    {
        if ($rank === null || !isset(RewardCatalog::RANK_TITLES[$rank])) {
            return null;
        }
        $feminine = RewardCatalog::RANK_TITLES[$rank][0];

        return [
            'code' => RewardCatalog::rankCode($rank),
            'title' => $gender === 'F' && $feminine !== null ? $feminine : $rank,
            'ornament' => RewardCatalog::RANK_ORNAMENTS[$rank],
        ];
    }
}
