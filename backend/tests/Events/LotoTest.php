<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use App\Events\LotoService;
use App\Events\RegistrationService;

/**
 * Lot 12, étape 1d : le Loto Skeunk (décision du 16 décembre 2026) : l'animateur fait tourner la
 * roue et saisit le numéro ; le serveur l'enregistre et désigne les gagnants.
 */
class LotoTest extends EventsTestCase
{
    private LotoService $loto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loto = $this->service(LotoService::class);
    }

    /** @return array{CommunityEvent, array<string, User>, User} */
    private function evening(array $prospections = ['Azkar' => 341, 'Brumaire' => 358, 'Corbalt' => 337, 'Faldor' => 349, 'Grimbald' => 341]): array
    {
        $e = $this->event(V::LOTO);
        $registrations = $this->service(RegistrationService::class);
        $members = [];
        foreach ($prospections as $pseudo => $p) {
            $members[$pseudo] = $this->member($pseudo);
            $registrations->register($e, $members[$pseudo], $p);
        }

        return [$e, $members, $this->member('Animatrice', ['ROLE_ANIMATEUR'])];
    }

    public function testRangeFollowsThePresents(): void
    {
        [$e, $m] = $this->evening();
        $this->assertSame(['min' => 337, 'max' => 358, 'auto' => true], $this->loto->range($e));

        $this->service(RegistrationService::class)->setPresent($e, $m['Brumaire'], false);
        $this->assertSame(349, $this->loto->range($e)['max'], 'un absent sort de la roue');

        $this->loto->setRange($e, 300, 399);
        $this->assertSame(['min' => 300, 'max' => 399, 'auto' => false], $this->loto->range($e));
        $this->expectEventError('invalid', fn () => $this->loto->setRange($e, 100, 400));
        $this->expectEventError('invalid', fn () => $this->loto->setRange($e, 300, null));
        $this->loto->setRange($e, null, null);
        $this->assertTrue($this->loto->range($e)['auto']);
    }

    public function testDrawIsRefusedBeforeTheEventAndAfterTheResults(): void
    {
        [$e, , $host] = $this->evening();
        $this->expectEventError('not_started', fn () => $this->loto->record($e, 341, $host));

        $this->travel('2026-12-20 21:30');
        $e->setStatus(V::CLOSED);
        $this->em->flush();
        $this->expectEventError('not_started', fn () => $this->loto->record($e, 341, $host));
    }

    public function testNobodyThenRedrawThenSharedWin(): void
    {
        [$e, $m, $host] = $this->evening();
        $this->travel('2026-12-20 21:30');

        $nobody = $this->loto->record($e, 340, $host);
        $this->assertSame([], $nobody->getWinnerUserIds());
        $this->assertSame([337, 358], [$nobody->getRangeMin(), $nobody->getRangeMax()]);
        $this->expectEventError('already_drawn', fn () => $this->loto->record($e, 340, $host));
        $this->expectEventError('invalid', fn () => $this->loto->record($e, 400, $host));

        $win = $this->loto->record($e, 341, $host);
        $this->assertEqualsCanonicalizing([$m['Azkar']->getId(), $m['Grimbald']->getId()], $win->getWinnerUserIds(), 'même prospection : ils partagent');
        $this->assertSame($host->getId(), $win->getDrawnBy()->getId());
        $this->expectEventError('already_won', fn () => $this->loto->record($e, 349, $host));
        $this->assertCount(2, $this->loto->draws($e));
        $this->assertSame($win->getId(), $this->loto->winningDraw($e)?->getId());
    }

    public function testAnAbsentCannotWin(): void
    {
        [$e, $m, $host] = $this->evening();
        $this->service(RegistrationService::class)->setPresent($e, $m['Faldor'], false);
        $this->travel('2026-12-20 21:30');
        $this->assertSame([], $this->loto->record($e, 349, $host)->getWinnerUserIds());
    }

    public function testNoPresentNoDraw(): void
    {
        [$e, , $host] = $this->evening([]);
        $this->travel('2026-12-20 21:30');
        $this->expectEventError('no_present', fn () => $this->loto->record($e, 1, $host));
    }
}
