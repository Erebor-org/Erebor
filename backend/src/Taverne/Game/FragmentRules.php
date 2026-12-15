<?php

namespace App\Taverne\Game;

use App\Dofus\DofusAssets;
use App\Taverne\Play\BoardImage;
use App\Taverne\Play\GameRules;
use App\Taverne\Play\GuessResult;
use App\Taverne\Play\Norm;
use App\Taverne\Draw\Eligibility;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\Connection;

/**
 * Fragment (spec 10, § 5 ; 10b) : un morceau d'image, qui s'élargit à chaque essai raté. La cible
 * est un boss de donjon (son image du jeu) ou une classe (l'illustration de son dieu,
 * `classes/gods/levelup`). Un essai est un boss ou une classe, juste ou non.
 *
 * Une classe est notée par l'opposé de son id (`answer_ref` -8 : Iop), pour tenir avec les
 * monstres dans un seul vivier. Indices (Norm, après 4, 8 et 12 essais ratés) : famille (« classe
 * jouable » pour une classe), première lettre, silhouette (celle du symbole pour une classe). Les
 * libellés sont les mêmes pour les deux : ils ne disent pas d'avance si c'est un boss ou une classe.
 */
final class FragmentRules implements GameRules, BoardImage
{
    /** La part de l'image montrée au départ : les images de monstres sont petites, les illustrations grandes. */
    public const START_MONSTER = 0.3;
    public const START_CLASS = 0.1;

    /** @var array<int, string>|null */
    private ?array $breeds = null;

    public function __construct(
        private readonly MonsterCatalog $monsters,
        private readonly DofusAssets $assets,
        private readonly Connection $db,
        private readonly Eligibility $eligibility,
    ) {
    }

