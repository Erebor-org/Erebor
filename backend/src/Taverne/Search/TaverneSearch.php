<?php

namespace App\Taverne\Search;

use App\Dofus\DofusAssets;
use App\Entity\Characters;
use App\Taverne\Draw\Eligibility;
use App\Taverne\Game\Feedback;
use App\Taverne\Game\ArtisanRules;
use App\Taverne\Game\ErebordleRules;
use App\Taverne\Game\FragmentRules;
use App\Taverne\Game\PanoplieRules;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * L'autocomplétion des jeux (spec 10, § 8 ; plan, § 3.4) :
 * - `monsters` : limitée au vivier du niveau (Normal : les boss de donjon seulement), un monstre
 *   par nom, avec son image (celle d'un essai, jamais une réponse) ;
 * - `wanted` : les monstres recherchés (Avis de recherche), comme `monsters` ;
 * - `fragment` : les boss de donjon et les classes de Fragment, **sans image** (une vignette
 *   se comparerait au cadre et donnerait la réponse) ; une classe a l'id opposé du sien ;
 * - `resources` : les ressources des recettes de la Chaîne d'artisan, avec leur icône ;
 * - `items` : les pièces de panoplie hors apparat (Panoplie), avec leur icône et leur type ;
 * - `members` : les principaux actifs et complets, avec ce qui aide à choisir en connaissance de
 *   cause (spec 10.1, § 3, qui remplace la décision du 14 décembre « pseudo seul ») : la classe et
 *   le sexe du principal (pour son portrait), le nom de la classe, le mois d'arrivée et le pseudo
 *   du recruteur. Rien d'autre (ni rang, ni métiers, ni mules : ce sont les colonnes du jeu).
 * Les noms qui commencent par la saisie passent devant ; accents ignorés. Seules les cibles
 * complètes sont proposées (spec 10.1, § 1).
 */
final class TaverneSearch
{
    public const LIMIT = 10;

    public function __construct(
        private readonly Connection $db,
        private readonly DofusAssets $assets,
        private readonly FragmentRules $fragmentRules,
        private readonly ArtisanRules $artisanRules,
        private readonly Eligibility $eligibility,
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
            'wanted' => $this->monsters($like, $prefix, V::LEVEL_NORMAL, V::AVIS_POOL, V::AVIS),
            'members' => $this->members($like, $prefix),
            'fragment' => $this->fragment($like, $prefix, Feedback::fold($q)),
            'items' => $this->items($like, $prefix),
            'resources' => $this->resources($like, $prefix),
            default => throw TaverneError::notFound('Recherche inconnue.'),
        };
    }

    /** @param string[]|null $types les types, sinon ceux du niveau de Dofusdle */
    private function monsters(string $like, string $prefix, string $level, ?array $types = null, string $game = V::DOFUSDLE): array
    {
        $types ??= V::DOFUSDLE_POOLS[$level] ?? throw TaverneError::invalid('Niveau inconnu.');
        $fold = Feedback::foldSql('name');
        $rows = $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT id, name, gfx_id FROM dofus_monster WHERE id IN (
                SELECT min(id) FROM dofus_monster
                WHERE is_active AND is_visible AND type IN (:types) AND id = ANY(CAST(:ok AS int[])) AND %1$s LIKE :like
                GROUP BY lower(name)
            )
            ORDER BY (%1$s LIKE :prefix) DESC, name ASC
            LIMIT %2$d
            SQL, $fold, self::LIMIT), ['types' => $types, 'ok' => Eligibility::sqlArray($this->eligibility->ids($game)), 'like' => $like, 'prefix' => $prefix], ['types' => ArrayParameterType::STRING]);

        return array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'image' => $this->assets->monster($r['gfx_id'] !== null ? (int) $r['gfx_id'] : null),
        ], $rows);
    }

    private function fragment(string $like, string $prefix, string $q): array
    {
        $classes = [];
        foreach ($this->fragmentRules->playableBreeds() as $id => $name) {
            if (str_contains(Feedback::fold($name), $q)) {
                $classes[] = ['id' => -$id, 'name' => $name, 'prefix' => str_starts_with(Feedback::fold($name), $q)];
            }
        }
        $monsters = array_map(fn (array $m) => ['id' => $m['id'], 'name' => $m['name'], 'prefix' => str_starts_with(Feedback::fold($m['name']), $q)], $this->monsters($like, $prefix, V::LEVEL_NORMAL, V::FRAGMENT_MONSTERS, V::FRAGMENT));
        $all = array_merge($classes, $monsters);
        usort($all, fn (array $a, array $b) => [$b['prefix'], $a['name']] <=> [$a['prefix'], $b['name']]);

        return array_map(fn (array $r) => ['id' => $r['id'], 'name' => $r['name']], array_slice($all, 0, self::LIMIT));
    }

    private function items(string $like, string $prefix): array
    {
        $fold = Feedback::foldSql('i.name');
        $rows = $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT i.id, i.name, i.icon_id, t.name AS type
            FROM dofus_item i
            JOIN dofus_item_set s ON s.id = i.set_id AND s.is_active
            LEFT JOIN dofus_item_type t ON t.id = i.type_id
            WHERE i.is_active AND coalesce(t.super_type_id, 0) NOT IN (:cosmetic) AND %1$s LIKE :like
            ORDER BY (%1$s LIKE :prefix) DESC, i.name ASC, i.id ASC
            LIMIT %2$d
            SQL, $fold, self::LIMIT), ['like' => $like, 'prefix' => $prefix, 'cosmetic' => PanoplieRules::COSMETIC_SUPER_TYPES], ['cosmetic' => ArrayParameterType::INTEGER]);

        return array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'image' => $r['icon_id'] !== null ? $this->assets->path(PanoplieRules::icon((int) $r['icon_id'])) : null,
            'sub' => $r['type'],
        ], $rows);
    }

    private function resources(string $like, string $prefix): array
    {
        $fold = Feedback::foldSql('name');
        $rows = $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT id, name, icon_id FROM dofus_item
            WHERE id IN (:ids) AND %1$s LIKE :like
            ORDER BY (%1$s LIKE :prefix) DESC, name ASC, id ASC
            LIMIT %2$d
            SQL, $fold, self::LIMIT), ['ids' => $this->artisanRules->resources() ?: [0], 'like' => $like, 'prefix' => $prefix], ['ids' => ArrayParameterType::INTEGER]);

        return array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'image' => $r['icon_id'] !== null ? $this->assets->path(PanoplieRules::icon((int) $r['icon_id'])) : null,
        ], $rows);
    }

    private function members(string $like, string $prefix): array
    {
        $fold = Feedback::foldSql('c.pseudo');
        $rows = $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT c.id, c.pseudo, c.class, c.sex, c.recruited_at, rc.pseudo AS recruiter
            FROM characters c LEFT JOIN characters rc ON rc.id = c.recruiter_id
            WHERE c.is_archived = false AND c.id = ANY(CAST(:ok AS int[])) AND %1$s LIKE :like
            ORDER BY (%1$s LIKE :prefix) DESC, c.pseudo ASC
            LIMIT %2$d
            SQL, $fold, self::LIMIT), ['ok' => Eligibility::sqlArray($this->eligibility->ids(V::EREBORDLE)), 'like' => $like, 'prefix' => $prefix]);
        $breeds = $this->db->fetchAllKeyValue('SELECT id, name FROM dofus_breed');

        return array_map(function (array $r) use ($breeds) {
            $breedId = Characters::BREEDS[strtolower(trim((string) $r['class']))] ?? null;

            return [
                'id' => (int) $r['id'],
                'name' => (string) $r['pseudo'],
                'breedId' => $breedId,
                'sex' => Characters::displaySexOf($r['sex'] !== null ? (int) $r['sex'] : null, (int) $r['id']),
                'className' => $breedId !== null && isset($breeds[$breedId]) ? (string) $breeds[$breedId] : ucfirst(strtolower((string) $r['class'])),
                'arrival' => ErebordleRules::monthLabel(substr((string) $r['recruited_at'], 0, 7), long: true),
                'recruiter' => $r['recruiter'],
            ];
        }, $rows);
    }
}
