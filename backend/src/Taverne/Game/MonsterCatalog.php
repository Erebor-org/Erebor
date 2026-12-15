<?php

namespace App\Taverne\Game;

use App\Taverne\Draw\Eligibility;
use App\Taverne\TaverneError;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Les monstres tels que les lisent les jeux (Dofusdle, Avis de recherche, Fragment) : un monstre
 * et ce qu'en montrent colonnes et indices, et l'essai d'un joueur ramené à un monstre d'un
 * vivier. Seulement des monstres actifs, tirables et complets pour le jeu (spec 10.1, § 1) ;
 * deux homonymes comptent pour un (le plus petit id, comme au tirage).
 */
final class MonsterCatalog
{
    /** @var array<int, array> */
    private array $cache = [];

    public const UNKNOWN = 'Ce monstre n\'existe pas dans le bestiaire.';

    public function __construct(private readonly Connection $db, private readonly Eligibility $eligibility)
    {
    }

    /**
     * Les représentants (un par nom) des monstres complets pour ce jeu (spec 10.1, § 1) parmi ces
     * types.
     *
     * @param string[] $types
     *
     * @return int[]
     */
    public function pool(array $types, string $game): array
    {
        if ($types === []) {
            return [];
        }

        return array_map('intval', $this->db->fetchFirstColumn(<<<'SQL'
            SELECT min(id) FROM dofus_monster
            WHERE is_active AND is_visible AND type IN (:types) AND id = ANY(CAST(:ok AS int[]))
            GROUP BY lower(name)
            ORDER BY 1
            SQL, ['types' => $types, 'ok' => Eligibility::sqlArray($this->eligibility->ids($game))], ['types' => ArrayParameterType::STRING]));
    }

    /**
     * L'id du monstre essayé (par son id ou son nom), ramené au représentant de son nom parmi les
     * monstres complets de ces types. Un monstre incomplet répond comme un nom inconnu ; la
     * réponse de l'énigme en cours ($keep) reste toujours acceptée, même hors de ces types ou
     * devenue incomplète : une énigme tirée reste jouable quand le vivier change après le tirage
     * (le 15 décembre 2026, l'avis de recherche « Gein », tiré en Normal à minuit, ne pouvait plus
     * être proposé une fois Normal réduit aux boss de donjon).
     *
     * @param string[] $types
     *
     * @throws TaverneError inconnu, incomplet, ou hors de ces types ($outside)
     */
    public function resolve(mixed $value, array $types, string $outside, string $game, ?int $keep = null): int
    {
        $name = $this->nameOf($value);
        if ($name === null) {
            throw TaverneError::invalid(self::UNKNOWN);
        }
        if ($keep !== null && Feedback::fold($this->get($keep)['name']) === Feedback::fold($name)) {
            return $keep;
        }
        $params = ['name' => $name, 'types' => $types];
        $kinds = ['types' => ArrayParameterType::STRING];
        $sql = 'SELECT min(id) FROM dofus_monster WHERE is_active AND is_visible AND lower(name) = lower(:name) AND type IN (:types)';
        $any = $this->db->fetchOne($sql, $params, $kinds);
        if ($any === null || $any === false) {
            throw TaverneError::invalid($outside);
        }
        $id = $this->db->fetchOne($sql . ' AND id = ANY(CAST(:ok AS int[]))', $params + ['ok' => Eligibility::sqlArray($this->eligibility->ids($game))], $kinds);
        if ($id === null || $id === false) {
            throw TaverneError::invalid(self::UNKNOWN);
        }

        return (int) $id;
    }

    /**
     * Le nom d'un monstre du bestiaire donné par son id ou son nom, ou null s'il n'y est pas.
     *
     * @throws TaverneError si la valeur n'est ni un id ni un nom
     */
    public function nameOf(mixed $value): ?string
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $name = $this->db->fetchOne('SELECT name FROM dofus_monster WHERE id = ? AND is_active AND is_visible', [(int) $value]);
        } elseif (is_string($value) && trim($value) !== '' && mb_strlen($value) <= 120) {
            $name = $this->db->fetchOne(sprintf('SELECT name FROM dofus_monster WHERE is_active AND is_visible AND %s = %s ORDER BY id LIMIT 1', Feedback::foldSql('name'), Feedback::foldSql('CAST(? AS varchar)')), [$value]);
        } else {
            throw TaverneError::invalid('Propose un monstre.');
        }

        return $name === false ? null : (string) $name;
    }

    /** Un monstre et ce qu'en montrent colonnes et indices. */
    public function get(int $id): array
    {
        if (isset($this->cache[$id])) {
            return $this->cache[$id];
        }
        $m = $this->db->fetchAssociative(<<<'SQL'
            SELECT m.id, m.name, m.gfx_id, m.race_id, m.super_race_id, m.level_min, m.type, m.area_ids, m.subarea_ids, m.drops,
                   r.name AS race, r.super_race_id AS race_super
            FROM dofus_monster m LEFT JOIN dofus_monster_race r ON r.id = m.race_id
            WHERE m.id = ?
            SQL, [$id]) ?: throw TaverneError::notFound('Monstre introuvable.');
        $areaIds = array_map('intval', json_decode((string) $m['area_ids'], true) ?: []);
        $subareaIds = array_map('intval', json_decode((string) $m['subarea_ids'], true) ?: []);

        return $this->cache[$id] = [
            'id' => (int) $m['id'],
            'name' => (string) $m['name'],
            'gfxId' => $m['gfx_id'] !== null ? (int) $m['gfx_id'] : null,
            'raceId' => $m['race_id'] !== null ? (int) $m['race_id'] : null,
            'superRaceId' => $m['super_race_id'] !== null ? (int) $m['super_race_id'] : ($m['race_super'] !== null ? (int) $m['race_super'] : null),
            'race' => $m['race'] ?? '—',
            'level' => (int) $m['level_min'],
            'type' => (string) $m['type'],
            'areaIds' => $areaIds,
            'subareaIds' => $subareaIds,
            'areas' => $this->names('dofus_area', $areaIds),
            'subareas' => $this->names('dofus_subarea', $subareaIds),
            'drops' => array_values(array_unique(array_map('intval', json_decode((string) ($m['drops'] ?? '[]'), true) ?: []))),
        ];
    }

    /** @return string[] */
    private function names(string $table, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->db->fetchFirstColumn(
            sprintf('SELECT DISTINCT name FROM %s WHERE id IN (:ids) ORDER BY name', $table),
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );
    }
}
