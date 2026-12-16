<?php

namespace App\Tests\Events;

use App\Events\EventVocabulary as V;
use App\Events\PotService;

/** Lot 12, étape 1d : la cagnotte saisie par l'animateur, son historique et la répartition. */
class PotTest extends EventsTestCase
{
    public function testUpdatesKeepTheHistoryAndOnlyIncreasesWaitForAnAnnouncement(): void
    {
        $pot = $this->service(PotService::class);
        $e = $this->event();
        $host = $this->member('Faldor', ['ROLE_ANIMATEUR']);

        $up = $pot->update($e, 5_000_000, 'Familier Wabbit', null, $host);
        $this->assertTrue($up->isIncrease());
        $this->assertNull($up->getAnnouncedAt(), 'une hausse attend son annonce');
        $this->assertSame(5_000_000, $e->getPotKamas());

        $this->travel('2026-12-16 12:10');
        $down = $pot->update($e, 4_500_000, 'Familier Wabbit', 'Erreur de saisie', $host);
        $this->assertFalse($down->isIncrease());
        $this->assertNotNull($down->getAnnouncedAt(), 'une baisse n\'est pas annoncée');
        $this->assertSame(5_000_000, $down->getPreviousKamas());

        $this->expectEventError('invalid', fn () => $pot->update($e, 4_500_000, 'Familier Wabbit', null, $host));
        $this->expectEventError('invalid', fn () => $pot->update($e, -1, null, null, $host));
        $this->expectEventError('invalid', fn () => $pot->update($e, 1, '<b>x</b>', null, $host));

        $this->assertSame([4_500_000, 5_000_000], array_map(fn ($u) => $u->getKamas(), $pot->history($e)));

        $e->setStatus(V::CLOSED);
        $this->em->flush();
        $this->expectEventError('closed', fn () => $pot->update($e, 9, null, null, $host));
    }

    public function testPrizesDefaultsAndValidation(): void
    {
        $pot = $this->service(PotService::class);
        $quiz = $this->event();
        $loto = $this->event(V::LOTO);
        $this->assertSame([1 => 50, 2 => 30, 3 => 20], $pot->prizes($quiz));
        $this->assertSame([1 => 100], $pot->prizes($loto));

        $this->assertSame([1 => 60, 2 => 40], $pot->setPrizes($quiz, ['2' => 40, '1' => 60]));
        $this->em->clear();
        $quiz = $this->em->find($quiz::class, $quiz->getId());
        $this->assertSame([1 => 60, 2 => 40], $pot->prizes($quiz));

        $this->expectEventError('invalid', fn () => $pot->setPrizes($quiz, [1 => 70, 2 => 40]));
        $this->expectEventError('invalid', fn () => $pot->setPrizes($quiz, [11 => 10]));
        $this->expectEventError('invalid', fn () => $pot->setPrizes($quiz, [1 => 101]));
    }
}
