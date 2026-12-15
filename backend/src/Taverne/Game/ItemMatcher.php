<?php

namespace App\Taverne\Game;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Panoplie, la saisie libre et tolérante (spec 10.1, § 4) : un nom écrit à la main, ramené à un
 * objet du vivier des pièces (les pièces des panoplies actives, hors apparat).
 *
 * 1. Égalité exacte de la forme normalisée (Feedback::loose : casse, accents, apostrophes, tirets
 *    et espaces ignorés) avec une pièce de la panoplie du jour, puis avec un objet du vivier.
 * 2. Sinon, distance de Damerau-Levenshtein (transpositions de lettres voisines comprises) sur la
 *    forme normalisée : 1 faute jusqu'à 8 caractères, 2 jusqu'à 16, 3 au-delà. À distance égale,
 *    les pièces de la panoplie passent devant les autres objets.
 * 3. Deux objets différents à la même plus petite distance : ambigu.
 *
 * Le navigateur ne reçoit jamais de liste : seulement l'objet reconnu, ou rien.
 */
final class ItemMatcher
{
    public const FOUND = 'found';
    public const OTHER = 'other';
    public const NONE = 'none';
    public const AMBIGUOUS = 'ambiguous';

    /** @var array<int, array{id: int, name: string, norm: string, len: int}>|null */
    private ?array $pool = null;

    public function __construct(
        private readonly Connection $db,
        #[Autowire(service: 'taverne.cache')] private readonly CacheInterface $cache,
    ) {
    }

    /** Le nombre de fautes tolérées pour une saisie de cette longueur (forme normalisée). */
    public static function tolerance(int $length): int
    {
        return $length <= 8 ? 1 : ($length <= 16 ? 2 : 3);
    }

    /**
     * Rapproche une saisie des pièces de la panoplie du jour ($pieces : leurs ids) et du vivier.
     *
     * @param int[] $pieces
     *
     * @return array{status: string, id?: int, distance?: int}
     */
    public function match(string $input, array $pieces): array
    {
        $norm = Feedback::loose(mb_substr($input, 0, 120));
        if ($norm === '') {
            return ['status' => self::NONE];
        }
        $pool = $this->pool();
        $inSet = array_flip($pieces);

        // 1. L'égalité exacte : une pièce de la panoplie d'abord, puis un objet du vivier.
        $exact = array_filter($pool, fn (array $i) => $i['norm'] === $norm);
        if ($exact !== []) {
            foreach ($exact as $i) {
                if (isset($inSet[$i['id']])) {
                    return ['status' => self::FOUND, 'id' => $i['id'], 'distance' => 0];
                }
            }

            return ['status' => self::OTHER, 'id' => array_key_first($exact), 'distance' => 0];
        }

        // 2. La plus petite distance dans la tolérance.
        $chars = mb_str_split($norm);
        $len = count($chars);
        $max = self::tolerance($len);
        $best = $max + 1;
        $closest = [];
        foreach ($pool as $i) {
            if (abs($i['len'] - $len) > min($max, $best)) {
                continue;
            }
            $d = self::distance($chars, mb_str_split($i['norm']), min($max, $best));
            if ($d < $best) {
                $best = $d;
                $closest = [$i];
            } elseif ($d === $best) {
                $closest[] = $i;
            }
        }
        if ($closest === [] || $best > $max) {
            return ['status' => self::NONE];
        }

        // 3. À égalité, les pièces de la panoplie passent devant ; deux objets différents, c'est ambigu.
        $fromSet = array_values(array_filter($closest, fn (array $i) => isset($inSet[$i['id']])));
        $candidates = $fromSet !== [] ? $fromSet : $closest;
        $names = array_unique(array_column($candidates, 'norm'));
        if (count($names) > 1) {
            return ['status' => self::AMBIGUOUS];
        }

        return ['status' => $fromSet !== [] ? self::FOUND : self::OTHER, 'id' => $candidates[0]['id'], 'distance' => $best];
    }

    /**
     * Distance de Damerau-Levenshtein (alignement optimal : insertion, suppression, substitution,
     * transposition de deux voisins), arrêtée dès qu'elle dépasse $limit (elle renvoie alors $limit + 1).
     *
     * @param string[] $a
     * @param string[] $b
     */
    public static function distance(array $a, array $b, int $limit): int
    {
        $n = count($a);
        $m = count($b);
        if (abs($n - $m) > $limit) {
            return $limit + 1;
        }
        $before = [];
        $prev = range(0, $m);
        for ($i = 1; $i <= $n; $i++) {
            $cur = [$i];
            $rowMin = $i;
            for ($j = 1; $j <= $m; $j++) {
                $cost = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
                $v = min($prev[$j] + 1, $cur[$j - 1] + 1, $prev[$j - 1] + $cost);
                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                    $v = min($v, $before[$j - 2] + 1);
                }
                $cur[$j] = $v;
                $rowMin = min($rowMin, $v);
            }
            if ($rowMin > $limit) {
                return $limit + 1;
            }
            $before = $prev;
            $prev = $cur;
        }

        return min($prev[$m], $limit + 1);
    }

    /**
     * Le vivier des pièces, normalisé : les objets actifs des panoplies actives, hors apparat, qui
     * ont un nom. Gardé en cache, sous une clé qui change avec la synchro des objets.
     *
     * @return array<int, array{id: int, name: string, norm: string, len: int}>
     */
    private function pool(): array
    {
        if ($this->pool === null) {
            $stamp = $this->db->fetchOne("SELECT concat((SELECT count(*) FROM dofus_item), '|', (SELECT max(synced_at) FROM dofus_item), '|', (SELECT count(*) FROM dofus_item_set), '|', (SELECT max(synced_at) FROM dofus_item_set))");
            $this->pool = $this->cache->get('panoplie_pieces_' . md5((string) $stamp), function (): array {
                $rows = $this->db->fetchAllAssociative(<<<'SQL'
                    SELECT i.id, i.name
                    FROM dofus_item i
                    JOIN dofus_item_set s ON s.id = i.set_id AND s.is_active
                    LEFT JOIN dofus_item_type t ON t.id = i.type_id
                    WHERE i.is_active AND coalesce(t.super_type_id, 0) NOT IN (:cosmetic) AND coalesce(trim(i.name), '') <> ''
                    ORDER BY i.id
                    SQL, ['cosmetic' => PanoplieRules::COSMETIC_SUPER_TYPES], ['cosmetic' => ArrayParameterType::INTEGER]);
                $pool = [];
                foreach ($rows as $r) {
                    $norm = Feedback::loose((string) $r['name']);
                    $pool[(int) $r['id']] = ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'norm' => $norm, 'len' => mb_strlen($norm)];
                }

                return $pool;
            });
        }

        return $this->pool;
    }
}
