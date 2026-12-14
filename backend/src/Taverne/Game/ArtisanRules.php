<?php

namespace App\Taverne\Game;

use App\Dofus\DofusAssets;
use App\Taverne\Play\BoardData;
use App\Taverne\Play\GameRules;
use App\Taverne\Play\GuessResult;
use App\Taverne\Play\Norm;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Chaîne d'artisan (spec 10, § 5 ; 10b, réponse de Damien : « ressources communes ») : quatre
 * objets fabriqués à la suite, donc trois maillons. Pour chaque maillon, dans l'ordre, nommer une
 * ressource présente dans les recettes des deux objets voisins : toute ressource commune compte.
 * Une ressource juste ferme le maillon (jamais ratée) ; fausse, c'est un essai raté.
 *
 * La chaîne se déduit de l'objet tiré (`answer_ref`), de façon déterministe : l'énigme ne garde
 * qu'un id. Indices (après 4, 8 et 12 essais ratés), pour chaque maillon : les métiers des objets,
 * puis les quantités d'une ressource commune dans les deux recettes, puis sa première lettre.
 */
final class ArtisanRules implements GameRules, BoardData
{
    public const LINKS = 3;
    /** Le tirage du jour (« Facile ») : des objets jusqu'au niveau 100. */
    public const DAILY_MAX_LEVEL = 100;
    /** La forgemagie (des runes, pas des fabrications) et l'élevage (des croisements de montures). */
    private const EXCLUDED_JOBS = [44, 48, 62, 63, 64, 74, 79];

    /** @var array<int, array{id: int, name: string, iconId: int, level: int, job: string, ingredients: array<int, int>}>|null */
    private ?array $recipes = null;
    /** @var array<int, int[]> ressource → objets dont la recette la contient */
    private array $usedIn = [];
    /** @var array<int, int[]|null> */
    private array $chains = [];

    public function __construct(
        private readonly DofusAssets $assets,
        private readonly Connection $db,
        #[Autowire(service: 'taverne.cache')] private readonly CacheInterface $cache,
    ) {
    }

    public function game(): string
    {
        return V::ARTISAN;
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

    /**
     * Les recettes utilisables (au moins deux ingrédients, objet et ingrédients avec icône), par objet.
     *
     * @return array<int, array{id: int, name: string, iconId: int, level: int, job: string, ingredients: array<int, int>}>
     */
    public function recipes(): array
    {
        if ($this->recipes === null) {
            // Vérifier des milliers d'icônes à chaque essai coûte cher : la table se garde en cache,
            // sous une clé qui change avec le pack et avec la synchro des recettes et des objets.
            $stamp = $this->db->fetchOne('SELECT concat((SELECT count(*) FROM dofus_recipe), \'|\', (SELECT max(synced_at) FROM dofus_recipe), \'|\', (SELECT max(synced_at) FROM dofus_item))');
            $key = 'artisan_recipes_' . md5($this->assets->version() . '|' . $stamp);
            [$this->recipes, $this->usedIn] = $this->cache->get($key, fn () => $this->buildRecipes());
        }

        return $this->recipes;
    }

    /** @return array{0: array<int, array<string, mixed>>, 1: array<int, int[]>} */
    private function buildRecipes(): array
    {
        $recipes = [];
        $usedIn = [];
        $rows = $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT r.result_id, r.ingredients, i.name, i.icon_id, i.level, j.name AS job
            FROM dofus_recipe r
            JOIN dofus_item i ON i.id = r.result_id AND i.is_active
            JOIN dofus_job j ON j.id = r.job_id
            WHERE r.is_active AND r.job_id NOT IN (%s) AND i.icon_id IS NOT NULL
            ORDER BY r.result_id
            SQL, implode(', ', self::EXCLUDED_JOBS)));
        $icons = $this->ingredientIcons();
        foreach ($rows as $r) {
            if (!$this->assets->has(PanoplieRules::icon((int) $r['icon_id']))) {
                continue;
            }
            $ingredients = [];
            foreach (json_decode((string) $r['ingredients'], true) ?: [] as $ing) {
                $id = (int) ($ing['itemId'] ?? 0);
                if ($id > 0 && isset($icons[$id])) {
                    $ingredients[$id] = (int) ($ing['qty'] ?? 1);
                }
            }
            if (count($ingredients) < 2) {
                continue;
            }
            $id = (int) $r['result_id'];
            $recipes[$id] = ['id' => $id, 'name' => (string) $r['name'], 'iconId' => (int) $r['icon_id'], 'level' => (int) $r['level'], 'job' => (string) $r['job'], 'ingredients' => $ingredients];
            foreach (array_keys($ingredients) as $res) {
                $usedIn[$res][] = $id;
            }
        }

