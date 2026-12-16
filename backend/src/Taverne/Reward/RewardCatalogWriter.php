<?php

namespace App\Taverne\Reward;

use Doctrine\DBAL\Connection;

/**
 * Écrit RewardCatalog dans la table `reward` (upsert par code). Idempotent ; une récompense
 * retirée du catalogue reste en base (des membres peuvent l'avoir) : elle n'est jamais supprimée.
 */
final class RewardCatalogWriter
{
    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @param array|null $catalog RewardCatalog::all() par défaut ; EventSeasonRewards passe celui qui
     *                            contient la saison à régler
     * @return array{created: int, updated: int, unchanged: int}
     */
    public function write(?array $catalog = null): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0];
        $sort = 0;
        foreach ($catalog ?? RewardCatalog::all() as $r) {
            $sort += 10;
            $result = $this->db->fetchOne(<<<'SQL'
                INSERT INTO reward AS t (code, series, tier, ornament_asset_id, title_m, title_f, rarity, condition, hidden, seasonal, sort)
                VALUES (:code, :series, :tier, :asset, :m, :f, :rarity, CAST(:condition AS jsonb), CAST(:hidden AS boolean), CAST(:seasonal AS boolean), :sort)
                ON CONFLICT (code) DO UPDATE SET series = EXCLUDED.series, tier = EXCLUDED.tier, ornament_asset_id = EXCLUDED.ornament_asset_id,
                    title_m = EXCLUDED.title_m, title_f = EXCLUDED.title_f, rarity = EXCLUDED.rarity, condition = EXCLUDED.condition,
                    hidden = EXCLUDED.hidden, seasonal = EXCLUDED.seasonal, sort = EXCLUDED.sort
                WHERE (t.series, t.tier, t.ornament_asset_id, t.title_m, t.title_f, t.rarity, t.condition, t.hidden, t.seasonal, t.sort)
                    IS DISTINCT FROM (EXCLUDED.series, EXCLUDED.tier, EXCLUDED.ornament_asset_id, EXCLUDED.title_m, EXCLUDED.title_f, EXCLUDED.rarity, EXCLUDED.condition, EXCLUDED.hidden, EXCLUDED.seasonal, EXCLUDED.sort)
                RETURNING (xmax = 0)
                SQL, [
                'code' => $r['code'], 'series' => $r['series'], 'tier' => $r['tier'], 'asset' => $r['asset'],
                'm' => $r['m'], 'f' => $r['f'], 'rarity' => $r['rarity'],
                'condition' => json_encode($r['condition'], JSON_UNESCAPED_UNICODE), 'hidden' => $r['hidden'] ? 'true' : 'false',
                'seasonal' => $r['seasonal'] ? 'true' : 'false', 'sort' => $sort,
            ]);
            match ($result) {
                false => $counts['unchanged']++,
                true, 't', 1 => $counts['created']++,
                default => $counts['updated']++,
            };
        }

        return $counts;
    }
}
