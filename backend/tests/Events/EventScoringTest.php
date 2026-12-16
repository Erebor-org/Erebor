<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Events\EventError;
use App\Events\EventMoment;
use App\Events\EventRanking;
use App\Events\EventScoring;
use App\Events\EventVocabulary as V;
use PHPUnit\Framework\TestCase;

/**
 * Lot 12, étape 1d : les calculs purs (spec 12, § 3, § 5 et § 6) : moment, points, ex æquo,
 * gains partagés, classement et départage.
 */
class EventScoringTest extends TestCase
{
    private function paris(string $paris): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($paris, new \DateTimeZone('Europe/Paris')))->setTimezone(new \DateTimeZone('UTC'));
    }

    private function event(string $type = V::QUIZ): CommunityEvent
    {
        return (new CommunityEvent($type, 'Quiz', 'quiz', null, $this->paris('2026-12-01 10:00')))
            ->setStatus(V::PUBLISHED)
            ->setRegistrationClosesAt($this->paris('2026-12-19 18:30'))
            ->setStartsAt($this->paris('2026-12-20 21:00'))
            ->setEndsAt($this->paris('2026-12-20 22:00'));
    }

    public function testMomentsOfAnInGameEvent(): void
    {
        $e = $this->event();
        $this->assertSame(V::M_OPEN, EventMoment::of($e, $this->paris('2026-12-19 18:29')));
        $this->assertSame(V::M_CLOSED_REG, EventMoment::of($e, $this->paris('2026-12-19 18:30')));
        $this->assertSame(V::M_LIVE, EventMoment::of($e, $this->paris('2026-12-20 21:00')));
        $this->assertSame(V::M_RESULTS_PENDING, EventMoment::of($e, $this->paris('2026-12-20 22:00')));
        $this->assertSame(V::G_UPCOMING, EventMoment::group(V::M_CLOSED_REG));
        $this->assertSame(V::G_LIVE, EventMoment::group(V::M_RESULTS_PENDING));

        $this->assertSame(V::M_DONE, EventMoment::of((clone $e)->setStatus(V::CLOSED), $this->paris('2026-12-01 00:00')));
        $this->assertSame(V::M_POLL, EventMoment::of((clone $e)->setStatus(V::POLL), $this->paris('2026-12-01 00:00')));
        $this->assertSame(V::G_DONE, EventMoment::group(EventMoment::of((clone $e)->cancel('Pluie', $this->paris('2026-12-02 10:00')), $this->paris('2026-12-02 11:00'))));
        $this->assertNull(EventMoment::group(EventMoment::of((clone $e)->setStatus(V::DRAFT), $this->paris('2026-12-02 11:00'))));
    }

    public function testMomentsOfASkinContest(): void
    {
        $e = $this->event(V::SKIN)
            ->setStartsAt($this->paris('2026-12-01 10:00'))
            ->setRegistrationClosesAt($this->paris('2026-12-15 20:00'))
            ->setSkinVoteStartsAt($this->paris('2026-12-16 10:00'))
            ->setSkinVoteEndsAt($this->paris('2026-12-23 20:00'))
            ->setEndsAt($this->paris('2026-12-23 20:00'));

        $this->assertSame(V::M_OPEN, EventMoment::of($e, $this->paris('2026-12-10 12:00')));
        $this->assertSame(V::M_CLOSED_REG, EventMoment::of($e, $this->paris('2026-12-16 09:59')));
        $this->assertTrue(EventMoment::voteOpen($e, $this->paris('2026-12-16 10:00')));
        $this->assertFalse(EventMoment::voteOpen($e, $this->paris('2026-12-23 20:00')));
        $this->assertSame(V::M_RESULTS_PENDING, EventMoment::of($e, $this->paris('2026-12-23 20:00')));
    }

    public function testPointsScaleParticipationAndJustForFun(): void
    {
        $scoring = new EventScoring();
        $this->assertSame(30, $scoring->points(1, true));
        $this->assertSame(20, $scoring->points(3, true));
        $this->assertSame(6, $scoring->points(10, true));
        $this->assertSame(5, $scoring->points(null, true), 'présent non classé : la participation');
        $this->assertSame(0, $scoring->points(1, false), 'pour le plaisir : aucun point');
    }

    public function testTiedPlacesSkipTheFollowingOnes(): void
    {
        EventScoring::assertValidPlaces([1, 2, 3, 3, 5, null, null]);
        EventScoring::assertValidPlaces([1, 1]);
        EventScoring::assertValidPlaces([null, null]);

        foreach ([[1, 2, 3, 3, 4], [2, 3], [1, 3], [0, 1], [1, 11]] as $places) {
            try {
                EventScoring::assertValidPlaces($places);
                $this->fail('refus attendu : ' . json_encode($places));
            } catch (EventError $e) {
                $this->assertSame('invalid', $e->code());
            }
        }
    }

    public function testPrizeSharesAreSplitAndRoundedToTheThousand(): void
    {
        $prizes = [1 => 50, 2 => 30, 3 => 20];
        $this->assertSame(['a' => 3_250_000, 'b' => 1_950_000, 'c' => 1_300_000, 'd' => null], EventScoring::prizeShares(6_500_000, $prizes, ['a' => 1, 'b' => 2, 'c' => 3, 'd' => null]));
        // Deux 2ᵉ : (30 + 20) / 2 = 25 % chacun.
        $this->assertSame(['a' => 3_250_000, 'b' => 1_625_000, 'c' => 1_625_000], EventScoring::prizeShares(6_500_000, $prizes, ['a' => 1, 'b' => 2, 'c' => 2]));
        // Loto : deux gagnants à égalité se partagent tout ; arrondi au millier.
        $this->assertSame([7 => 1_667_000, 8 => 1_667_000], EventScoring::prizeShares(3_333_333, [1 => 100], [7 => 1, 8 => 1]));
        // Une place hors de la répartition ne gagne rien.
        $this->assertSame(['x' => null], EventScoring::prizeShares(1_000_000, $prizes, ['x' => 4]));
    }

    public function testRankingTieBreaksOnWinsPodiumsThenPlaceCount(): void
    {
        $rows = [
            // A : 30 + 18 = 48, une victoire.
            ['user_id' => 1, 'place' => 1, 'points' => 30, 'kamas_won' => 1000],
            ['user_id' => 1, 'place' => 2, 'points' => 23, 'kamas_won' => null],
            // B : 48 aussi, mais aucune victoire.
            ['user_id' => 2, 'place' => 2, 'points' => 23, 'kamas_won' => null],
            ['user_id' => 2, 'place' => 2, 'points' => 23, 'kamas_won' => 500],
            ['user_id' => 2, 'place' => null, 'points' => 5, 'kamas_won' => null],
            // C et D : 20 chacun, une 3ᵉ place : ex æquo parfaits.
            ['user_id' => 3, 'place' => 3, 'points' => 20, 'kamas_won' => null],
            ['user_id' => 4, 'place' => 3, 'points' => 20, 'kamas_won' => null],
            // E : 20 aussi, sans podium : derrière C et D.
            ['user_id' => 5, 'place' => 4, 'points' => 17, 'kamas_won' => null],
            ['user_id' => 5, 'place' => null, 'points' => 3, 'kamas_won' => null],
        ];
        $ranking = EventRanking::rank($rows);

        $this->assertSame([1, 2, 3, 4, 5], array_column($ranking, 'userId'));
        $this->assertSame([1, 2, 3, 3, 5], array_column($ranking, 'rank'));
        $this->assertSame(1000, $ranking[0]['kamas']);
        $this->assertSame(3, $ranking[1]['participations']);
        $this->assertSame(2, $ranking[1]['podiums']);
    }

    public function testTieBreakOnSecondPlacesCount(): void
    {
        // Même points, mêmes victoires (0), mêmes podiums (1) : le 2ᵉ bat le 3ᵉ.
        $ranking = EventRanking::rank([
            ['user_id' => 1, 'place' => 3, 'points' => 20, 'kamas_won' => null],
            ['user_id' => 1, 'place' => 5, 'points' => 15, 'kamas_won' => null],
            ['user_id' => 2, 'place' => 2, 'points' => 23, 'kamas_won' => null],
            ['user_id' => 2, 'place' => null, 'points' => 12, 'kamas_won' => null],
        ]);
        $this->assertSame([2, 1], array_column($ranking, 'userId'));
        $this->assertSame([1, 2], array_column($ranking, 'rank'));
    }
}
