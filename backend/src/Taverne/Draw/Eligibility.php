<?php

namespace App\Taverne\Draw;

use App\Dofus\DofusAssets;
use App\Entity\Characters;
use App\Taverne\Game\PanoplieRules;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Une cible incomplète n'existe pas pour le jeu (spec 10.1, § 1) : pour chaque jeu, la liste de
 * ce qui manque à chaque cible possible. Une cible à qui il manque un trait affiché ou utilisé par
 * un indice n'est ni tirée (viviers du jour et du mode libre), ni proposée (autocomplétion), ni
 * acceptée comme essai (elle répond comme un nom inconnu, sans compter d'essai).
 *
 * Une chaîne vide, null, un niveau à 0 ou une image absente du pack comptent comme manquants.
 * Les cibles sont celles des tables du référentiel, avant les règles propres à chaque jeu
 * (types de monstre, niveaux, nombre de pièces…) : ces règles restent dans les viviers.
 *
 * - Monstres (Dofusdle, Avis, Fragment) : par id de monstre actif et montré au bestiaire.
 * - Fragment : les classes ont l'id opposé du leur (comme dans FragmentRules).
 * - Sortdle : par id de sort ; Panoplie : par id de panoplie ; Chaîne d'artisan : par id de
 *   l'objet fabriqué ; Erebordle : par id de personnage principal non archivé.
 *
 * Le référentiel ne bouge qu'à la synchro et au changement de pack : ces tables se gardent en
 * cache sous une clé qui change avec eux. Erebordle se recalcule à chaque fois (les fiches des
 * membres changent tous les jours, et compléter sa fiche remet un membre dans le jeu).
 */
final class Eligibility
{
    // Les raisons, telles que les lit la table ronde.
    public const NAME = 'nom';
    public const IMAGE = 'image';
    public const REGION = 'région';
    public const ZONE = 'zone';
    public const LEVEL = 'niveau';
    public const FAMILY = 'famille';
    public const TYPE = 'type';
    public const LOOT = 'butin avec icône';
    public const SYMBOL = 'symbole de classe';
    public const CLASS_ = 'classe';
    public const AP = 'PA';
    public const ICON = 'icône';
    public const PIECES = 'moins de 3 pièces complètes';
    public const PIECE = 'pièce sans nom, icône ou type';
    public const JOB = 'métier';
    public const INGREDIENT = 'ressource sans nom ou icône';
    public const RANK = 'rang';
    public const ARRIVAL = 'mois d\'arrivée';
    public const RECRUITER = 'recruteur';

    /** Les jeux suivis, dans l'ordre du journal. */
    public const GAMES = [V::DOFUSDLE, V::SORTDLE, V::FRAGMENT, V::PANOPLIE, V::ARTISAN, V::EREBORDLE, V::AVIS];

    /** Super-types des objets d'apparat (voir PanoplieRules). */
    private const COSMETIC_SUPER_TYPES = [22, 25];
    /**
     * Hors de la Chaîne d'artisan : la forgemagie (des runes, pas des fabrications), l'élevage (des
     * croisements de montures) et le métier 1, « Base » (fabrications sans métier, absentes du
     * référentiel des métiers : ces recettes n'ont jamais été en jeu).
     */
    public const ARTISAN_EXCLUDED_JOBS = [1, 44, 48, 62, 63, 64, 74, 79];
    public const MIN_PIECES = 3;
    /** Les panoplies du tirage (voir PanoplieRules::DAILY_LEVELS). */
    private const PANOPLIE_LEVELS = [100, 200];
    /** Les objets de la Chaîne d'artisan (voir ArtisanRules::DAILY_MAX_LEVEL). */
    private const ARTISAN_MAX_LEVEL = 100;

    /** @var array<string, array<int, string[]>> */
    private array $memo = [];
    private ?string $stamp = null;

    public function __construct(
        private readonly Connection $db,
        private readonly DofusAssets $assets,
        #[Autowire(service: 'taverne.cache')] private readonly CacheInterface $cache,
    ) {
    }

    /**
     * Ce qui manque à chaque cible possible du jeu (une liste vide : la cible est complète).
     *
     * @return array<int, string[]>
     */
    public function missing(string $game): array
    {
        if ($game === V::EREBORDLE) {
            return $this->memo[$game] ??= $this->members();
        }
        if (!isset($this->memo[$game])) {
            $key = sprintf('taverne_eligibility_%s_%s', strtolower($game), md5($this->assets->version() . '|' . $this->stamp()));
            $this->memo[$game] = $this->cache->get($key, fn () => match ($game) {
                V::DOFUSDLE, V::AVIS => $this->monsters($game),
                V::FRAGMENT => $this->fragment(),
                V::SORTDLE => $this->spells(),
                V::PANOPLIE => $this->sets(),
                V::ARTISAN => $this->recipes(),
                default => [],
            });
        }

        return $this->memo[$game];
    }

    /** @return int[] les cibles complètes du jeu */
    public function ids(string $game): array
    {
        return array_keys(array_filter($this->missing($game), fn (array $r) => $r === []));
    }

    public function accepts(string $game, int $id): bool
    {
        return ($this->missing($game)[$id] ?? null) === [];
    }

    /**
     * Le décompte du journal : par jeu, les cibles écartées et leurs raisons (une cible peut en
     * avoir plusieurs).
     *
     * @return array<string, array{total: int, excluded: int, reasons: array<string, int>}>
     */
    public function report(): array
    {
        $report = [];
        foreach (self::GAMES as $game) {
            $missing = $this->byName($game, $this->missing($game));
            $reasons = [];
            $excluded = 0;
            foreach ($missing as $r) {
                if ($r !== []) {
                    ++$excluded;
                    foreach ($r as $reason) {
                        $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
                    }
                }
            }
            arsort($reasons);
            $report[$game] = ['total' => count($missing), 'excluded' => $excluded, 'reasons' => $reasons];
        }

        return $report;
    }

    /**
     * Les monstres comptent par nom, comme au tirage : un nom est en jeu si l'un de ses monstres
     * est complet ; sinon il garde les raisons du premier.
     *
     * @param array<int, string[]> $missing
     *
     * @return array<int|string, string[]>
     */
    private function byName(string $game, array $missing): array
    {
        if (!in_array($game, [V::DOFUSDLE, V::AVIS, V::FRAGMENT], true)) {
            return $missing;
        }
        $names = $this->db->fetchAllKeyValue('SELECT id, lower(name) FROM dofus_monster WHERE is_active AND is_visible');
        $out = [];
        foreach ($missing as $id => $r) {
            $key = $id < 0 ? 'classe ' . $id : 'monstre ' . ($names[$id] ?? $id);
            if (!isset($out[$key]) || $r === []) {
                $out[$key] = $r;
            }
        }

        return $out;
    }

    /**
     * Un tableau PostgreSQL d'ids pour une seule valeur de requête (`id = ANY(CAST(? AS int[]))`).
     *
     * @param int[] $ids
     */
    public static function sqlArray(array $ids): string
    {
        return '{' . implode(',', array_map('intval', $ids)) . '}';
    }

    /** Oublie les tables gardées le temps de la requête (une fiche vient de changer). */
    public function forget(): void
    {
        $this->memo = [];
        $this->stamp = null;
    }

    /**
     * Erebordle : principal non archivé, classe connue, rang, mois d'arrivée, recruteur. Le métier
     * n'est pas requis (décision du 15 décembre : un membre sans métier en a « aucun »), et zéro
     * mule est une valeur valable.
     *
     * @return array<int, string[]>
     */
    private function members(): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative('SELECT id, pseudo, class, rank_id, recruited_at, recruiter_id FROM characters WHERE is_archived = false ORDER BY id') as $c) {
            $r = [];
            if (trim((string) $c['pseudo']) === '') {
                $r[] = self::NAME;
            }
            if (!isset(Characters::BREEDS[strtolower(trim((string) $c['class']))])) {
                $r[] = self::CLASS_;
            }
            if ($c['rank_id'] === null) {
                $r[] = self::RANK;
            }
            if ($c['recruited_at'] === null) {
                $r[] = self::ARRIVAL;
            }
            if ($c['recruiter_id'] === null) {
                $r[] = self::RECRUITER;
            }
            $out[(int) $c['id']] = $r;
        }

        return $out;
    }

    /**
     * Dofusdle : nom, image, région, zone, niveau, famille, type. Avis de recherche : image, zone
     * (sous-zone ou région, que l'affiche montre d'emblée), niveau, famille, au moins un butin avec
     * icône. Seulement les monstres actifs et montrés au bestiaire.
     *
     * @return array<int, string[]>
     */
    private function monsters(string $game): array
    {
        $races = array_flip(array_map('intval', $this->db->fetchFirstColumn("SELECT id FROM dofus_monster_race WHERE coalesce(trim(name), '') <> ''")));
        $loot = $game === V::AVIS ? $this->lootIcons() : [];
        $out = [];
        $types = $game === V::AVIS ? V::AVIS_POOL : V::DOFUSDLE_POOLS[V::LEVEL_EXPERT];
        $rows = $this->db->fetchAllAssociative(
            'SELECT id, name, gfx_id, race_id, level_min, type, area_ids, subarea_ids, drops FROM dofus_monster WHERE is_active AND is_visible AND type IN (:types) ORDER BY id',
            ['types' => $types],
            ['types' => ArrayParameterType::STRING],
        );
        foreach ($rows as $m) {
            $areas = json_decode((string) $m['area_ids'], true) ?: [];
            $subareas = json_decode((string) $m['subarea_ids'], true) ?: [];
            $r = $this->monsterBasics($m, $races);
            if ($game === V::DOFUSDLE) {
                if ($areas === []) {
                    $r[] = self::REGION;
                }
                if ($subareas === []) {
                    $r[] = self::ZONE;
                }
                if (trim((string) $m['type']) === '') {
                    $r[] = self::TYPE;
                }
            } else {
                if ($areas === [] && $subareas === []) {
                    $r[] = self::ZONE;
                }
                $drops = array_map('intval', json_decode((string) ($m['drops'] ?? '[]'), true) ?: []);
                if (array_filter($drops, fn (int $id) => isset($loot[$id])) === []) {
                    $r[] = self::LOOT;
                }
            }
            $out[(int) $m['id']] = $r;
        }

        return $out;
    }

    /**
     * Fragment : les classes (illustration, nom, symbole et silhouette du symbole) et les boss
     * (nom, image, famille). La zone n'est utilisée par aucun indice de Fragment : elle n'est pas
     * requise (décision du 15 décembre).
     *
     * @return array<int, string[]>
     */
    private function fragment(): array
    {
        $out = [];
        foreach ($this->db->fetchAllKeyValue('SELECT id, name FROM dofus_breed WHERE is_active ORDER BY id') as $id => $name) {
            $id = (int) $id;
            if (!$this->assets->has(sprintf('images/classes/gods/levelup/LevelUp%d.webp', $id))) {
                continue; // sans illustration, ce n'est pas une cible de Fragment
            }
            $r = [];
            if (trim((string) $name) === '') {
                $r[] = self::NAME;
            }
            if (!$this->assets->has(sprintf('images/classes/symbols/small/symbol_%d.webp', $id)) || !$this->assets->has(sprintf('images/classes/symbols/transparent/logo_%d.webp', $id))) {
                $r[] = self::SYMBOL;
            }
            $out[-$id] = $r;
        }
        $races = array_flip(array_map('intval', $this->db->fetchFirstColumn("SELECT id FROM dofus_monster_race WHERE coalesce(trim(name), '') <> ''")));
        foreach ($this->db->fetchAllAssociative("SELECT id, name, gfx_id, race_id, level_min FROM dofus_monster WHERE is_active AND is_visible AND type = 'BOSS' ORDER BY id") as $m) {
            $out[(int) $m['id']] = array_values(array_diff($this->monsterBasics($m, $races), [self::LEVEL]));
        }

        return $out;
    }

    /** @return string[] nom, image du pack, niveau, famille */
    private function monsterBasics(array $m, array $races): array
    {
        $r = [];
        if (trim((string) $m['name']) === '') {
            $r[] = self::NAME;
        }
        if ($m['gfx_id'] === null || !$this->assets->has(sprintf('images/monsters/%d.webp', $m['gfx_id']))) {
            $r[] = self::IMAGE;
        }
        if ((int) $m['level_min'] <= 0) {
            $r[] = self::LEVEL;
        }
        if ($m['race_id'] === null || !isset($races[(int) $m['race_id']])) {
            $r[] = self::FAMILY;
        }

        return $r;
    }

    /**
     * Sortdle : les sorts de classe (classe active) dont l'icône est dans le pack ; nom et PA
     * requis. « Aucun » élément est une vraie valeur (un sort qui ne frappe pas, décision du
     * 15 décembre).
     *
     * @return array<int, string[]>
     */
    private function spells(): array
    {
        $out = [];
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT s.id, s.name, s.icon_id, s.ap_cost FROM dofus_spell s
            JOIN dofus_breed b ON b.id = s.breed_id AND b.is_active AND coalesce(trim(b.name), '') <> ''
            WHERE s.is_active AND s.icon_id IS NOT NULL
            ORDER BY s.id
            SQL);
        foreach ($rows as $s) {
            if (!$this->assets->has(sprintf('images/spells/sort_%d.webp', $s['icon_id']))) {
                continue; // sans icône, ce n'est pas un sort de Sortdle
            }
            $r = [];
            if (trim((string) $s['name']) === '') {
                $r[] = self::NAME;
            }
            if ($s['ap_cost'] === null) {
                $r[] = self::AP;
            }
            $out[(int) $s['id']] = $r;
        }

        return $out;
    }

    /**
     * Panoplie : les panoplies du tirage (niveau 100 à 200, au moins 4 pièces, sans pièce
     * d'apparat) ; au moins 3 pièces complètes, chacune avec nom, icône du pack et type. Une seule pièce incomplète écarte la
     * panoplie (son emplacement serait faux).
     *
     * @return array<int, string[]>
     */
    private function sets(): array
    {
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT s.id AS set_id, i.id, i.name, i.icon_id, t.name AS type, t.super_type_id
            FROM dofus_item_set s
            JOIN dofus_item i ON i.set_id = s.id AND i.is_active
            LEFT JOIN dofus_item_type t ON t.id = i.type_id
            WHERE s.is_active AND s.level BETWEEN :min AND :max
              AND NOT EXISTS (
                  SELECT 1 FROM dofus_item c JOIN dofus_item_type ct ON ct.id = c.type_id
                  WHERE c.set_id = s.id AND c.is_active AND ct.super_type_id IN (:cosmetic))
            ORDER BY s.id, i.id
            SQL, ['min' => self::PANOPLIE_LEVELS[0], 'max' => self::PANOPLIE_LEVELS[1], 'cosmetic' => self::COSMETIC_SUPER_TYPES], ['cosmetic' => ArrayParameterType::INTEGER]);
        $pieces = [];
        foreach ($rows as $p) {
            $pieces[(int) $p['set_id']][] = $p;
        }
        $out = [];
        foreach ($pieces as $setId => $list) {
            if (count($list) < PanoplieRules::MIN_PIECES) {
                continue; // trop petite pour le tirage, complète ou non
            }
            $complete = 0;
            $bad = false;
            foreach ($list as $p) {
                if ($p['super_type_id'] !== null && in_array((int) $p['super_type_id'], self::COSMETIC_SUPER_TYPES, true)) {
                    continue;
                }
                $ok = trim((string) $p['name']) !== '' && trim((string) $p['type']) !== ''
                    && $p['icon_id'] !== null && $this->assets->has(sprintf('images/items/%d.webp', $p['icon_id']));
                $ok ? ++$complete : $bad = true;
            }
            $r = [];
            if ($bad) {
                $r[] = self::PIECE;
            }
            if ($complete < self::MIN_PIECES) {
                $r[] = self::PIECES;
            }
            $out[$setId] = $r;
        }

        return $out;
    }

    /**
     * Chaîne d'artisan : l'objet fabriqué (nom, icône, métier) et chaque ressource de sa recette
     * (nom, icône). Une ressource incomplète écarte la recette, au lieu d'en disparaître (la
     * recette affichée serait fausse).
     *
     * @return array<int, string[]>
     */
    private function recipes(): array
    {
        $items = [];
        foreach ($this->db->fetchAllAssociative(<<<'SQL'
            SELECT DISTINCT i.id, i.name, i.icon_id FROM dofus_item i
            JOIN (SELECT DISTINCT (e->>'itemId')::int AS id FROM dofus_recipe r, jsonb_array_elements(r.ingredients) e WHERE r.is_active) u ON u.id = i.id
            SQL) as $i) {
            $items[(int) $i['id']] = trim((string) $i['name']) !== '' && $i['icon_id'] !== null && $this->assets->has(sprintf('images/items/%d.webp', $i['icon_id']));
        }
        $out = [];
        $rows = $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT r.result_id, r.ingredients, i.name, i.icon_id, j.name AS job
            FROM dofus_recipe r
            JOIN dofus_item i ON i.id = r.result_id AND i.is_active
            LEFT JOIN dofus_job j ON j.id = r.job_id
            WHERE r.is_active AND r.job_id NOT IN (%s) AND coalesce(i.level, 0) <= %d
            ORDER BY r.result_id
            SQL, implode(', ', self::ARTISAN_EXCLUDED_JOBS), self::ARTISAN_MAX_LEVEL));
        foreach ($rows as $row) {
            $r = [];
            if (trim((string) $row['name']) === '') {
                $r[] = self::NAME;
            }
            if ($row['icon_id'] === null || !$this->assets->has(sprintf('images/items/%d.webp', $row['icon_id']))) {
                $r[] = self::ICON;
            }
            if (trim((string) $row['job']) === '') {
                $r[] = self::JOB;
            }
            foreach (json_decode((string) $row['ingredients'], true) ?: [] as $ing) {
                if (!($items[(int) ($ing['itemId'] ?? 0)] ?? false)) {
                    $r[] = self::INGREDIENT;
                    break;
                }
            }
            $out[(int) $row['result_id']] = $r;
        }

        return $out;
    }

    /** @return array<int, true> les objets actifs dont l'icône est dans le pack */
    private function lootIcons(): array
    {
        $icons = [];
        foreach ($this->db->fetchAllAssociative(<<<'SQL'
            SELECT DISTINCT i.id, i.icon_id FROM dofus_item i
            JOIN (SELECT DISTINCT jsonb_array_elements_text(drops)::int AS id FROM dofus_monster WHERE is_active AND is_visible AND drops <> '[]') d ON d.id = i.id
            WHERE i.is_active AND i.icon_id IS NOT NULL AND coalesce(trim(i.name), '') <> ''
            SQL) as $i) {
            if ($this->assets->has(sprintf('images/items/%d.webp', $i['icon_id']))) {
                $icons[(int) $i['id']] = true;
            }
        }

        return $icons;
    }

    /** Ce qui change avec la synchro du référentiel (et les tests, qui y écrivent à la main). */
    private function stamp(): string
    {
        return $this->stamp ??= (string) $this->db->fetchOne(<<<'SQL'
            SELECT concat_ws('|',
                (SELECT concat(count(*), max(synced_at)) FROM dofus_monster),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_monster_race),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_item),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_item_set),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_item_type),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_recipe),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_spell),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_breed),
                (SELECT concat(count(*), max(synced_at)) FROM dofus_job))
            SQL);
    }
}
