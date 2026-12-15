<?php

namespace App\Taverne\Game;

use App\Dofus\DofusAssets;
use App\Taverne\Play\BoardData;
use App\Taverne\Play\GameRules;
use App\Taverne\Play\GuessResult;
use App\Taverne\Play\Norm;
use App\Taverne\Draw\Eligibility;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Panoplie (spec 10, § 5 ; 10b) : le nom d'une panoplie et ses emplacements vides (maquette N4).
 * Un essai est le nom d'une pièce, écrit librement (spec 10.1, § 4 : pas de liste, casse, accents et
 * petites fautes pardonnés, voir ItemMatcher) : une pièce de la panoplie remplit son emplacement ;
 * un autre objet reconnu est un essai raté ; rien de reconnu (ou plusieurs objets) ne compte pas. La partie est gagnée quand toutes les pièces sont
 * trouvées ; une pièce trouvée n'est jamais ratée (Norm : 15 essais ratés au plus).
 *
 * Indices (après 4, 8 et 12 essais ratés) : le niveau des pièces, le type de chaque emplacement,
 * la première lettre de chaque pièce. Les emplacements suivent l'ordre de la fiche du personnage.
 * Les panoplies d'apparat (types 22 et 25) ne comptent pas : ni tirées, ni proposables.
 */
final class PanoplieRules implements GameRules, BoardData
{
    /** Super-types des objets d'apparat (costumes, ailes, montures d'apparat…). */
    public const COSMETIC_SUPER_TYPES = [22, 25];
    /** L'ordre des emplacements : chapeau, cape, amulette, anneau, ceinture, bottes, arme, bouclier, familier. */
    private const SLOT_ORDER = [10, 11, 1, 3, 4, 5, 2, 7, 12];
    public const MIN_PIECES = 4;
    /** Le tirage du jour : panoplies du niveau 100 à 200. */
    public const DAILY_LEVELS = [100, 200];

    /** @var array<int, array<int, array{id: int, name: string, iconId: ?int, level: int, type: ?string, superType: ?int}>> */
    private array $pieces = [];

    public function __construct(
        private readonly DofusAssets $assets,
        private readonly Connection $db,
        private readonly Eligibility $eligibility,
        private readonly ItemMatcher $matcher,
    ) {
    }

    public function game(): string
    {
        return V::PANOPLIE;
    }

    public function maxGuesses(string $level): int
    {
        return Norm::MAX_MISSES;
    }

    public function hintCount(): int
    {
        return Norm::HINTS;
    }

    public function hintUnlockAfter(int $n): int
    {
        return Norm::HINT_EVERY * $n;
    }

    public static function icon(int $iconId): string
    {
        return sprintf('images/items/%d.webp', $iconId);
    }

    /**
     * Les panoplies tirables entre deux niveaux : au moins 4 pièces, aucune d'apparat, et complètes
     * (spec 10.1, § 1 : chaque pièce avec nom, icône du pack et type).
     *
     * @return int[]
     */
    public function pool(int $minLevel, int $maxLevel): array
    {
        return array_map('intval', $this->db->fetchFirstColumn(<<<'SQL'
            SELECT s.id
            FROM dofus_item_set s
            JOIN dofus_item i ON i.set_id = s.id AND i.is_active
            LEFT JOIN dofus_item_type t ON t.id = i.type_id
            WHERE s.is_active AND s.level BETWEEN :min AND :max AND s.id = ANY(CAST(:ok AS int[]))
            GROUP BY s.id
            HAVING count(*) >= :pieces AND bool_and(coalesce(t.super_type_id, 0) NOT IN (:cosmetic))
            ORDER BY s.id
            SQL, ['min' => $minLevel, 'max' => $maxLevel, 'pieces' => self::MIN_PIECES, 'cosmetic' => self::COSMETIC_SUPER_TYPES, 'ok' => Eligibility::sqlArray($this->eligibility->ids(V::PANOPLIE))], ['cosmetic' => ArrayParameterType::INTEGER]));
    }

    /**
     * Les pièces d'une panoplie, dans l'ordre des emplacements.
     *
     * @return array<int, array{id: int, name: string, iconId: ?int, level: int, type: ?string, superType: ?int}>
     */
    public function pieces(int $setId): array
    {
        if (!isset($this->pieces[$setId])) {
            $rows = $this->db->fetchAllAssociative(<<<'SQL'
                SELECT i.id, i.name, i.icon_id, i.level, t.name AS type, t.super_type_id
                FROM dofus_item i LEFT JOIN dofus_item_type t ON t.id = i.type_id
                WHERE i.set_id = ? AND i.is_active
                SQL, [$setId]);
            $pieces = array_map(fn (array $r) => [
                'id' => (int) $r['id'],
                'name' => (string) $r['name'],
                'iconId' => $r['icon_id'] !== null ? (int) $r['icon_id'] : null,
                'level' => (int) $r['level'],
                'type' => $r['type'],
                'superType' => $r['super_type_id'] !== null ? (int) $r['super_type_id'] : null,
            ], $rows);
            $rank = fn (array $p) => array_search($p['superType'], self::SLOT_ORDER, true) === false ? 99 : array_search($p['superType'], self::SLOT_ORDER, true);
            usort($pieces, fn (array $a, array $b) => [$rank($a), $a['id']] <=> [$rank($b), $b['id']]);
            $this->pieces[$setId] = $pieces;
        }

        return $this->pieces[$setId];
    }

