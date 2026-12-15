<?php

namespace App\Taverne\Game;

use App\Dofus\DofusAssets;
use App\Taverne\Play\BoardData;
use App\Taverne\Play\BoardImage;
use App\Taverne\Play\BonusRound;
use App\Taverne\Play\GameRules;
use App\Taverne\Play\GuessResult;
use App\Taverne\Play\Norm;
use App\Taverne\Draw\Eligibility;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\Connection;

/**
 * Sortdle (spec 10, § 5 ; 10b) : l'icône d'un sort de classe, floue au départ.
 *
 * - Étape 1, la classe : un essai est une classe (la grille des portraits). Chaque classe ratée
 *   compte comme essai raté et précise l'icône (flou fait par le serveur, servi par jeton).
 * - Étape 2, le bonus : la classe trouvée, la partie est acquise (BonusRound) et l'icône devient
 *   nette. Nommer le sort parmi ceux de la classe, en 3 essais au plus, rapporte +10 sans dépasser
 *   le maximum. Ces essais ne sont jamais ratés ; le troisième manqué termine la partie, gagnée.
 *
 * Indices (Norm, après 4, 8 et 12 essais ratés) : les éléments du sort, son coût en PA, la
 * première lettre de son nom. Un essai garde son étape (`step`) et dit s'il est juste (`right`) :
 * `correct` ne dit que la fin de la partie.
 */
final class SortdleRules implements GameRules, BoardImage, BoardData, BonusRound
{
    public const BONUS = 10;
    public const BONUS_TRIES = 3;
    /** Sortdle Facile (mode libre, étape 6) : les 11 premiers sorts de chaque classe. */
    public const EASY_ORDER = 11;

    public const STEP_CLASS = 'class';
    public const STEP_SPELL = 'spell';

    /** @var array<int, string>|null */
    private ?array $breeds = null;
    /** @var array<int, array{id: int, name: string, iconId: int, breedId: int, ap: ?int, order: ?int, elements: string[]}>|null */
    private ?array $spells = null;

    public function __construct(
        private readonly DofusAssets $assets,
        private readonly Connection $db,
        private readonly Eligibility $eligibility,
    ) {
    }

    public function game(): string
    {
        return V::SORTDLE;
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
        return sprintf('images/spells/sort_%d.webp', $iconId);
    }

    public static function head(int $breedId): string
    {
        return sprintf('images/classes/heads/small/Head_%d.webp', $breedId * 10);
    }

    /** @return array<int, string> les classes jouables, par id */
    public function breeds(): array
    {
        if ($this->breeds === null) {
            $this->breeds = [];
            foreach ($this->db->fetchAllKeyValue('SELECT id, name FROM dofus_breed WHERE is_active ORDER BY id') as $id => $name) {
                $this->breeds[(int) $id] = (string) $name;
            }
        }

        return $this->breeds;
    }

    /**
     * Les sorts de classe dont l'icône est dans le pack (le vivier), par id.
     *
     * @return array<int, array{id: int, name: string, iconId: int, breedId: int, ap: ?int, order: ?int, elements: string[]}>
     */
    public function spells(): array
    {
        if ($this->spells === null) {
            $this->spells = [];
            $rows = $this->db->fetchAllAssociative(<<<'SQL'
                SELECT s.id, s.name, s.icon_id, s.breed_id, s.ap_cost, s.spell_order, s.elements
                FROM dofus_spell s JOIN dofus_breed b ON b.id = s.breed_id AND b.is_active
                WHERE s.is_active AND s.icon_id IS NOT NULL
                ORDER BY s.breed_id, s.spell_order, s.id
                SQL);
            foreach ($rows as $r) {
                if (!$this->assets->has(self::icon((int) $r['icon_id']))) {
                    continue;
                }
                $this->spells[(int) $r['id']] = [
                    'id' => (int) $r['id'],
                    'name' => (string) $r['name'],
                    'iconId' => (int) $r['icon_id'],
                    'breedId' => (int) $r['breed_id'],
                    'ap' => $r['ap_cost'] !== null ? (int) $r['ap_cost'] : null,
                    'order' => $r['spell_order'] !== null ? (int) $r['spell_order'] : null,
                    'elements' => json_decode((string) ($r['elements'] ?? '[]'), true) ?: [],
                ];
            }
        }

        return $this->spells;
    }

