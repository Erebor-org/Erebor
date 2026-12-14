<?php

namespace App\Taverne\Search;

use App\Dofus\DofusAssets;
use App\Taverne\Game\Feedback;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * L'autocomplétion des jeux (spec 10, § 8 ; plan, § 3.4) :
 * - `monsters` : limitée au vivier du niveau (Normal : boss et recherchés seulement), un monstre
 *   par nom, avec son image (celle d'un essai, jamais une réponse) ;
 * - `members` : le pseudo seul des principaux actifs (décision du 14 décembre : aucun portrait,
 *   aucune autre information).
 * Les noms qui commencent par la saisie passent devant ; accents ignorés.
 */
final class TaverneSearch
{
    public const LIMIT = 10;

    public function __construct(private readonly Connection $db, private readonly DofusAssets $assets)
    {
    }

    /** @return array<array<string, mixed>> */
    public function search(string $kind, string $q, ?string $level = null): array
    {
        $q = trim(mb_substr($q, 0, 60));
        if ($q === '') {
            return [];
        }
        $like = '%' . addcslashes(Feedback::fold($q), '%_\\') . '%';
        $prefix = addcslashes(Feedback::fold($q), '%_\\') . '%';

        return match ($kind) {
            'monsters' => $this->monsters($like, $prefix, $level ?? V::LEVEL_NORMAL),
            'members' => $this->members($like, $prefix),
            default => throw TaverneError::notFound('Recherche inconnue.'),
        };
    }

    private function monsters(string $like, string $prefix, string $level): array
    {
        $types = V::DOFUSDLE_POOLS[$level] ?? throw TaverneError::invalid('Niveau inconnu.');
        $fold = Feedback::foldSql('name');
        $rows = $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT id, name, gfx_id FROM dofus_monster WHERE id IN (
                SELECT min(id) FROM dofus_monster
                WHERE is_active AND is_visible AND type IN (:types) AND %1$s LIKE :like
                GROUP BY lower(name)
            )
            ORDER BY (%1$s LIKE :prefix) DESC, name ASC
            LIMIT %2$d
            SQL, $fold, self::LIMIT), ['types' => $types, 'like' => $like, 'prefix' => $prefix], ['types' => ArrayParameterType::STRING]);

        return array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'image' => $this->assets->monster($r['gfx_id'] !== null ? (int) $r['gfx_id'] : null),
        ], $rows);
    }

    private function members(string $like, string $prefix): array
    {
        $fold = Feedback::foldSql('pseudo');
        $rows = $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT id, pseudo FROM characters
            WHERE is_archived = false AND %1$s LIKE :like
            ORDER BY (%1$s LIKE :prefix) DESC, pseudo ASC
            LIMIT %2$d
            SQL, $fold, self::LIMIT), ['like' => $like, 'prefix' => $prefix]);

        return array_map(fn (array $r) => ['id' => (int) $r['id'], 'name' => $r['pseudo']], $rows);
    }
}
