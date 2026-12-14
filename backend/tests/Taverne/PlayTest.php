<?php

namespace App\Tests\Taverne;

use App\Taverne\ParisDay;
use App\Taverne\Play\GuessResult;
use App\Taverne\Play\PlayService;
use App\Taverne\Scoring;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;

/**
 * Une partie du jour et son barème (spec 10, § 12 « Barème ») : 50 au premier essai, −5 par essai,
 * −10 par indice, plancher 10, 0 à l'abandon ; Dofusdle Expert ×1,5 ; ×2 double la Renommée ;
 * une seule partie par énigme ; les deux énigmes de Dofusdle sont indépendantes ; clôture à minuit.
 */
class PlayTest extends TaverneTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->monster(1, 'Bouftou Royal', V::MONSTER_BOSS);
        $this->monster(2, 'Kwak', V::MONSTER_MONSTRE);
    }

    private function setX2(string $game): void
    {
        $this->plays()->todayPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL); // tire le jour
        $this->db->executeStatement("UPDATE taverne_puzzle SET x2 = (game = ?) WHERE day = '2026-12-14'", [$game]);
    }

    private function renown(int $userId): array
    {
        return $this->db->fetchAllKeyValue("SELECT source, points FROM renown_entry WHERE user_id = ? AND ladder = 'JEUX' ORDER BY source", [$userId]);
    }

    public function testMissesAndBonusOfKeptGuesses(): void
    {
        $won = new GuessResult(true, ['id' => 1], []);
        $wrong = new GuessResult(false, ['id' => 2], []);
        $piece = new GuessResult(false, ['id' => 3, 'step' => 2], [], miss: false);
        $bonus = new GuessResult(true, ['id' => 4, 'step' => 'bonus'], [], miss: false, bonus: 10);
        $this->assertFalse($won->miss);
        $this->assertTrue($wrong->miss, 'par défaut : raté s\'il ne gagne pas');
        $this->assertSame(['guess' => ['id' => 2], 'feedback' => [], 'correct' => false, 'miss' => true], $wrong->entry());

        $kept = [$wrong->entry(), $piece->entry(), $bonus->entry(), ['guess' => ['id' => 9], 'feedback' => [], 'correct' => false]];
        $this->assertSame(2, GuessResult::misses($kept), 'un essai gardé avant la 10b, sans « miss », est raté');
        $this->assertSame(10, GuessResult::bonus($kept));

        PlayService::refuseRepeat($kept, new GuessResult(false, ['id' => 3, 'step' => 3], []));
        $this->expectException(TaverneError::class);
        PlayService::refuseRepeat($kept, new GuessResult(false, ['id' => 3, 'step' => 2], []));
    }

    public function testScoringRules(): void
    {
        $s = new Scoring(1.5);
        $this->assertSame(50, $s->daily(true, 0, V::DOFUSDLE, V::LEVEL_NORMAL));
        $this->assertSame(45, $s->daily(true, 1, V::EREBORDLE, V::LEVEL_NORMAL));
        $this->assertSame(35, $s->daily(true, 3, V::DOFUSDLE, V::LEVEL_NORMAL), '−5 par essai raté');
        $this->assertSame(10, $s->daily(true, 8, V::DOFUSDLE, V::LEVEL_NORMAL), 'plancher dès 8 essais ratés');
        $this->assertSame(10, $s->daily(true, 14, V::DOFUSDLE, V::LEVEL_NORMAL), 'plancher à 14');
        $this->assertSame(40, $s->daily(true, 4, V::SORTDLE, V::LEVEL_NORMAL, 10), 'bonus ajouté : 30 + 10');
        $this->assertSame(50, $s->daily(true, 1, V::SORTDLE, V::LEVEL_NORMAL, 10), 'bonus plafonné à 50');
        $this->assertSame(0, $s->daily(false, 1, V::SORTDLE, V::LEVEL_NORMAL, 10), 'perdu : 0, bonus compris');
        $this->assertSame(0, $s->daily(false, 0, V::DOFUSDLE, V::LEVEL_NORMAL));
        $this->assertSame(75, $s->daily(true, 0, V::DOFUSDLE, V::LEVEL_EXPERT), 'Expert ×1,5');
        $this->assertSame(68, $s->daily(true, 1, V::DOFUSDLE, V::LEVEL_EXPERT), '45 × 1,5 arrondi');
        $this->assertSame(15, $s->daily(true, 14, V::DOFUSDLE, V::LEVEL_EXPERT), 'plancher 15 en Expert');
        $this->assertSame(50, $s->daily(true, 0, V::EREBORDLE, V::LEVEL_EXPERT), 'le poids Expert ne vaut que pour Dofusdle');
    }

    public function testWinOnFifthGuessWithAFreeHint(): void
    {
        $user = $this->member('Siisko');
        $this->setX2(V::EREBORDLE);
        $plays = $this->plays();

        $this->assertNull($plays->playOf($user->getId(), $plays->todayPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL)['id']), 'ouvrir la page ne commence rien');
        for ($i = 0; $i < 4; $i++) {
            $play = $plays->guess($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'faux');
        }
        $this->assertSame(V::STATUS_PLAYING, $play['status']);
        $plays->hint($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL);
        $play = $plays->guess($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'juste');

        $this->assertSame(V::STATUS_WON, $play['status']);
        $this->assertSame(30, $play['score'], '50 − 4 × 5 ; l\'indice est gratuit');
        $this->assertSame([V::SOURCE_DAILY => 30], array_map('intval', $this->renown($user->getId())));
        $this->assertSame('2026-12-14', $this->db->fetchOne('SELECT day FROM renown_entry WHERE user_id = ?', [$user->getId()]));
        $this->assertSame('2026-12', $this->db->fetchOne('SELECT season FROM renown_entry WHERE user_id = ?', [$user->getId()]));
    }

    public function testOnePlayPerPuzzle(): void
    {
        $user = $this->member('Siisko');
        $this->setX2(V::EREBORDLE);
        $plays = $this->plays();
        $plays->guess($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'juste');

        foreach (['guess', 'hint', 'giveUp'] as $action) {
            try {
                $action === 'guess'
                    ? $plays->guess($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'juste')
                    : $plays->$action($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL);
                $this->fail($action . ' après la fin');
            } catch (TaverneError $e) {
                $this->assertSame('finished', $e->error);
            }
        }
        $this->assertSame(1, $this->countSql('SELECT count(*) FROM taverne_play WHERE user_id = ?', [$user->getId()]));
        $this->assertSame(50, $this->countSql('SELECT sum(points) FROM renown_entry WHERE user_id = ?', [$user->getId()]), 'aucun point de plus');
    }

    public function testInvalidGuessStartsNothing(): void
    {
        $user = $this->member('Siisko');
        $plays = $this->plays();
        try {
            $plays->guess($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'Wa Wobot');
            $this->fail('essai refusé');
        } catch (TaverneError $e) {
            $this->assertSame('invalid', $e->error);
        }
        $this->assertSame(0, $this->countSql('SELECT count(*) FROM taverne_play'));
    }

    public function testDofusdleLevelsAreIndependentAndX2DoublesBoth(): void
    {
        $user = $this->member('Siisko');
        $this->setX2(V::DOFUSDLE);
        $plays = $this->plays();

        $plays->guess($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'juste');
        $expert = $plays->guess($user->getId(), V::DOFUSDLE, V::LEVEL_EXPERT, 'juste');
        $this->assertSame(75, $expert['score']);

        $rows = $this->db->fetchAllAssociative("SELECT source, points FROM renown_entry WHERE user_id = ? ORDER BY points, source", [$user->getId()]);
        $this->assertSame([['DAILY', 50], ['X2', 50], ['DAILY', 75], ['X2', 75]], array_map(fn ($r) => [$r['source'], (int) $r['points']], $rows));
    }

    public function testMaxGuessesLosesAndGiveUpScoresZeroButKeepsHints(): void
    {
        [$a, $b] = [$this->member('Siisko'), $this->member('Bardrum')];
        $plays = $this->plays();
        for ($i = 0; $i < 14; $i++) {
            $play = $plays->guess($a->getId(), V::EREBORDLE, V::LEVEL_NORMAL, 'faux');
        }
        $this->assertSame(V::STATUS_PLAYING, $play['status'], 'encore un essai au 14e');
        $play = $plays->guess($a->getId(), V::EREBORDLE, V::LEVEL_NORMAL, 'faux');
        $this->assertSame(V::STATUS_LOST, $play['status'], '15 essais au plus');
        $this->assertSame(0, $play['score']);

        for ($i = 0; $i < 8; $i++) {
            $plays->guess($b->getId(), V::EREBORDLE, V::LEVEL_NORMAL, 'faux');
        }
        $plays->hint($b->getId(), V::EREBORDLE, V::LEVEL_NORMAL);
        $plays->hint($b->getId(), V::EREBORDLE, V::LEVEL_NORMAL);
        $given = $plays->giveUp($b->getId(), V::EREBORDLE, V::LEVEL_NORMAL);
        $this->assertSame([V::STATUS_GAVE_UP, 0, 2], [$given['status'], $given['score'], $given['hints_used']]);
        $this->assertSame(0, $this->countSql('SELECT count(*) FROM renown_entry'), 'aucune Renommée sans points');
    }

    public function testHintsOpenAfterFourEightAndTwelveMisses(): void
    {
        $user = $this->member('Siisko');
        $plays = $this->plays();
        try {
            $plays->hint($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL);
            $this->fail('pas d\'indice avant le premier essai');
        } catch (TaverneError $e) {
            $this->assertSame('hint_locked', $e->error);
        }
        $this->assertSame(0, $this->countSql('SELECT count(*) FROM taverne_play'), 'un indice refusé ne commence pas la partie');

        foreach ([1, 2, 3] as $n) {
            for ($i = 0; $i < 3; $i++) {
                $plays->guess($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'faux');
            }
            try {
                $plays->hint($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL);
                $this->fail(sprintf('indice %d refusé après %d essais ratés', $n, 4 * $n - 1));
            } catch (TaverneError $e) {
                $this->assertSame('hint_locked', $e->error);
                $this->assertSame(sprintf('Cet indice s\'ouvre après %d essais ratés.', 4 * $n), $e->getMessage());
            }
            $plays->guess($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'faux');
            $this->assertSame(['n' => $n], $plays->hint($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL)['hint']);
        }
        $this->expectExceptionObject(TaverneError::noMoreHints());
        $plays->hint($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL);
    }

    public function testUnfinishedPlaysCloseAtMidnightAsLost(): void
    {
        $user = $this->member('Siisko');
        $plays = $this->plays();
        $plays->guess($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'faux');

        $this->moveClockTo('2026-12-14 23:10:00'); // 00 h 10 à Paris le 15
        $this->assertSame([$user->getId()], $plays->closeBefore($this->paris()->today()));
        $this->assertSame(V::STATUS_LOST, $this->db->fetchOne('SELECT status FROM taverne_play WHERE user_id = ?', [$user->getId()]));
        $this->assertSame([], $plays->closeBefore($this->paris()->today()), 'idempotent');

        // Le nouveau jour : une nouvelle énigme, une nouvelle partie.
        $play = $plays->guess($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'juste');
        $this->assertSame(V::STATUS_WON, $play['status']);
        $this->assertSame('2026-12-15', $this->db->fetchOne('SELECT z.day FROM taverne_play p JOIN taverne_puzzle z ON z.id = p.puzzle_id WHERE p.id = ?', [$play['id']]));
    }

    public function testParisDayFollowsDaylightSaving(): void
    {
        $this->moveClockTo('2026-07-14 22:30:00'); // 00 h 30 à Paris (heure d'été)
        $this->assertSame('2026-07-15', ParisDay::format($this->paris()->today()));
        $this->moveClockTo('2026-01-14 22:30:00'); // 23 h 30 à Paris (heure d'hiver)
        $this->assertSame('2026-01-14', ParisDay::format($this->paris()->today()));
        $this->assertSame('2026-11', ParisDay::previousSeason('2026-12'));
        $this->assertSame('2025-12', ParisDay::previousSeason('2026-01'));
    }
}
