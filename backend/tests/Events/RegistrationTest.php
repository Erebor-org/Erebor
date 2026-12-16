<?php

namespace App\Tests\Events;

use App\Events\EventVocabulary as V;
use App\Events\RegistrationService;
use App\Events\EventSiteNotifications;

/** Lot 12, étape 1d : l'inscription et la liste d'attente (spec 12, § 8 et § 15). */
class RegistrationTest extends EventsTestCase
{
    private RegistrationService $registrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registrations = $this->service(RegistrationService::class);
    }

    public function testRegistersWithTheMainCharacterOnly(): void
    {
        $e = $this->event();
        $azkar = $this->member('Azkar');
        $r = $this->registrations->register($e, $azkar, null);

        $this->assertSame(V::REGISTERED, $r->getStatus());
        $this->assertSame($azkar->getCharacterId(), $r->getCharacter()->getId());
        $this->assertNull($r->getProspection(), 'pas de prospection hors loto');

        $sans = $this->makeUser('sans', ['ROLE_USER']);
        $this->em->flush();
        $this->expectEventError('no_character', fn () => $this->registrations->register($e, $sans, null));

        $archive = $this->member('Archive');
        $this->main($archive)->setIsArchived(true);
        $this->em->flush();
        $this->expectEventError('no_character', fn () => $this->registrations->register($e, $archive, null));

        $this->expectEventError('already_registered', fn () => $this->registrations->register($e, $azkar, null));
    }

    public function testRefusedAfterTheClosingAndOutsidePublication(): void
    {
        $e = $this->event();
        $this->travel('2026-12-19 18:30');
        $this->expectEventError('registration_closed', fn () => $this->registrations->register($e, $this->member('Tard'), null));

        $draft = $this->event(V::QUIZ, ['setStatus' => V::DRAFT]);
        $this->expectEventError('registration_closed', fn () => $this->registrations->register($draft, $this->member('Brouillon'), null));
    }

    public function testWaitlistThenPromotionWithABell(): void
    {
        $e = $this->event(V::QUIZ, ['setCapacity' => 2]);
        [$a, $b, $c, $d] = [$this->member('Alpha'), $this->member('Bravo'), $this->member('Charlie'), $this->member('Delta')];
        $this->registrations->register($e, $a, null);
        $this->registrations->register($e, $b, null);
        $this->assertSame(V::WAITLIST, $this->registrations->register($e, $c, null)->getStatus());
        $this->assertSame(V::WAITLIST, $this->registrations->register($e, $d, null)->getStatus());

        $promoted = $this->registrations->withdraw($e, $a);
        $this->assertSame($c->getId(), $promoted?->getUser()->getId(), 'le premier de la liste d\'attente');
        $this->assertSame(V::REGISTERED, $this->registrations->find($e, $c)->getStatus());
        $this->assertSame(V::WAITLIST, $this->registrations->find($e, $d)->getStatus());
        $this->assertSame([['type' => EventSiteNotifications::PROMOTED, 'user_id' => $c->getId(), 'text' => sprintf('Une place s\'est libérée : tu es inscrit à « %s »', $e->getTitle())]], $this->bell());

        // Se réinscrire remet en fin de liste d'attente.
        $this->travel('2026-12-16 12:05');
        $this->assertSame(V::WAITLIST, $this->registrations->register($e, $a, null)->getStatus());
        $this->registrations->withdraw($e, $b);
        $this->assertSame(V::REGISTERED, $this->registrations->find($e, $d)->getStatus(), 'Delta avant Alpha');
        $this->assertSame(V::WAITLIST, $this->registrations->find($e, $a)->getStatus());

        // Après la clôture : on ne se désinscrit plus, et la liste ne bouge plus.
        $this->travel('2026-12-19 19:00');
        $this->expectEventError('registration_closed', fn () => $this->registrations->withdraw($e, $c));
        $this->registrations->adminRemove($e, $c);
        $this->assertSame(V::WAITLIST, $this->registrations->find($e, $a)->getStatus(), 'liste figée après la clôture');

        // L'animateur inscrit encore, même complet et clos.
        $this->assertSame(V::REGISTERED, $this->registrations->adminRegister($e, $a, null)->getStatus());
        $this->assertSame(V::REGISTERED, $this->registrations->adminRegister($e, $this->member('Echo'), null)->getStatus());
        $this->assertSame(3, $this->registrations->countRegistered($e));
    }

    public function testLotoNeedsABoundedProspection(): void
    {
        $e = $this->event(V::LOTO);
        $m = $this->member('Kaliptus');
        $this->expectEventError('invalid', fn () => $this->registrations->register($e, $m, null));
        $this->expectEventError('invalid', fn () => $this->registrations->register($e, $m, 2001));
        $this->expectEventError('invalid', fn () => $this->registrations->register($e, $m, -1));
        $this->assertSame(334, $this->registrations->register($e, $m, 334)->getProspection());
        $this->assertSame(341, $this->registrations->updateProspection($e, $m, 341)->getProspection());

        $this->travel('2026-12-19 18:30');
        $this->expectEventError('registration_closed', fn () => $this->registrations->updateProspection($e, $m, 350));
    }

    public function testSkinContestRegistersThroughTheUpload(): void
    {
        $this->expectEventError('skin_upload', fn () => $this->registrations->register($this->event(V::SKIN), $this->member('Velyria'), null));
    }

    public function testPresenceIsPointedByTheHost(): void
    {
        $e = $this->event();
        $m = $this->member('Present');
        $r = $this->registrations->register($e, $m, null);
        $this->assertTrue($r->countsAsPresent(), 'non pointé = présent');
        $this->registrations->setPresent($e, $m, false);
        $this->assertFalse($this->registrations->find($e, $m)->countsAsPresent());
    }
}
