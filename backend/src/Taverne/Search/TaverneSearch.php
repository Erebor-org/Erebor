<?php

namespace App\Taverne\Search;

use App\Dofus\DofusAssets;
use App\Taverne\Game\Feedback;
use App\Taverne\Game\FragmentRules;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * L'autocomplétion des jeux (spec 10, § 8 ; plan, § 3.4) :
 * - `monsters` : limitée au vivier du niveau (Normal : boss et recherchés seulement), un monstre
 *   par nom, avec son image (celle d'un essai, jamais une réponse) ;
 * - `fragment` : les boss de donjon et les classes de Fragment, **sans image** (une vignette
 *   se comparerait au cadre et donnerait la réponse) ; une classe a l'id opposé du sien ;
 * - `members` : le pseudo seul des principaux actifs (décision du 14 décembre : aucun portrait,
 *   aucune autre information).
 * Les noms qui commencent par la saisie passent devant ; accents ignorés.
 */
final class TaverneSearch
{
    public const LIMIT = 10;

    public function __construct(
        private readonly Connection $db,
        private readonly DofusAssets $assets,
        private readonly FragmentRules $fragmentRules,
    ) {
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
            'fragment' => $this->fragment($like, $prefix, Feedback::fold($q)),
            default => throw TaverneError::notFound('Recherche inconnue.'),
        };
    }

    /** @param string[]|null $types les types, sinon ceux du niveau de Dofusdle */
    private function monsters(string $like, string $prefix, string $level, ?array $types = null): array
    {
        $types ??= V::DOFUSDLE_POOLS[$level] ?? throw TaverneError::invalid('Niveau inconnu.');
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

    private function fragment(string $like, string $prefix, string $q): array
    {
        $classes = [];
        foreach ($this->fragmentRules->breeds() as $id => $name) {
            if (str_contains(Feedback::fold($name), $q)) {
                $classes[] = ['id' => -$id, 'name' => $name, 'prefix' => str_starts_with(Feedback::fold($name), $q)];
            }
        }
        $monsters = array_map(fn (array $m) => ['id' => $m['id'], 'name' => $m['name'], 'prefix' => str_starts_with(Feedback::fold($m['name']), $q)], $this->monsters($like, $prefix, V::LEVEL_NORMAL, V::FRAGMENT_MONSTERS));
        $all = array_merge($classes, $monsters);
        usort($all, fn (array $a, array $b) => [$b['prefix'], $a['name']] <=> [$a['prefix'], $b['name']]);

        return array_map(fn (array $r) => ['id' => $r['id'], 'name' => $r['name']], array_slice($all, 0, self::LIMIT));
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
