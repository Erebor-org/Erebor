<?php

namespace App\Events;

use App\Dofus\DofusAssets;
use App\Events\EventVocabulary as V;
use App\Taverne\Game\Feedback;
use App\Taverne\Game\PanoplieRules;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Les objets de la cagnotte : une liste d'objets du jeu (`dofus_item`, avec icône et type) ou de
 * lots libres (« Un tour en donjon »), chacun avec sa quantité. On garde dans la liste le nom,
 * l'icône et le type au moment de l'ajout, pour l'afficher sans requête ; le texte
 * (`pot_items`, « 2 × Coiffe du Bouftou royal, Un tour en donjon ») en est tiré pour l'historique,
 * Discord et les compteurs.
 */
final class PotItems
{
    public const SEARCH_LIMIT = 12;
    public const MAX = 30;
    public const NAME_MAX = 80;
    public const QUANTITY_MAX = 9999;

    public function __construct(
        private readonly Connection $db,
        private readonly DofusAssets $assets,
    ) {
    }

    /** @return list<array{id: int, name: string, type: ?string, image: ?string}> les objets du jeu dont le nom contient la saisie */
    public function search(string $q): array
    {
        $q = trim(mb_substr($q, 0, 60));
        if (mb_strlen($q) < 2) {
            return [];
        }
        // Chaque mot doit se trouver dans le nom : « coiffe bou » trouve « Coiffe du Bouftou ».
        $words = array_slice(array_values(array_filter(preg_split('/\s+/', Feedback::fold($q)))), 0, 5);
        $fold = Feedback::foldSql('i.name');
        $where = [];
        // Les noms qui commencent par le premier mot passent devant (« Coiffe du Bouftou » avant « Boufcoiffe »).
        $params = ['prefix' => addcslashes($words[0] ?? '', '%_\\') . '%'];
        foreach ($words as $n => $word) {
            $where[] = sprintf('%s LIKE :w%d', $fold, $n);
            $params['w' . $n] = '%' . addcslashes($word, '%_\\') . '%';
        }
        $rows = $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT i.id, i.name, i.icon_id, t.name AS type
            FROM dofus_item i LEFT JOIN dofus_item_type t ON t.id = i.type_id
            WHERE i.is_active AND %2$s
            ORDER BY (%1$s LIKE :prefix) DESC, length(i.name) ASC, i.name ASC, i.id ASC
            LIMIT %3$d
            SQL, $fold, implode(' AND ', $where), self::SEARCH_LIMIT), $params);

        return array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'type' => $r['type'],
            'image' => $this->image($r['icon_id'] !== null ? (int) $r['icon_id'] : null),
        ], $rows);
    }

    /**
     * La liste envoyée par l'animateur, vérifiée : un objet du jeu reprend son nom, son icône et son
     * type de la base ; un lot libre n'a qu'un nom. Les doublons s'additionnent.
     *
     * @return list<array{id: ?int, name: string, quantity: int, iconId: ?int, type: ?string}>
     */
    public function clean(mixed $list): array
    {
        if (!is_array($list) || !array_is_list($list)) {
            throw EventError::invalid('Les objets de la cagnotte sont une liste.');
        }
        if (count($list) > self::MAX) {
            throw EventError::invalid(sprintf('Pas plus de %d objets dans la cagnotte.', self::MAX));
        }
        $ids = [];
        foreach ($list as $row) {
            if (!is_array($row)) {
                throw EventError::invalid('Un objet de la cagnotte est mal formé.');
            }
            $quantity = $row['quantity'] ?? 1;
            if (!is_int($quantity) || $quantity < 1 || $quantity > self::QUANTITY_MAX) {
                throw EventError::invalid(sprintf('Une quantité va de 1 à %d.', self::QUANTITY_MAX));
            }
            if (isset($row['id'])) {
                if (!is_int($row['id'])) {
                    throw EventError::invalid('Un objet de la cagnotte est mal formé.');
                }
                $ids[] = $row['id'];
            }
        }
        $known = [];
        if ($ids !== []) {
            foreach ($this->db->fetchAllAssociative(
                'SELECT i.id, i.name, i.icon_id, t.name AS type FROM dofus_item i LEFT JOIN dofus_item_type t ON t.id = i.type_id WHERE i.id IN (:ids)',
                ['ids' => array_values(array_unique($ids))],
                ['ids' => ArrayParameterType::INTEGER],
            ) as $r) {
                $known[(int) $r['id']] = $r;
            }
        }

        $out = [];
        foreach ($list as $row) {
            $quantity = $row['quantity'] ?? 1;
            if (isset($row['id'])) {
                $item = $known[$row['id']] ?? throw EventError::invalid('Cet objet n\'existe pas dans le jeu.');
                $entry = ['id' => (int) $item['id'], 'name' => $item['name'], 'quantity' => $quantity, 'iconId' => $item['icon_id'] !== null ? (int) $item['icon_id'] : null, 'type' => $item['type']];
                $key = 'id:' . $entry['id'];
            } else {
                $name = Text::clean(is_string($row['name'] ?? null) ? $row['name'] : null, self::NAME_MAX, 'Le nom du lot');
                if ($name === null) {
                    throw EventError::invalid('Un lot libre a besoin d\'un nom.');
                }
                $entry = ['id' => null, 'name' => $name, 'quantity' => $quantity, 'iconId' => null, 'type' => null];
                $key = 'name:' . Feedback::fold($name);
            }
            if (isset($out[$key])) {
                $out[$key]['quantity'] = min(self::QUANTITY_MAX, $out[$key]['quantity'] + $quantity);
            } else {
                $out[$key] = $entry;
            }
        }

        return array_values($out);
    }

    /** « 2 × Coiffe du Bouftou royal, Un tour en donjon », coupé à la taille de `pot_items`. */
    public static function text(array $list): ?string
    {
        if ($list === []) {
            return null;
        }
        $text = implode(', ', array_map(fn (array $i) => ($i['quantity'] > 1 ? $i['quantity'] . ' × ' : '') . $i['name'], $list));

        return mb_strlen($text) > V::POT_ITEMS_MAX ? mb_substr($text, 0, V::POT_ITEMS_MAX - 1) . '…' : $text;
    }

    /**
     * Les objets ajoutés entre deux textes de la cagnotte (« 2 × Coiffe, Wabbit ») : un nouvel objet
     * ou une quantité qui monte. Sert à annoncer un ajout d'objets, même sans kamas.
     *
     * @return list<string> « Fëanor », « 2 × Coiffe du Bouftou »
     */
    public static function added(?string $before, ?string $after): array
    {
        $old = self::quantities($before);
        $out = [];
        foreach (self::quantities($after) as $key => [$name, $quantity]) {
            $more = $quantity - ($old[$key][1] ?? 0);
            if ($more > 0) {
                $out[] = ($more > 1 ? $more . ' × ' : '') . $name;
            }
        }

        return $out;
    }

    /** @return array<string, array{string, int}> nom replié → [nom, quantité] */
    private static function quantities(?string $text): array
    {
        $out = [];
        foreach (preg_split('/\n|,/', (string) $text) as $part) {
            $part = trim($part);
            if ($part === '' || $part === '…') {
                continue;
            }
            [$quantity, $name] = preg_match('/^(\d+)\s*[×x]\s*(.+)$/u', $part, $m) ? [(int) $m[1], trim($m[2])] : [1, $part];
            $key = Feedback::fold($name);
            $out[$key] = [$name, ($out[$key][1] ?? 0) + $quantity];
        }

        return $out;
    }

    /**
     * Ce que montre la page : la liste enregistrée, ou, pour une cagnotte saisie avant le sélecteur,
     * les lignes du texte libre comme des lots libres.
     *
     * @return list<array{id: ?int, name: string, quantity: int, type: ?string, image: ?string}>
     */
    public function view(?array $list, ?string $text): array
    {
        if ($list === null) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\n|,/', (string) $text))));

            return array_map(fn (string $name) => ['id' => null, 'name' => $name, 'quantity' => 1, 'type' => null, 'image' => null], $lines);
        }

        return array_map(fn (array $i) => [
            'id' => $i['id'] ?? null,
            'name' => $i['name'],
            'quantity' => $i['quantity'] ?? 1,
            'type' => $i['type'] ?? null,
            'image' => $this->image($i['iconId'] ?? null),
        ], $list);
    }

    private function image(?int $iconId): ?string
    {
        return $iconId !== null ? $this->assets->path(PanoplieRules::icon($iconId)) : null;
    }
}
