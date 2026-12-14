<?php

namespace App\Tests\Taverne;

use App\Taverne\ParisDay;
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

    public function testScoringRules(): void
    {
        $s = new Scoring(1.5);
        $this->assertSame(50, $s->daily(true, 1, 0, V::DOFUSDLE, V::LEVEL_NORMAL));
        $this->assertSame(45, $s->daily(true, 2, 0, V::EREBORDLE, V::LEVEL_NORMAL));
        $this->assertSame(35, $s->daily(true, 2, 1, V::DOFUSDLE, V::LEVEL_NORMAL), '−5 et −10');
        $this->assertSame(10, $s->daily(true, 10, 3, V::DOFUSDLE, V::LEVEL_NORMAL), 'plancher');
        $this->assertSame(0, $s->daily(false, 1, 0, V::DOFUSDLE, V::LEVEL_NORMAL));
        $this->assertSame(75, $s->daily(true, 1, 0, V::DOFUSDLE, V::LEVEL_EXPERT), 'Expert ×1,5');
        $this->assertSame(60, $s->daily(true, 1, 1, V::DOFUSDLE, V::LEVEL_EXPERT), 'un indice coûte 15 en Expert');
        $this->assertSame(15, $s->daily(true, 10, 3, V::DOFUSDLE, V::LEVEL_EXPERT), 'plancher 15 en Expert');
        $this->assertSame(50, $s->daily(true, 1, 0, V::EREBORDLE, V::LEVEL_EXPERT), 'le poids Expert ne vaut que pour Dofusdle');
    }

    public function testWinOnSecondGuessWithAHint(): void
    {
        $user = $this->member('Siisko');
        $this->setX2(V::EREBORDLE);
        $plays = $this->plays();

        $this->assertNull($plays->playOf($user->getId(), $plays->todayPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL)['id']), 'ouvrir la page ne commence rien');
        $plays->hint($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL);
        $play = $plays->guess($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'faux');
        $this->assertSame(V::STATUS_PLAYING, $play['status']);
        $play = $plays->guess($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'juste');

        $this->assertSame(V::STATUS_WON, $play['status']);
        $this->assertSame(35, $play['score'], '50 − 5 − 10');
        $this->assertSame([V::SOURCE_DAILY => 35], array_map('intval', $this->renown($user->getId())));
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
        for ($i = 0; $i < 10; $i++) {
            $play = $plays->guess($a->getId(), V::EREBORDLE, V::LEVEL_NORMAL, 'faux');
        }
        $this->assertSame(V::STATUS_LOST, $play['status']);
        $this->assertSame(0, $play['score']);

        $plays->hint($b->getId(), V::EREBORDLE, V::LEVEL_NORMAL);
        $plays->hint($b->getId(), V::EREBORDLE, V::LEVEL_NORMAL);
        $given = $plays->giveUp($b->getId(), V::EREBORDLE, V::LEVEL_NORMAL);
        $this->assertSame([V::STATUS_GAVE_UP, 0, 2], [$given['status'], $given['score'], $given['hints_used']]);
        $this->assertSame(0, $this->countSql('SELECT count(*) FROM renown_entry'), 'aucune Renommée sans points');
    }

    public function testHintsRunOut(): void
    {
        $user = $this->member('Siisko');
        $plays = $this->plays();
        foreach ([1, 2, 3] as $n) {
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