        return [$recipes, $usedIn];
    }

    /**
     * La chaîne qui part d'un objet : quatre objets distincts, chacun partageant une ressource avec
     * le suivant (et aucun n'étant ressource de ses voisins). Déterministe ; null s'il n'y en a pas.
     *
     * @return int[]|null
     */
    public function chain(int $start, int $maxLevel = self::DAILY_MAX_LEVEL): ?array
    {
        $key = $start . '|' . $maxLevel;
        if (!array_key_exists($key, $this->chains)) {
            $recipes = $this->recipes();
            $this->chains[$key] = isset($recipes[$start]) && $recipes[$start]['level'] <= $maxLevel ? $this->extend([$start], $maxLevel) : null;
        }

        return $this->chains[$key];
    }

    /** @return int[] les objets d'où part une chaîne complète */
    public function pool(int $maxLevel = self::DAILY_MAX_LEVEL): array
    {
        $ids = [];
        foreach ($this->recipes() as $id => $r) {
            if ($r['level'] <= $maxLevel && $this->chain($id, $maxLevel) !== null) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** @return int[] les ressources qu'on peut proposer : celles des recettes retenues */
    public function resources(): array
    {
        $this->recipes();

        return array_keys($this->usedIn);
    }

    /** @return int[] les ressources communes aux recettes de deux objets */
    public function common(int $a, int $b): array
    {
        $recipes = $this->recipes();
        $ids = array_values(array_intersect(array_keys($recipes[$a]['ingredients']), array_keys($recipes[$b]['ingredients'])));
        sort($ids);

        return $ids;
    }

    public function evaluate(array $puzzle, mixed $value, array $guesses = []): GuessResult
    {
        $items = $this->chainOf($puzzle);
        $link = self::solved($guesses);
        $resource = $this->resolve($value);
        $right = in_array($resource['id'], $this->common($items[$link], $items[$link + 1]), true);
        $guess = ['id' => $resource['id'], 'name' => $resource['name'], 'image' => $resource['image'], 'step' => $link, 'right' => $right];

        return new GuessResult($right && $link + 1 >= self::LINKS, $guess, [], miss: !$right);
    }

    public function hint(array $puzzle, int $n): array
    {
        $items = $this->chainOf($puzzle);
        $recipes = $this->recipes();
        if ($n === 1) {
            $jobs = array_map(fn (int $id) => $recipes[$id]['job'], $items);

            return ['kind' => 'jobs', 'label' => 'Métiers', 'value' => implode(' → ', $jobs), 'jobs' => $jobs];
        }
        $picked = [];
        for ($k = 0; $k < self::LINKS; $k++) {
            $res = $this->common($items[$k], $items[$k + 1])[0];
            $picked[] = ['res' => $res, 'a' => $recipes[$items[$k]]['ingredients'][$res], 'b' => $recipes[$items[$k + 1]]['ingredients'][$res]];
        }
        if ($n === 2) {
            $qty = array_map(fn (array $p) => sprintf('×%d et ×%d', $p['a'], $p['b']), $picked);

            return ['kind' => 'quantities', 'label' => 'Quantités', 'value' => implode(' · ', $qty), 'quantities' => $qty];
        }
        $letters = array_map(fn (array $p) => Feedback::firstLetter($this->resource($p['res'])['name']), $picked);

        return ['kind' => 'letters', 'label' => 'Premières lettres', 'value' => implode(' · ', $letters), 'letters' => $letters];
    }

    public function answer(array $puzzle): array
    {
        $items = $this->chainOf($puzzle);
        $links = [];
        for ($k = 0; $k < self::LINKS; $k++) {
            $links[] = array_map(fn (int $id) => $this->resource($id), $this->common($items[$k], $items[$k + 1]));
        }
        $first = $this->item($items[0]);

        return ['id' => $items[0], 'name' => $first['name'] . ' → ' . $this->item($items[self::LINKS])['name'], 'image' => $first['image'], 'links' => $links];
    }

    public function silhouetteSource(array $puzzle): ?string
    {
        return null;
    }

    /**
     * Le plateau : les quatre objets, les maillons fermés (la ressource trouvée) et le maillon en
     * cours ; à la fin, toutes les ressources communes de chaque maillon.
     */
    public function boardData(array $puzzle, array $guesses, bool $finished): array
    {
        $items = $this->chainOf($puzzle);
        $links = [];
        for ($k = 0; $k < self::LINKS; $k++) {
            $found = null;
            foreach ($guesses as $g) {
                if (($g['guess']['step'] ?? null) === $k && ($g['guess']['right'] ?? false)) {
                    $found = ['id' => $g['guess']['id'], 'name' => $g['guess']['name'], 'image' => $g['guess']['image'] ?? null];
                }
            }
            $link = ['found' => $found];
            if ($finished) {
                $link['common'] = array_map(fn (int $id) => $this->resource($id), $this->common($items[$k], $items[$k + 1]));
            }
            $links[] = $link;
        }

        return ['items' => array_map(fn (int $id) => $this->item($id), $items), 'links' => $links, 'current' => min(self::LINKS - 1, self::solved($guesses))];
    }

    private static function solved(array $guesses): int
    {
        return count(array_filter($guesses, fn (array $g) => (bool) ($g['guess']['right'] ?? false)));
    }

    /** @return int[] */
    private function chainOf(array $puzzle): array
    {
        return $this->chain($puzzle['answer_ref'], self::maxLevel($puzzle['level'])) ?? throw TaverneError::notFound('Chaîne introuvable.');
    }

    /** Le niveau maximal des objets d'une chaîne, selon le niveau de l'énigme (le jour : Facile). */
    public static function maxLevel(string $level): int
    {
        return self::DAILY_MAX_LEVEL;
    }

    /** @param int[] $chain */
    private function extend(array $chain, int $maxLevel): ?array
    {
        if (count($chain) === self::LINKS + 1) {
            return $chain;
        }
        $recipes = $this->recipes();
        $last = end($chain);
        $next = [];
        foreach (array_keys($recipes[$last]['ingredients']) as $res) {
            foreach ($this->usedIn[$res] ?? [] as $id) {
                if ($recipes[$id]['level'] <= $maxLevel && !in_array($id, $chain, true)
                    && !isset($recipes[$last]['ingredients'][$id]) && !isset($recipes[$id]['ingredients'][$last])) {
                    $next[$id] = true;
                }
            }
        }
        $next = array_keys($next);
        sort($next);
        if ($next === []) {
            return null;
        }
        $offset = crc32(implode('|', $chain)) % count($next);
        // Quelques essais suffisent : au-delà, on renonce à cette branche.
        for ($i = 0; $i < min(8, count($next)); $i++) {
            $found = $this->extend([...$chain, $next[($offset + $i) % count($next)]], $maxLevel);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /** @return array<int, true> les ressources qui ont une icône dans le pack */
    private function ingredientIcons(): array
    {
        $icons = [];
        foreach ($this->db->fetchAllAssociative(<<<'SQL'
            SELECT DISTINCT i.id, i.icon_id FROM dofus_item i
            JOIN (SELECT DISTINCT (e->>'itemId')::int AS id FROM dofus_recipe r, jsonb_array_elements(r.ingredients) e WHERE r.is_active) u ON u.id = i.id
            WHERE i.icon_id IS NOT NULL
            SQL) as $r) {
            if ($this->assets->has(PanoplieRules::icon((int) $r['icon_id']))) {
                $icons[(int) $r['id']] = true;
            }
        }

        return $icons;
    }

    /** @return array{id: int, name: string, image: ?string} */
    private function item(int $id): array
    {
        $r = $this->recipes()[$id] ?? throw TaverneError::notFound('Objet introuvable.');

        return ['id' => $id, 'name' => $r['name'], 'image' => $this->assets->path(PanoplieRules::icon($r['iconId']))];
    }

    /** @return array{id: int, name: string, image: ?string} */
    private function resource(int $id): array
    {
        $row = $this->db->fetchAssociative('SELECT id, name, icon_id FROM dofus_item WHERE id = ?', [$id]);
        if ($row === false) {
            throw TaverneError::notFound('Ressource introuvable.');
        }

        return ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'image' => $row['icon_id'] !== null ? $this->assets->path(PanoplieRules::icon((int) $row['icon_id'])) : null];
    }

    /**
     * Une ressource : un objet qui entre dans au moins une recette, par id ou par nom exact.
     *
     * @return array{id: int, name: string, image: ?string}
     */
    private function resolve(mixed $value): array
    {
        $this->recipes();
        $id = null;
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $id = (int) $value;
        } elseif (is_string($value) && trim($value) !== '') {
            foreach ($this->db->fetchFirstColumn(sprintf('SELECT id FROM dofus_item WHERE %s = ? ORDER BY id', Feedback::foldSql('name')), [Feedback::fold(trim($value))]) as $candidate) {
                if (isset($this->usedIn[(int) $candidate])) {
                    $id = (int) $candidate;
                    break;
                }
            }
        }
        if ($id === null || !isset($this->usedIn[$id])) {
            throw TaverneError::invalid('Ce n\'est pas une ressource de recette.');
        }

        return $this->resource($id);
    }
}
