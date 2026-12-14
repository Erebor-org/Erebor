<?php

namespace App\Tests\Taverne;

use App\Entity\Ranks;
use App\Entity\User;
use App\Taverne\Draw\DofusdlePool;
use App\Taverne\Draw\ErebordlePool;
use App\Taverne\Draw\PuzzleDrawer;
use App\Taverne\ParisDay;
use App\Taverne\Play\GameRules;
use App\Taverne\Play\GuessResult;
use App\Taverne\Play\PlayService;
use App\Taverne\Renown\RenownLedger;
use App\Taverne\Reward\RewardCatalogWriter;
use App\Taverne\Reward\RewardService;
use App\Taverne\Scoring;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Base des tests des règles de la Taverne (spec 10, § 12) : horloge pilotable (lundi
 * 14 décembre 2026, 11 h à Paris), un petit bestiaire, le catalogue des récompenses, des membres
 * actifs, et des règles de jeu factices (l'essai « juste » est la bonne réponse) en attendant
 * celles de Dofusdle et d'Erebordle (étape 3).
 */
abstract class TaverneTestCase extends DatabaseTestCase
{
    use ClockSensitiveTrait;

    protected const NOW = '2026-12-14 10:00:00 UTC';

    protected Connection $db;
    protected Ranks $rank;

    protected function setUp(): void
    {
        parent::setUp();
        static::mockTime(self::NOW);
        $this->db = $this->em->getConnection();
        $this->rank = $this->makeRank('Néophyte', 1);
        $this->em->flush();
        static::getContainer()->get(RewardCatalogWriter::class)->write();
    }

    protected function moveClockTo(string $utc): void
    {
        static::mockTime($utc . ' UTC');
    }

    /** Un membre actif : un compte relié à son principal non archivé. */
    protected function member(string $pseudo, string $recruitedAt = '-30 days'): User
    {
        $character = $this->makeCharacter($pseudo, $this->rank, $recruitedAt);
        $this->em->flush();
        $user = $this->makeUser(strtolower($pseudo), ['ROLE_USER'], $character);
        $this->em->flush();

        return $user;
    }

    /** Un monstre du bestiaire (tirable par défaut). */
    protected function monster(int $id, string $name, string $type, bool $visible = true, bool $active = true): void
    {
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO dofus_monster (id, name, gfx_id, race_id, super_race_id, level_min, level_max, type, area_ids, subarea_ids, dungeon_id, drops, is_visible, is_active, synced_at)
            VALUES (?, ?, ?, 1, 1, 10, 20, ?, '[]', '[]', NULL, '[]', CAST(? AS boolean), CAST(? AS boolean), now())
            SQL, [$id, $name, $id, $type, $visible ? 'true' : 'false', $active ? 'true' : 'false']);
    }

    protected function paris(): ParisDay
    {
        return static::getContainer()->get(ParisDay::class);
    }

    protected function drawer(?\Random\Randomizer $random = null): PuzzleDrawer
    {
        return new PuzzleDrawer($this->db, $this->paris(), [new DofusdlePool($this->db, 120), new ErebordlePool($this->db, 30)], $random);
    }

    /** Le service des parties, avec les règles factices de Dofusdle et d'Erebordle. */
    protected function plays(): PlayService
    {
        $container = static::getContainer();
        $rules = [self::fakeRules(V::DOFUSDLE), self::fakeRules(V::EREBORDLE)];

        return new PlayService($this->db, $this->paris(), $this->drawer(), $container->get(Scoring::class), $container->get(RenownLedger::class), $container->get(RewardService::class), $rules);
    }

    /** Des règles factices : « juste » gagne, « faux » perd un essai, autre chose est refusé. 10 essais, 3 indices. */
    protected static function fakeRules(string $game): GameRules
    {
        return new class ($game) implements GameRules {
            public function __construct(private readonly string $game)
            {
            }

            public function game(): string
            {
                return $this->game;
            }

            public function maxGuesses(string $level): int
            {
                return 10;
            }

            public function hintCount(): int
            {
                return 3;
            }

            public function evaluate(array $puzzle, mixed $value): GuessResult
            {
                if (!in_array($value, ['juste', 'faux'], true)) {
                    throw TaverneError::invalid('Inconnu.');
                }

                return new GuessResult($value === 'juste', ['name' => $value], ['col' => $value === 'juste' ? 'vert' : 'rouge']);
            }

            public function hint(array $puzzle, int $n): array
            {
                return ['n' => $n];
            }
        };
    }

    /** Une partie du jour déjà finie, écrite directement (pour les règles des récompenses). */
    protected function finishedPlay(User $user, string $day, string $game = V::DOFUSDLE, string $level = V::LEVEL_NORMAL, string $status = V::STATUS_WON, int $guesses = 2, int $hints = 0, int $score = 45): int
    {
        $puzzleId = $this->db->fetchOne('SELECT id FROM taverne_puzzle WHERE game = ? AND level = ? AND day = ?', [$game, $level, $day]);
        if ($puzzleId === false) {
            $puzzleId = $this->db->fetchOne(
                "INSERT INTO taverne_puzzle (game, level, day, answer_ref, data, x2, created_at) VALUES (?, ?, ?, 1, '{}', false, now()) RETURNING id",
                [$game, $level, $day],
            );
        }
        $list = json_encode(array_fill(0, $guesses, ['guess' => ['name' => 'x'], 'feedback' => [], 'correct' => false]));

        return (int) $this->db->fetchOne(<<<'SQL'
            INSERT INTO taverne_play (user_id, puzzle_id, game, mode, difficulty, status, guesses, hints_used, score, state, started_at, finished_at, duration_ms)
            VALUES (?, ?, ?, 'DAILY', ?, ?, CAST(? AS jsonb), ?, ?, '{}', ?, ?, 1000) RETURNING id
            SQL, [$user->getId(), $puzzleId, $game, $level, $status, $list, $hints, $score, $day . ' 12:00:00+01', $day . ' 12:00:01+01']);
    }

    protected function rewardsOf(User $user): array
    {
        return $this->db->fetchFirstColumn('SELECT reward_code FROM member_reward WHERE user_id = ? ORDER BY reward_code', [$user->getId()]);
    }

    protected function countSql(string $sql, array $params = []): int
    {
        return (int) $this->db->fetchOne($sql, $params);
    }
}
