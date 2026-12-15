<?php

namespace App\Taverne\Game;

use App\Dofus\DofusAssets;
use App\Taverne\Play\BoardData;
use App\Taverne\Play\GameRules;
use App\Taverne\Play\GuessResult;
use App\Taverne\Play\Norm;
use App\Taverne\Draw\Eligibility;
use App\Taverne\ReferentialStamp;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Chaîne d'artisan (spec 10, § 5 ; 10b, réponse de Damien : « ressources communes ») : quatre
 * objets fabriqués à la suite, donc trois maillons. Pour chaque maillon, dans l'ordre, nommer une
 * ressource présente dans les recettes des deux objets voisins : toute ressource commune compte.
 * Une ressource juste ferme le maillon (jamais ratée) ; fausse, c'est un essai raté.
 *
 * Le jeu est explicite (spec 10.1, § 5) : le plateau montre les deux recettes du maillon en cours,
 * avec les quantités, et masque les ressources qui ferment un maillon (boardData) ; chaque essai
 * dit dans quelle recette est la ressource proposée (where). Mode libre Difficile : toutes les
 * ressources des deux recettes sont masquées.
 *
 * La chaîne se déduit de l'objet tiré (`answer_ref`), de façon déterministe : l'énigme ne garde
 * qu'un id. Indices (après 4, 8 et 12 essais ratés), pour chaque maillon : les métiers des deux
 * objets, puis le type d'une ressource commune, puis sa première lettre.
 */
final class ArtisanRules implements GameRules, BoardData
{
    public const LINKS = 3;
    public const BOTH = 'BOTH';
    public const A_ONLY = 'A_ONLY';
    public const B_ONLY = 'B_ONLY';
    public const NONE = 'NONE';
    /** Le tirage du jour (« Facile ») : des objets jusqu'au niveau 100. */
    public const DAILY_MAX_LEVEL = 100;
    /** La forgemagie, l'élevage et « Base » (voir Eligibility). */
    private const EXCLUDED_JOBS = Eligibility::ARTISAN_EXCLUDED_JOBS;

    /** @var array<int, array{id: int, name: string, iconId: int, level: int, job: string, ingredients: array<int, int>}>|null */
    private ?array $recipes = null;
    /** @var array<int, int[]> ressource → objets dont la recette la contient */
    private array $usedIn = [];
    /** @var array<int, int[]|null> */
    private array $chains = [];

    /** @var array<int, array{id: int, name: string, image: ?string}> ressources déjà lues */
    private array $resources = [];

