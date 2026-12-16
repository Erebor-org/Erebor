<?php

namespace App\Taverne\Game;

use App\Dofus\DofusAssets;
use App\Taverne\Play\BoardData;
use App\Taverne\Play\GameRules;
use App\Taverne\Play\GuessResult;
use App\Taverne\Play\Norm;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Avis de recherche (spec 10, § 5 ; 10b) : une affiche « Recherché », sans prime (décision du
 * 14 déc. 2026). Elle montre dès « Jouer » la zone et le niveau de la cible ; la famille, un objet
 * de son butin puis sa silhouette s'ouvrent après 4, 8 et 12 essais ratés (Norm). Un essai est un
 * monstre recherché seulement (décision du 16 décembre 2026), donné par son id ou son nom ; il
 * est juste ou non.
 */
final class AvisRules implements GameRules, BoardData
{
    private const ZONES_SHOWN = 3;

    public function __construct(
        private readonly MonsterCatalog $monsters,
        private readonly DofusAssets $assets,
        private readonly Connection $db,
    ) {
    }

    public function game(): string
    {
        return V::AVIS;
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

    public function evaluate(array $puzzle, mixed $value, array $guesses = []): GuessResult
    {
        $id = $this->monsters->resolve($value, V::AVIS_POOL, 'L\'affiche ne recherche que des monstres recherchés.', V::AVIS, $puzzle['answer_ref']);
        $guess = $this->monsters->get($id);
        $answer = $this->monsters->get($puzzle['answer_ref']);

        return new GuessResult(Feedback::fold($guess['name']) === Feedback::fold($answer['name']), [
            'id' => $guess['id'],
            'name' => $guess['name'],
            'image' => $this->assets->monster($guess['gfxId']),
        ], []);
    }

    /** L'affiche : la zone (trois au plus) et le niveau, visibles dès le départ. */
    public function boardData(array $puzzle, array $guesses, bool $finished): array
    {
        $m = $this->monsters->get($puzzle['answer_ref']);
        $zones = $m['subareas'] !== [] ? $m['subareas'] : $m['areas'];

        return [
            'zones' => array_slice($zones, 0, self::ZONES_SHOWN),
            'moreZones' => max(0, count($zones) - self::ZONES_SHOWN),
            'level' => $m['level'],
        ];
    }

    public function hint(array $puzzle, int $n): array
    {
        $m = $this->monsters->get($puzzle['answer_ref']);

        return match ($n) {
            1 => ['kind' => 'family', 'label' => 'Famille', 'value' => $m['race']],
            2 => ['kind' => 'item', 'label' => 'Butin'] + ($this->drop($puzzle, $m) ?? ['value' => null, 'empty' => 'Ce monstre ne laisse aucun objet connu.']),
            default => ['kind' => 'silhouette', 'label' => 'Silhouette'],
        };
    }

    public function answer(array $puzzle): array
    {
        $m = $this->monsters->get($puzzle['answer_ref']);

        return ['id' => $m['id'], 'name' => $m['name'], 'image' => $this->assets->monster($m['gfxId']), 'type' => V::MONSTER_TYPES[$m['type']] ?? $m['type'], 'level' => $m['level']];
    }

    public function silhouetteSource(array $puzzle): ?string
    {
        $gfx = $this->monsters->get($puzzle['answer_ref'])['gfxId'];

        return $gfx !== null ? sprintf('images/monsters/%d.webp', $gfx) : null;
    }

    /**
     * Un objet du butin, le même pour toute l'énigme : parmi ceux qui ont une icône dans le pack,
     * choisi par l'énigme (jour et cible).
     *
     * @return array{value: string, image: string}|null
     */
    private function drop(array $puzzle, array $m): ?array
    {
        if ($m['drops'] === []) {
            return null;
        }
        $items = $this->db->fetchAllAssociative(
            'SELECT id, name, icon_id FROM dofus_item WHERE id IN (:ids) AND is_active AND icon_id IS NOT NULL ORDER BY id',
            ['ids' => $m['drops']],
            ['ids' => ArrayParameterType::INTEGER],
        );
        $items = array_values(array_filter($items, fn (array $i) => $this->assets->has(sprintf('images/items/%d.webp', $i['icon_id']))));
        if ($items === []) {
            return null;
        }
        $item = $items[crc32($puzzle['day'] . '|' . $puzzle['answer_ref']) % count($items)];

        return ['value' => (string) $item['name'], 'image' => $this->assets->path(sprintf('images/items/%d.webp', $item['icon_id']))];
    }
}
