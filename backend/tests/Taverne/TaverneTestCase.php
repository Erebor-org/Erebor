<?php

namespace App\Tests\Taverne;

use App\Entity\Characters;
use App\Entity\Ranks;
use App\Entity\User;
use App\Taverne\Draw\DofusdlePool;
use App\Taverne\Draw\Eligibility;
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
    /** Le recruteur des membres de test (archivé : il n'entre dans aucun jeu ni aucun classement). */
    protected Characters $founder;

    protected function setUp(): void
    {
        parent::setUp();
        static::mockTime(self::NOW);
        // Les limites de débit vivent sur le disque et les ids des membres de test se répètent d'un
        // lancement à l'autre : chaque test part d'un compteur vide.
        static::getContainer()->get('cache.discord_rate_limiter_test')->clear();
        $this->db = $this->em->getConnection();
        $this->rank = $this->makeRank('Néophyte', 1);
        $this->founder = $this->makeCharacter('Fondateur', $this->rank, '-3000 days');
        $this->founder->setIsArchived(true);
        $this->em->flush();
        static::getContainer()->get(RewardCatalogWriter::class)->write();
    }

    protected function moveClockTo(string $utc): void
    {
        static::mockTime($utc . ' UTC');
    }

    /**
     * Un membre actif : un compte relié à son principal non archivé, à la fiche complète (recrue
     * du fondateur : spec 10.1, § 1).
     */
    protected function member(string $pseudo, string $recruitedAt = '-30 days'): User
    {
        // Après une requête HTTP, l'EntityManager a été vidé : le rang est repris par référence.
        $rank = $this->em->contains($this->rank) ? $this->rank : $this->em->getReference(Ranks::class, $this->rank->getId());
        $founder = $this->em->contains($this->founder) ? $this->founder : $this->em->getReference(Characters::class, $this->founder->getId());
        $character = $this->makeCharacter($pseudo, $rank, $recruitedAt, $founder);
        $this->em->flush();
        $user = $this->makeUser(strtolower($pseudo), ['ROLE_USER'], $character);
        $this->em->flush();
        $this->forgetEligibility();

        return $user;
    }

    /**
     * Un monstre du bestiaire (tirable par défaut), complet pour Dofusdle (spec 10.1, § 1) : une
     * famille, une région et une zone, et son image dans le pack de test (monstres 1 à 30 et 5001).
     * Avec $complete = false, sans région ni zone.
     */
    protected function monster(int $id, string $name, string $type, bool $visible = true, bool $active = true, bool $complete = true): void
    {
        $this->db->executeStatement("INSERT INTO dofus_monster_race (id, name, super_race_id, is_active, synced_at) VALUES (1, 'Famille d''essai', 1, true, now()) ON CONFLICT (id) DO NOTHING");
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO dofus_monster (id, name, gfx_id, race_id, super_race_id, level_min, level_max, type, area_ids, subarea_ids, dungeon_id, drops, is_visible, is_active, synced_at)
            VALUES (?, ?, ?, 1, 1, 10, 20, ?, CAST(? AS jsonb), CAST(? AS jsonb), NULL, '[]', CAST(? AS boolean), CAST(? AS boolean), now())
            SQL, [$id, $name, $id, $type, $complete ? '[1]' : '[]', $complete ? '[11]' : '[]', $visible ? 'true' : 'false', $active ? 'true' : 'false']);
        $this->forgetEligibility();
    }

    /** Les cibles complètes se gardent le temps d'une requête : un test qui en ajoute les oublie. */
    protected function forgetEligibility(): void
    {
        static::getContainer()->get(Eligibility::class)->forget();
    }

    /**
     * Un petit bestiaire complet : régions 1 (Amakna) et 2 (Astrub), sous-zones 11, 12 (Amakna) et
     * 21 (Astrub), super-familles 1 et 2, familles 101, 102 (super 1) et 201 (super 2).
     */
    protected function bestiary(): void
    {
        $this->db->executeStatement("INSERT INTO dofus_area (id, name, synced_at) VALUES (1, 'Amakna', now()), (2, 'Astrub', now())");
        $this->db->executeStatement("INSERT INTO dofus_subarea (id, name, area_id, is_active, synced_at) VALUES (11, 'Champs de Cania', 1, true, now()), (12, 'Coin des Bouftous', 1, true, now()), (21, 'Cité d''Astrub', 2, true, now())");
        $this->db->executeStatement("INSERT INTO dofus_monster_super_race (id, name, is_active, synced_at) VALUES (1, 'Créatures des plaines', true, now()), (2, 'Dragons', true, now())");
        $this->db->executeStatement("INSERT INTO dofus_monster_race (id, name, super_race_id, is_active, synced_at) VALUES (101, 'Bouftous', 1, true, now()), (102, 'Tofus', 1, true, now()), (201, 'Dragoeufs', 2, true, now())");
    }

    /** Un monstre complet (après bestiary()). */
    protected function fullMonster(int $id, string $name, string $type, int $level, int $race, int $superRace, array $areas, array $subareas, ?int $gfx = null): void
    {
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO dofus_monster (id, name, gfx_id, race_id, super_race_id, level_min, level_max, type, area_ids, subarea_ids, dungeon_id, drops, is_visible, is_active, synced_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, CAST(? AS jsonb), CAST(? AS jsonb), NULL, '[]', true, true, now())
            SQL, [$id, $name, $gfx ?? $id, $race, $superRace, $level, $level + 10, $type, json_encode($areas), json_encode($subareas)]);
        $this->forgetEligibility();
    }

    /** Une énigme du jour posée à la main (pour viser une réponse connue). */
    protected function setPuzzle(string $game, string $level, int $answer, string $day = '2026-12-14', bool $x2 = false): array
    {
        $this->db->executeStatement(
            "INSERT INTO taverne_puzzle (game, level, day, answer_ref, data, x2, created_at) VALUES (?, ?, ?, ?, '{}', CAST(? AS boolean), now())
             ON CONFLICT (game, level, day) DO UPDATE SET answer_ref = EXCLUDED.answer_ref, x2 = EXCLUDED.x2",
            [$game, $level, $day, $answer, $x2 ? 'true' : 'false'],
        );
        $row = $this->db->fetchAssociative('SELECT * FROM taverne_puzzle WHERE game = ? AND level = ? AND day = ?', [$game, $level, $day]);

        return ['id' => (int) $row['id'], 'game' => $game, 'level' => $level, 'day' => $day, 'answer_ref' => $answer, 'data' => [], 'x2' => $x2];
    }

    protected function paris(): ParisDay
    {
        return static::getContainer()->get(ParisDay::class);
    }

    protected function drawer(?\Random\Randomizer $random = null): PuzzleDrawer
    {
        $container = static::getContainer();

        return new PuzzleDrawer($this->db, $this->paris(), [$container->get(DofusdlePool::class), $container->get(ErebordlePool::class)], $random);
    }

    /** Le service des parties, avec les règles factices de Dofusdle et d'Erebordle. */
    protected function plays(): PlayService
    {
        $container = static::getContainer();
        $rules = [self::fakeRules(V::DOFUSDLE), self::fakeRules(V::EREBORDLE)];

        return new PlayService($this->db, $this->paris(), $this->drawer(), $container->get(Scoring::class), $container->get(RenownLedger::class), $container->get(RewardService::class), $rules);
    }

    /** Des règles factices : « juste » gagne, « faux » perd un essai, autre chose est refusé. 15 essais, 3 indices après 4, 8 et 12 essais ratés. */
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
                return 15;
            }

            public function hintCount(): int
            {
                return 3;
            }

            public function hintUnlockAfter(int $n): int
            {
                return 4 * $n;
            }

            public function evaluate(array $puzzle, mixed $value, array $guesses = []): GuessResult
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

            public function answer(array $puzzle): array
            {
                return ['id' => $puzzle['answer_ref'], 'name' => 'juste'];
            }

            public function silhouetteSource(array $puzzle): ?string
            {
                return null;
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
