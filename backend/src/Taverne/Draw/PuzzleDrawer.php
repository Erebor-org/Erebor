<?php

namespace App\Taverne\Draw;

use App\Taverne\ParisDay;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Le tirage des énigmes du jour (spec 10, § 4) : une par jeu et par niveau (deux pour Dofusdle),
 * et le jeu « Renommée ×2 », tiré parmi les jeux disponibles sans reprendre celui de la veille.
 *
 * Idempotent (unique jeu, niveau, jour) : on peut le relancer, il ne complète que ce qui manque
 * et garde le ×2 déjà tiré. Une cible ne revient pas dans la fenêtre de son vivier ; si le vivier
 * est trop petit, on reprend la plus anciennement tirée.
 */
final class PuzzleDrawer
{
    /** @var array<string, TargetPool> */
    private array $pools = [];

    private \Random\Randomizer $random;

    /** @param iterable<TargetPool> $pools */
    public function __construct(
        private readonly Connection $db,
        private readonly ParisDay $paris,
        #[AutowireIterator('app.taverne.pool')] iterable $pools,
        ?\Random\Randomizer $random = null,
    ) {
        foreach ($pools as $pool) {
            $this->pools[$pool->game()] = $pool;
        }
        $this->random = $random ?? new \Random\Randomizer();
    }

    /** @return string[] les jeux qui ont un vivier (les jeux de la 10a) */
    public function games(): array
    {
        return array_values(array_filter(V::DAILY_GAMES, fn (string $g) => isset($this->pools[$g])));
    }

    /**
     * Tire ce qui manque pour un jour.
     *
     * @return array<array{game: string, level: string}> les énigmes créées
     */
    public function drawDay(\DateTimeInterface $day): array
    {
        $d = ParisDay::format($day);
        $existing = [];
        $x2 = null;
        foreach ($this->db->fetchAllAssociative('SELECT game, level, x2 FROM taverne_puzzle WHERE day = ?', [$d]) as $row) {
            $existing[$row['game'] . '/' . $row['level']] = true;
            if ($row['x2']) {
                $x2 = $row['game'];
            }
        }
        $games = $this->games();
        $x2 ??= $this->drawX2($day, $games);

        $created = [];
        foreach ($games as $game) {
            foreach (V::DAILY_LEVELS[$game] ?? [V::LEVEL_NORMAL] as $level) {
                if (isset($existing[$game . '/' . $level])) {
                    continue;
                }
                $target = $this->drawTarget($this->pools[$game], $level, $day);
                if ($target === null) {
                    continue;
                }
                $inserted = $this->db->executeStatement(<<<'SQL'
                    INSERT INTO taverne_puzzle (game, level, day, answer_ref, data, x2, created_at)
                    VALUES (?, ?, ?, ?, CAST(? AS jsonb), CAST(? AS boolean), ?)
                    ON CONFLICT (game, level, day) DO NOTHING
                    SQL, [$game, $level, $d, $target, '{}', $game === $x2 ? 'true' : 'false', $this->paris->now()->format(DATE_ATOM)]);
                if ($inserted === 1) {
                    $created[] = ['game' => $game, 'level' => $level];
                }
            }
        }

        return $created;
    }

    /** Le jeu ×2 : au hasard parmi les jeux disponibles, jamais celui de la veille (s'il y a le choix). */
    private function drawX2(\DateTimeInterface $day, array $games): ?string
    {
        if ($games === []) {
            return null;
        }
        $yesterday = $this->db->fetchOne(
            'SELECT game FROM taverne_puzzle WHERE day = ? AND x2 LIMIT 1',
            [ParisDay::format(ParisDay::dayOf($day)->modify('-1 day'))],
        );
        $choices = count($games) > 1 ? array_values(array_diff($games, [$yesterday])) : $games;

        return $choices[$this->random->getInt(0, count($choices) - 1)];
    }

    /**
     * Réinitialise l'énigme du jour d'un jeu et d'un niveau (le Meneur, décision du 15 décembre
     * 2026) : une nouvelle cible, jamais l'actuelle ni une cible déjà retirée ce jour-là, et les
     * parties de l'ancienne effacées pour que chacun rejoue. La Renommée déjà gagnée reste acquise
     * (le registre n'est jamais modifié). L'énigme garde son id et son ×2 ; ses données notent
     * l'heure et l'auteur de la réinitialisation (le bandeau du jeu).
     *
     * @return int le nombre de parties effacées
     *
     * @throws TaverneError pas d'énigme ce jour-là, ou aucune autre cible possible
     */
    public function redraw(string $game, string $level, \DateTimeInterface $day, int $byUserId): int
    {
        $pool = $this->pools[$game] ?? throw TaverneError::unknownGame();

        return $this->db->transactional(function () use ($pool, $game, $level, $day, $byUserId) {
            $row = $this->db->fetchAssociative(
                'SELECT id, answer_ref, data FROM taverne_puzzle WHERE game = ? AND level = ? AND day = ? FOR UPDATE',
                [$game, $level, ParisDay::format($day)],
            ) ?: throw TaverneError::notFound('Pas encore d\'énigme du jour pour ce jeu.');
            $data = json_decode((string) $row['data'], true) ?: [];
            $retired = array_values(array_unique([...array_map('intval', $data['retired'] ?? []), (int) $row['answer_ref']]));
            $target = $this->drawTarget($pool, $level, $day, $retired)
                ?? throw TaverneError::invalid('Aucune autre cible possible pour ce jeu.');

            $erased = $this->db->executeStatement('DELETE FROM taverne_play WHERE puzzle_id = ?', [(int) $row['id']]);
            $data['retired'] = $retired;
            $data['resetAt'] = $this->paris->now()->format(DATE_ATOM);
            $data['resetBy'] = $byUserId;
            $this->db->executeStatement(
                'UPDATE taverne_puzzle SET answer_ref = ?, data = CAST(? AS jsonb) WHERE id = ?',
                [$target, json_encode($data), (int) $row['id']],
            );

            return $erased;
        });
    }

    /** @param int[] $exclude des cibles à ne pas tirer (les cibles retirées par une réinitialisation) */
    private function drawTarget(TargetPool $pool, string $level, \DateTimeInterface $day, array $exclude = []): ?int
    {
        $candidates = array_values(array_diff($pool->candidates($level), $exclude));
        if ($candidates === []) {
            return null;
        }
        // Dernier tirage de chaque cible de ce jeu et de ce niveau (avant ce jour).
        $last = array_map('strval', $this->db->fetchAllKeyValue(<<<'SQL'
            SELECT answer_ref, max(day) FROM taverne_puzzle
            WHERE game = :game AND level = :level AND day < :day AND answer_ref IN (:ids)
            GROUP BY answer_ref
            SQL, ['game' => $pool->game(), 'level' => $level, 'day' => ParisDay::format($day), 'ids' => $candidates], ['ids' => ArrayParameterType::INTEGER]));

        $pick = [];
        if ($pool->preferNeverDrawn()) {
            $pick = array_values(array_filter($candidates, fn (int $id) => !isset($last[$id])));
        }
        if ($pick === []) {
            $limit = ParisDay::format(ParisDay::dayOf($day)->modify(sprintf('-%d days', $pool->noRepeatDays())));
            $pick = array_values(array_filter($candidates, fn (int $id) => !isset($last[$id]) || $last[$id] <= $limit));
        }
        if ($pick === []) {
            // Vivier plus petit que la fenêtre : la cible tirée il y a le plus longtemps.
            asort($last);
            $pick = [(int) array_key_first($last)];
        }

        return $pick[$this->random->getInt(0, count($pick) - 1)];
    }
}