    public function evaluate(array $puzzle, mixed $value, array $guesses = []): GuessResult
    {
        $item = $this->resolve($value, array_column($this->pieces($puzzle['answer_ref']), 'id'));
        $right = $item['set_id'] === $puzzle['answer_ref'];
        $found = count(self::foundIds($guesses)) + ($right ? 1 : 0);
        $guess = [
            'id' => $item['id'],
            'name' => $item['name'],
            'image' => $item['icon_id'] !== null ? $this->assets->path(self::icon($item['icon_id'])) : null,
            'type' => $item['type'],
            'right' => $right,
            // Ce qui a été écrit, et le nombre de fautes pardonnées (le nom affiché est le vrai).
            'typed' => trim(mb_substr((string) $value, 0, 120)),
            'fixes' => $item['distance'],
        ];

        // Une pièce trouvée n'est pas ratée ; la dernière gagne la partie.
        return new GuessResult($right && $found >= count($this->pieces($puzzle['answer_ref'])), $guess, [], miss: !$right);
    }

    public function hint(array $puzzle, int $n): array
    {
        $pieces = $this->pieces($puzzle['answer_ref']);
        $set = $this->set($puzzle['answer_ref']);

        switch ($n) {
            case 1:
                $levels = array_column($pieces, 'level');
                $range = min($levels) === max($levels) ? sprintf('niveau %d', min($levels)) : sprintf('du niveau %d à %d', min($levels), max($levels));

                return ['kind' => 'level', 'label' => 'Niveau', 'value' => sprintf('Panoplie de niveau %d, pièces %s', $set['level'], $range)];
            case 2:
                $types = array_map(fn (array $p) => $p['type'] ?? 'Pièce', $pieces);

                return ['kind' => 'slots', 'label' => 'Les emplacements', 'value' => implode(', ', $types), 'slots' => $types];
            default:
                $letters = array_map(fn (array $p) => Feedback::firstLetter($p['name']), $pieces);

                return ['kind' => 'letters', 'label' => 'Premières lettres', 'value' => implode(', ', $letters), 'letters' => $letters];
        }
    }

    public function answer(array $puzzle): array
    {
        $set = $this->set($puzzle['answer_ref']);
        $pieces = array_map(fn (array $p) => $this->piece($p), $this->pieces($puzzle['answer_ref']));

        return ['id' => $set['id'], 'name' => $set['name'], 'level' => $set['level'], 'image' => $pieces[0]['image'] ?? null, 'pieces' => $pieces];
    }

    public function silhouetteSource(array $puzzle): ?string
    {
        return null;
    }

    /**
     * Le plateau : le nom de la panoplie et ses emplacements, remplis par les pièces trouvées ;
     * à la fin, toutes les pièces (celles qui manquaient marquées `missed`).
     */
    public function boardData(array $puzzle, array $guesses, bool $finished): array
    {
        $set = $this->set($puzzle['answer_ref']);
        $found = self::foundIds($guesses);
        $slots = [];
        foreach ($this->pieces($puzzle['answer_ref']) as $p) {
            $isFound = in_array($p['id'], $found, true);
            $slots[] = $isFound || $finished ? $this->piece($p) + ['missed' => !$isFound] : null;
        }

        return ['set' => $set['name'], 'total' => count($slots), 'found' => count($found), 'slots' => $slots];
    }

    /** @return int[] les pièces justes déjà proposées */
    private static function foundIds(array $guesses): array
    {
        return array_values(array_map(fn (array $g) => (int) $g['guess']['id'], array_filter($guesses, fn (array $g) => (bool) ($g['guess']['right'] ?? false))));
    }

    /** @return array{id: int, name: string, image: ?string, type: ?string} */
    private function piece(array $p): array
    {
        return ['id' => $p['id'], 'name' => $p['name'], 'image' => $p['iconId'] !== null ? $this->assets->path(self::icon($p['iconId'])) : null, 'type' => $p['type']];
    }

    /** @return array{id: int, name: string, level: int} */
    private function set(int $id): array
    {
        $row = $this->db->fetchAssociative('SELECT id, name, level FROM dofus_item_set WHERE id = ?', [$id]);
        if ($row === false) {
            throw TaverneError::notFound('Panoplie introuvable.');
        }

        return ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'level' => (int) $row['level']];
    }

    /**
     * La saisie libre ramenée à un objet (spec 10.1, § 4 : ItemMatcher). Un id n'est plus accepté :
     * on écrit le nom. Rien de reconnu, ou plusieurs objets : refusé sans compter d'essai.
     *
     * @param int[] $pieces les pièces de la panoplie de l'énigme
     *
     * @return array{id: int, name: string, icon_id: ?int, set_id: ?int, type: ?string, distance: int}
     */
    private function resolve(mixed $value, array $pieces): array
    {
        if (!is_string($value) || trim($value) === '') {
            throw TaverneError::invalid('Écris le nom d\'une pièce.');
        }
        $typed = trim(mb_substr($value, 0, 120));
        $m = $this->matcher->match($typed, $pieces);
        if ($m['status'] === ItemMatcher::AMBIGUOUS) {
            throw TaverneError::probe(sprintf('Plusieurs objets ressemblent à « %s » : précise.', $typed));
        }
        if ($m['status'] === ItemMatcher::NONE) {
            throw TaverneError::probe(sprintf('Aucun objet ne ressemble à « %s ».', $typed));
        }
        $row = $this->db->fetchAssociative(<<<'SQL'
            SELECT i.id, i.name, i.icon_id, i.set_id, t.name AS type
            FROM dofus_item i LEFT JOIN dofus_item_type t ON t.id = i.type_id
            WHERE i.id = ?
            SQL, [$m['id']]) ?: throw TaverneError::probe(sprintf('Aucun objet ne ressemble à « %s ».', $typed));

        return ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'icon_id' => $row['icon_id'] !== null ? (int) $row['icon_id'] : null, 'set_id' => $row['set_id'] !== null ? (int) $row['set_id'] : null, 'type' => $row['type'], 'distance' => $m['distance'] ?? 0];
    }
}