    public function __construct(
        private readonly DofusAssets $assets,
        private readonly Connection $db,
        #[Autowire(service: 'taverne.cache')] private readonly CacheInterface $cache,
        private readonly Eligibility $eligibility,
        private readonly ReferentialStamp $referential,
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
            $stamp = $this->referential->get();
            $key = 'artisan_recipes_v2_' . md5($this->assets->version() . '|' . $stamp);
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
        foreach ($rows as $r) {
            // Une recette incomplète (objet ou ressource sans nom ni icône) est écartée tout entière :
            // en retirer la ressource fautive montrerait une recette fausse (spec 10.1, § 1).
            if (!$this->eligibility->accepts(V::ARTISAN, (int) $r['result_id'])) {
                continue;
            }
            $ingredients = [];
            foreach (json_decode((string) $r['ingredients'], true) ?: [] as $ing) {
                $id = (int) ($ing['itemId'] ?? 0);
                if ($id > 0) {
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
        $recipes = $this->recipes();
        $where = self::where($resource['id'], $recipes[$items[$link]], $recipes[$items[$link + 1]]);
        $right = $where === self::BOTH;
        $guess = [
            'id' => $resource['id'],
            'name' => $resource['name'],
            'image' => $resource['image'],
            'step' => $link,
            'right' => $right,
            // Dans quelle recette est la ressource proposée (spec 10.1, § 5) : les deux (maillon
            // fermé), celle de A seulement, celle de B seulement, ou aucune.
            'where' => $where,
            'between' => [$recipes[$items[$link]]['name'], $recipes[$items[$link + 1]]['name']],
        ];

        return new GuessResult($right && $link + 1 >= self::LINKS, $guess, [], miss: !$right);
    }

    /** BOTH, A_ONLY, B_ONLY ou NONE : la ressource dans les recettes des deux objets du maillon. */
    public static function where(int $resource, array $a, array $b): string
    {
        $inA = isset($a['ingredients'][$resource]);
        $inB = isset($b['ingredients'][$resource]);

        return $inA && $inB ? self::BOTH : ($inA ? self::A_ONLY : ($inB ? self::B_ONLY : self::NONE));
    }

    /**
     * Les indices (après 4, 8 et 12 essais ratés), maillon par maillon : le plateau montre celui du
     * maillon en cours. I les métiers des deux objets, II le type de la ressource commune
     * (« Laine », « Corne »…), III sa première lettre. Les quantités sont toujours visibles
     * (spec 10.1, § 5) : ce n'est plus un indice.
     */
    public function hint(array $puzzle, int $n): array
    {
        $items = $this->chainOf($puzzle);
        $recipes = $this->recipes();
        if ($n === 1) {
            $jobs = [];
            for ($k = 0; $k < self::LINKS; $k++) {
                $jobs[] = [$recipes[$items[$k]]['job'], $recipes[$items[$k + 1]]['job']];
            }

            return ['kind' => 'jobs', 'label' => 'Les métiers', 'value' => implode(' · ', array_map(fn (array $j) => implode(' ⟷ ', $j), $jobs)), 'links' => $jobs];
        }
        $picked = [];
        for ($k = 0; $k < self::LINKS; $k++) {
            $picked[] = $this->common($items[$k], $items[$k + 1])[0];
        }
        if ($n === 2) {
            $types = array_map(fn (int $res) => $this->resourceType($res) ?? 'Ressource', $picked);

            return ['kind' => 'type', 'label' => 'Le type de la ressource', 'value' => implode(' · ', $types), 'links' => $types];
        }
        $letters = array_map(fn (int $res) => Feedback::firstLetter($this->resource($res)['name']), $picked);

        return ['kind' => 'letter', 'label' => 'La première lettre', 'value' => implode(' · ', $letters), 'links' => $letters];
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
     * Le plateau (spec 10.1, § 5) : les quatre objets et leur métier, les maillons (la ressource
     * trouvée), le maillon en cours et **ses deux recettes**, ressource par ressource, avec leur
     * quantité. Pendant la partie, une ressource qui ferme un maillon pas encore fermé est masquée :
     * ni id, ni nom, ni icône, seulement sa quantité et sa place.
     * - `common` : commune aux deux recettes du maillon en cours (la case « ? » dorée) ;
     * - `later` : la réponse d'un maillon suivant (la montrer maintenant le donnerait d'avance) ;
     * - `hidden` : en mode libre Difficile, toutes les ressources sont masquées.
     * Une ressource déjà trouvée reste visible. À la fin, tout est montré, avec les ressources
     * communes de chaque maillon.
     */
    public function boardData(array $puzzle, array $guesses, bool $finished): array
    {
        $items = $this->chainOf($puzzle);
        $recipes = $this->recipes();
        $current = min(self::LINKS - 1, self::solved($guesses));
        $hard = $puzzle['level'] === V::DIFF_DIFFICILE;

        // Toutes les ressources que le plateau peut montrer, lues d'un coup.
        $wanted = array_merge(array_keys($recipes[$items[$current]]['ingredients'] ?? []), array_keys($recipes[$items[$current + 1]]['ingredients'] ?? []));
        if ($finished) {
            for ($k = 0; $k < self::LINKS; $k++) {
                $wanted = array_merge($wanted, $this->common($items[$k], $items[$k + 1]));
            }
        }
        $this->loadResources(array_map('intval', $wanted));

        $links = [];
        $found = [];
        for ($k = 0; $k < self::LINKS; $k++) {
            $hit = null;
            foreach ($guesses as $g) {
                if (($g['guess']['step'] ?? null) === $k && ($g['guess']['right'] ?? false)) {
                    $hit = ['id' => $g['guess']['id'], 'name' => $g['guess']['name'], 'image' => $g['guess']['image'] ?? null];
                    $found[$g['guess']['id']] = true;
                }
            }
            $link = ['found' => $hit];
            if ($finished) {
                $link['common'] = array_map(fn (int $id) => $this->resource($id), $this->common($items[$k], $items[$k + 1]));
            }
            $links[] = $link;
        }

        // Les réponses encore à trouver : celles du maillon en cours, puis celles des suivants.
        $open = [];
        if (!$finished) {
            for ($k = self::LINKS - 1; $k >= $current; $k--) {
                foreach ($this->common($items[$k], $items[$k + 1]) as $res) {
                    $open[$res] = $k === $current ? 'common' : 'later';
                }
            }
        }
        $recipe = function (int $itemId) use ($recipes, $finished, $hard, $open, $found): array {
            $r = $recipes[$itemId];
            $out = [];
            foreach ($r['ingredients'] as $res => $qty) {
                $masked = !$finished && !isset($found[$res]) && ($hard || isset($open[$res]));
                $out[] = $masked
                    ? ['hidden' => true, 'kind' => $hard ? 'hidden' : $open[$res], 'qty' => $qty]
                    : $this->resource($res) + ['qty' => $qty, 'found' => isset($found[$res])];
            }

            return ['item' => $this->item($itemId) + ['job' => $r['job']], 'ingredients' => $out];
        };

        return [
            'items' => array_map(fn (int $id) => $this->item($id) + ['job' => $recipes[$id]['job']], $items),
            'links' => $links,
            'current' => $current,
            'hard' => $hard,
            'recipes' => [$recipe($items[$current]), $recipe($items[$current + 1])],
        ];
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

    /** @return array{id: int, name: string, image: ?string} */
    private function item(int $id): array
    {
        $r = $this->recipes()[$id] ?? throw TaverneError::notFound('Objet introuvable.');

        return ['id' => $id, 'name' => $r['name'], 'image' => $this->assets->path(PanoplieRules::icon($r['iconId']))];
    }

    /** Le type d'une ressource (« Laine », « Corne »…), pour l'indice II. */
    private function resourceType(int $id): ?string
    {
        $type = $this->db->fetchOne('SELECT t.name FROM dofus_item i JOIN dofus_item_type t ON t.id = i.type_id WHERE i.id = ?', [$id]);

        return $type === false || trim((string) $type) === '' ? null : (string) $type;
    }

    /** @return array{id: int, name: string, image: ?string} */
    private function resource(int $id): array
    {
        if (!isset($this->resources[$id])) {
            $this->loadResources([$id]);
        }

        return $this->resources[$id] ?? throw TaverneError::notFound('Ressource introuvable.');
    }

    /**
     * Lit en une requête les ressources pas encore lues (le plateau en montre une vingtaine : une
     * requête chacune auparavant, à chaque affichage et à chaque essai).
     *
     * @param int[] $ids
     */
    private function loadResources(array $ids): void
    {
        $ids = array_values(array_unique(array_filter($ids, fn (int $id) => !isset($this->resources[$id]))));
        if ($ids === []) {
            return;
        }
        foreach ($this->db->fetchAllAssociative('SELECT id, name, icon_id FROM dofus_item WHERE id IN (:ids)', ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]) as $row) {
            $this->resources[(int) $row['id']] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'image' => $row['icon_id'] !== null ? $this->assets->path(PanoplieRules::icon((int) $row['icon_id'])) : null];
        }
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