    public function game(): string
    {
        return V::FRAGMENT;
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

    /** L'illustration d'une classe dans le pack. */
    public static function classArt(int $breedId): string
    {
        return sprintf('images/classes/gods/levelup/LevelUp%d.webp', $breedId);
    }

    /** @return array<int, string> les classes qui ont une illustration, par id */
    public function breeds(): array
    {
        if ($this->breeds === null) {
            $this->breeds = [];
            foreach ($this->db->fetchAllKeyValue('SELECT id, name FROM dofus_breed WHERE is_active ORDER BY id') as $id => $name) {
                if ($this->assets->has(self::classArt((int) $id))) {
                    $this->breeds[(int) $id] = (string) $name;
                }
            }
        }

        return $this->breeds;
    }

    /**
     * Les classes en jeu : avec leur illustration, et complètes (spec 10.1, § 1).
     *
     * @return array<int, string>
     */
    public function playableBreeds(): array
    {
        return array_filter($this->breeds(), fn (int $id) => $this->eligibility->accepts(V::FRAGMENT, -$id), ARRAY_FILTER_USE_KEY);
    }

    /**
     * L'essai ramené à une cible : -id d'une classe, ou id d'un boss. Une cible incomplète répond
     * comme un nom inconnu, sauf la réponse de l'énigme en cours ($answer).
     */
    public function resolve(mixed $value, ?int $answer = null): int
    {
        $breeds = $this->playableBreeds();
        if ($answer !== null && $answer < 0 && isset($this->breeds()[-$answer])) {
            $breeds[-$answer] = $this->breeds()[-$answer];
        }
        if (is_int($value) || (is_string($value) && preg_match('/^-\d+$/', $value))) {
            if ((int) $value < 0) {
                return isset($breeds[-(int) $value]) ? (int) $value : throw TaverneError::invalid('Cette classe n\'existe pas.');
            }
        }
        if (is_string($value)) {
            foreach ($breeds as $id => $name) {
                if (Feedback::fold($name) === Feedback::fold($value)) {
                    return -$id;
                }
            }
        }

        return $this->monsters->resolve($value, V::FRAGMENT_MONSTERS, 'Fragment ne montre que des boss de donjon et des classes.', V::FRAGMENT, $answer !== null && $answer > 0 ? $answer : null);
    }

    public function evaluate(array $puzzle, mixed $value, array $guesses = []): GuessResult
    {
        $id = $this->resolve($value, $puzzle['answer_ref']);
        $target = $this->target($id);

        return new GuessResult($id === $puzzle['answer_ref'], ['id' => $id, 'name' => $target['name'], 'image' => $target['image']], []);
    }

    public function hint(array $puzzle, int $n): array
    {
        $id = $puzzle['answer_ref'];
        $target = $this->target($id);

        return match ($n) {
            1 => ['kind' => 'family', 'label' => 'Famille', 'value' => $id < 0 ? 'Classe jouable (l\'illustration de son dieu)' : $this->monsters->get($id)['race']],
            2 => ['kind' => 'letter', 'label' => 'Première lettre', 'value' => Feedback::firstLetter($target['name'])],
            // Mode libre Expert : la silhouette est déjà le plateau ; le dernier indice dit la longueur du nom.
            default => self::expert($puzzle)
                ? ['kind' => 'length', 'label' => 'Longueur du nom', 'value' => sprintf('%d lettres', mb_strlen(preg_replace('/[^\p{L}]/u', '', $target['name'])))]
                : ['kind' => 'silhouette', 'label' => 'Silhouette'],
        };
    }

    public function answer(array $puzzle): array
    {
        $id = $puzzle['answer_ref'];
        $target = $this->target($id);
        if ($id < 0) {
            return ['id' => $id, 'name' => $target['name'], 'image' => $target['image'], 'type' => 'Classe', 'level' => null];
        }
        $m = $this->monsters->get($id);

        return ['id' => $id, 'name' => $m['name'], 'image' => $target['image'], 'type' => V::MONSTER_TYPES[$m['type']] ?? $m['type'], 'level' => $m['level']];
    }

    public function silhouetteSource(array $puzzle): ?string
    {
        $id = $puzzle['answer_ref'];
        if ($id < 0) {
            return sprintf('images/classes/symbols/transparent/logo_%d.webp', -$id);
        }
        $gfx = $this->monsters->get($id)['gfxId'];

        return $gfx !== null ? sprintf('images/monsters/%d.webp', $gfx) : null;
    }

    /**
     * Le cadre : il part d'un point opaque tiré pour l'énigme et s'élargit à chaque essai raté,
     * jusqu'à l'image entière à la fin de la partie.
     */
    public function boardImage(array $puzzle, array $guesses, bool $finished): ?array
    {
        $id = $puzzle['answer_ref'];
        if (self::expert($puzzle)) {
            // Mode libre Expert : la silhouette seule, entière, qui ne change pas.
            $source = $this->silhouetteSource($puzzle);

            return $source !== null ? ['path' => $source, 'effect' => 'silhouette', 'params' => []] : null;
        }
        if ($id < 0) {
            $path = self::classArt(-$id);
            $start = self::START_CLASS;
        } else {
            $gfx = $this->monsters->get($id)['gfxId'];
            if ($gfx === null) {
                return null;
            }
            $path = sprintf('images/monsters/%d.webp', $gfx);
            $start = self::START_MONSTER;
        }
        $misses = min(Norm::MAX_MISSES, GuessResult::misses($guesses));
        $size = $finished ? 1.0 : round($start + (1 - $start) * $misses / Norm::MAX_MISSES, 3);

        return ['path' => $path, 'effect' => 'crop', 'params' => ['seed' => crc32($puzzle['game'] . '|' . $puzzle['day'] . '|' . $id), 'size' => $size]];
    }

    /** Le mode libre Expert : la silhouette seule. */
    private static function expert(array $puzzle): bool
    {
        return ($puzzle['free'] ?? false) && $puzzle['level'] === V::LEVEL_EXPERT;
    }

    /** @return array{name: string, image: ?string} */
    private function target(int $id): array
    {
        if ($id < 0) {
            $name = $this->breeds()[-$id] ?? throw TaverneError::notFound('Classe introuvable.');

            return ['name' => $name, 'image' => $this->assets->path(sprintf('images/classes/symbols/small/symbol_%d.webp', -$id))];
        }
        $m = $this->monsters->get($id);

        return ['name' => $m['name'], 'image' => $this->assets->monster($m['gfxId'])];
    }
}