    /**
     * Les sorts en jeu : complets (spec 10.1, § 1 : nom et PA ; « aucun » élément est valable),
     * plus la réponse de l'énigme en cours ($keep), qui reste jouable.
     *
     * @return array<int, array{id: int, name: string, iconId: int, breedId: int, ap: ?int, order: ?int, elements: string[]}>
     */
    public function playable(?int $keep = null): array
    {
        return array_filter($this->spells(), fn (int $id) => $id === $keep || $this->eligibility->accepts(V::SORTDLE, $id), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Le vivier : tous les sorts de classe, ou les premiers de chaque classe (Facile).
     *
     * @return int[]
     */
    public function pool(?int $maxOrder = null): array
    {
        $ids = [];
        foreach ($this->playable() as $id => $s) {
            if ($maxOrder === null || ($s['order'] !== null && $s['order'] <= $maxOrder)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public function evaluate(array $puzzle, mixed $value, array $guesses = []): GuessResult
    {
        $spell = $this->spell($puzzle['answer_ref']);
        if (!self::classFound($guesses)) {
            $breedId = $this->resolveClass($value);
            $right = $breedId === $spell['breedId'];
            $guess = ['id' => $breedId, 'name' => $this->breeds()[$breedId], 'image' => $this->assets->path(self::head($breedId)), 'step' => self::STEP_CLASS, 'right' => $right];

            // La classe trouvée n'achève pas la partie : la manche bonus commence (en mode libre,
            // la classe suffit : énigme suivante).
            if ($right && ($puzzle['free'] ?? false)) {
                return new GuessResult(true, $guess, []);
            }

            return new GuessResult(false, $guess, [], miss: !$right);
        }

        $id = $this->resolveSpell($value, $spell['breedId'], $spell['id']);
        $right = $id === $spell['id'];
        $guess = ['id' => $id, 'name' => $this->spells()[$id]['name'], 'step' => self::STEP_SPELL, 'right' => $right];
        $last = self::spellTries($guesses) + 1 >= self::BONUS_TRIES;

        return new GuessResult($right || $last, $guess, [], miss: false, bonus: $right ? self::BONUS : 0);
    }

    public function hint(array $puzzle, int $n): array
    {
        $spell = $this->spell($puzzle['answer_ref']);

        return match ($n) {
            1 => ['kind' => 'element', 'label' => 'Élément', 'value' => $spell['elements'] !== [] ? implode(', ', $spell['elements']) : 'Aucun : le sort ne frappe pas'],
            2 => ['kind' => 'ap', 'label' => 'Coût en PA', 'value' => $spell['ap'] !== null ? sprintf('%d PA', $spell['ap']) : 'Inconnu'],
            default => ['kind' => 'letter', 'label' => 'Première lettre', 'value' => Feedback::firstLetter($spell['name'])],
        };
    }

    public function answer(array $puzzle): array
    {
        $spell = $this->spell($puzzle['answer_ref']);

        return [
            'id' => $spell['id'],
            'name' => $spell['name'],
            'image' => $this->assets->path(self::icon($spell['iconId'])),
            'breedId' => $spell['breedId'],
            'class' => $this->breeds()[$spell['breedId']] ?? null,
            'ap' => $spell['ap'],
            'elements' => $spell['elements'],
        ];
    }

    public function silhouetteSource(array $puzzle): ?string
    {
        return null;
    }

    /**
     * L'icône : floue, plus nette à chaque classe ratée ; nette dès la classe trouvée. En mode
     * libre Expert : déformée, sans jamais se préciser.
     */
    public function boardImage(array $puzzle, array $guesses, bool $finished): ?array
    {
        $spell = $this->spell($puzzle['answer_ref']);
        if (($puzzle['free'] ?? false) && $puzzle['level'] === V::DIFF_EXPERT) {
            return ['path' => self::icon($spell['iconId']), 'effect' => 'distort', 'params' => ['seed' => crc32('sortdle|' . $spell['id'])]];
        }
        $clear = $finished || self::classFound($guesses);
        $step = $clear ? Norm::MAX_MISSES : min(Norm::MAX_MISSES - 1, GuessResult::misses($guesses));

        return ['path' => self::icon($spell['iconId']), 'effect' => 'blur', 'params' => ['step' => $step, 'steps' => Norm::MAX_MISSES]];
    }

    /**
     * Le plateau : l'étape, les classes à choisir, puis (classe trouvée) les noms des sorts de la
     * classe, sans leurs icônes, et les essais bonus restants.
     */
    public function boardData(array $puzzle, array $guesses, bool $finished): array
    {
        $classes = [];
        foreach ($this->breeds() as $id => $name) {
            $classes[] = ['id' => $id, 'name' => $name, 'image' => $this->assets->path(self::head($id))];
        }
        $data = ['step' => self::classFound($guesses) ? self::STEP_SPELL : self::STEP_CLASS, 'classes' => $classes, 'bonus' => self::BONUS, 'bonusTries' => self::BONUS_TRIES];
        if ($data['step'] === self::STEP_SPELL) {
            $breedId = $this->spell($puzzle['answer_ref'])['breedId'];
            $names = [];
            foreach ($this->playable($puzzle['answer_ref']) as $s) {
                if ($s['breedId'] === $breedId) {
                    $names[] = ['id' => $s['id'], 'name' => $s['name']];
                }
            }
            usort($names, fn (array $a, array $b) => strcmp(Feedback::fold($a['name']), Feedback::fold($b['name'])));
            $data['spells'] = $names;
            $data['bonusLeft'] = max(0, self::BONUS_TRIES - self::spellTries($guesses));
        }

        return $data;
    }

    public function settled(array $puzzle, array $guesses): bool
    {
        return self::classFound($guesses);
    }

    public static function classFound(array $guesses): bool
    {
        foreach ($guesses as $g) {
            if (($g['guess']['step'] ?? null) === self::STEP_CLASS && ($g['guess']['right'] ?? false)) {
                return true;
            }
        }

        return false;
    }

    private static function spellTries(array $guesses): int
    {
        return count(array_filter($guesses, fn (array $g) => ($g['guess']['step'] ?? null) === self::STEP_SPELL));
    }

    /** @return array{id: int, name: string, iconId: int, breedId: int, ap: ?int, order: ?int, elements: string[]} */
    private function spell(int $id): array
    {
        return $this->spells()[$id] ?? throw TaverneError::notFound('Sort introuvable.');
    }

    private function resolveClass(mixed $value): int
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return isset($this->breeds()[(int) $value]) ? (int) $value : throw TaverneError::invalid('Cette classe n\'existe pas.');
        }
        if (is_string($value)) {
            foreach ($this->breeds() as $id => $name) {
                if (Feedback::fold($name) === Feedback::fold($value)) {
                    return $id;
                }
            }
        }

        throw TaverneError::invalid('Choisis une classe.');
    }

    private function resolveSpell(mixed $value, int $breedId, int $answer): int
    {
        $class = $this->breeds()[$breedId] ?? '';
        $spells = $this->playable($answer);
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $s = $spells[(int) $value] ?? null;

            return $s !== null && $s['breedId'] === $breedId ? $s['id'] : throw TaverneError::invalid(sprintf('Ce n\'est pas un sort de %s.', $class));
        }
        if (is_string($value)) {
            foreach ($spells as $id => $s) {
                if ($s['breedId'] === $breedId && Feedback::fold($s['name']) === Feedback::fold($value)) {
                    return $id;
                }
            }
        }

        throw TaverneError::invalid(sprintf('Ce n\'est pas un sort de %s.', $class));
    }
}
