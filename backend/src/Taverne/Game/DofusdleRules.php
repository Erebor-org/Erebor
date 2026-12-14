<?php

namespace App\Taverne\Game;

use App\Dofus\DofusAssets;
use App\Taverne\Play\GameRules;
use App\Taverne\Play\GuessResult;
use App\Taverne\Play\Norm;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Dofusdle (spec 10, § 5 ; plan, § 3.6) : deviner un monstre. Colonnes Région, Zone (vert :
 * mêmes ensembles, orange : au moins une en commun), Niveau (↑↓ sur le niveau du plus petit
 * grade), Famille (orange : même super-famille), Type. Indices : première lettre, zone exacte,
 * silhouette (ordre du 14 déc. 2026). 15 essais ;
 * en partie du jour, un indice gratuit s'ouvre tous les 4 essais ratés (décision du 14 déc. 2026).
 *
 * Un essai est un monstre **du vivier du niveau** (Normal : boss et recherchés seulement), donné
 * par son id ou son nom ; deux homonymes comptent pour un (le plus petit id, comme au tirage).
 */
final class DofusdleRules implements GameRules
{
    public const MAX_GUESSES = Norm::MAX_MISSES;
    public const HINT_EVERY = Norm::HINT_EVERY;
    private const ZONES_SHOWN = 3;

    /** @var array<int, array> */
    private array $cache = [];

    public function __construct(private readonly Connection $db, private readonly DofusAssets $assets)
    {
    }

    public function game(): string
    {
        return V::DOFUSDLE;
    }

    public function maxGuesses(string $level): int
    {
        return self::MAX_GUESSES;
    }

    /** Essais ratés après lesquels le n-ième indice s'ouvre (partie du jour) : 4, 8, 12. */
    public function hintUnlockAfter(int $n): int
    {
        return self::HINT_EVERY * $n;
    }

    public function hintCount(): int
    {
        return 3;
    }

    public function evaluate(array $puzzle, mixed $value, array $guesses = []): GuessResult
    {
        $level = $puzzle['level'];
        $guess = $this->monster($this->resolve($value, $level));
        $answer = $this->monster($puzzle['answer_ref']);
        $correct = Feedback::fold($guess['name']) === Feedback::fold($answer['name']);

        [$levelState, $arrow] = Feedback::compare($guess['level'], $answer['level']);
        $family = $guess['raceId'] === $answer['raceId'] ? Feedback::GOOD
            : ($guess['superRaceId'] !== null && $guess['superRaceId'] === $answer['superRaceId'] ? Feedback::PARTIAL : Feedback::BAD);

        return new GuessResult($correct, [
            'id' => $guess['id'],
            'name' => $guess['name'],
            'image' => $this->assets->monster($guess['gfxId']),
        ], [
            'region' => Feedback::cell($guess['areas'], Feedback::sets($guess['areaIds'], $answer['areaIds'])),
            'zone' => Feedback::cell($guess['subareas'], Feedback::sets($guess['subareaIds'], $answer['subareaIds'])),
            'level' => Feedback::cell($guess['level'], $levelState, $arrow),
            'family' => Feedback::cell($guess['race'], $family),
            'type' => Feedback::cell(V::MONSTER_TYPES[$guess['type']] ?? $guess['type'], $guess['type'] === $answer['type'] ? Feedback::GOOD : Feedback::BAD),
        ]);
    }

    public function hint(array $puzzle, int $n): array
    {
        $answer = $this->monster($puzzle['answer_ref']);

        return match ($n) {
            1 => ['kind' => 'letter', 'label' => 'Première lettre', 'value' => Feedback::firstLetter($answer['name'])],
            2 => ['kind' => 'zone', 'label' => 'Zone exacte', 'value' => array_slice($answer['subareas'], 0, self::ZONES_SHOWN), 'more' => max(0, count($answer['subareas']) - self::ZONES_SHOWN),
                'empty' => $answer['subareas'] === [] ? 'Ce monstre n\'a pas de zone connue.' : null],
            default => ['kind' => 'silhouette', 'label' => 'Silhouette'],
        };
    }

    public function answer(array $puzzle): array
    {
        $m = $this->monster($puzzle['answer_ref']);

        return ['id' => $m['id'], 'name' => $m['name'], 'image' => $this->assets->monster($m['gfxId']), 'type' => V::MONSTER_TYPES[$m['type']] ?? $m['type'], 'level' => $m['level']];
    }

    public function silhouetteSource(array $puzzle): ?string
    {
        $gfx = $this->monster($puzzle['answer_ref'])['gfxId'];

        return $gfx !== null ? sprintf('images/monsters/%d.webp', $gfx) : null;
    }

    /**
     * L'id du monstre essayé, ramené au représentant de son nom dans le vivier du niveau.
     *
     * @throws TaverneError hors du vivier ou inconnu
     */
    public function resolve(mixed $value, string $level): int
    {
        $types = V::DOFUSDLE_POOLS[$level] ?? throw TaverneError::invalid('Niveau inconnu.');
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $name = $this->db->fetchOne('SELECT name FROM dofus_monster WHERE id = ? AND is_active AND is_visible', [(int) $value]);
        } elseif (is_string($value) && trim($value) !== '' && mb_strlen($value) <= 120) {
            $name = $this->db->fetchOne(sprintf('SELECT name FROM dofus_monster WHERE is_active AND is_visible AND %s = %s ORDER BY id LIMIT 1', Feedback::foldSql('name'), Feedback::foldSql('CAST(? AS varchar)')), [$value]);
        } else {
            throw TaverneError::invalid('Propose un monstre.');
        }
        if ($name === false) {
            throw TaverneError::invalid('Ce monstre n\'existe pas dans le bestiaire.');
        }
        $id = $this->db->fetchOne(
            'SELECT min(id) FROM dofus_monster WHERE is_active AND is_visible AND lower(name) = lower(:name) AND type IN (:types)',
            ['name' => $name, 'types' => $types],
            ['types' => ArrayParameterType::STRING],
        );
        if ($id === null || $id === false) {
            throw TaverneError::invalid($level === V::LEVEL_NORMAL
                ? 'En Normal, seuls les boss de donjon et les monstres recherchés sont en jeu.'
                : 'Ce monstre n\'est pas en jeu.');
        }

        return (int) $id;
    }

    /** Un monstre et ce qu'en montrent les colonnes. */
    private function monster(int $id): array
    {
        if (isset($this->cache[$id])) {
            return $this->cache[$id];
        }
        $m = $this->db->fetchAssociative(<<<'SQL'
            SELECT m.id, m.name, m.gfx_id, m.race_id, m.super_race_id, m.level_min, m.type, m.area_ids, m.subarea_ids,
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
