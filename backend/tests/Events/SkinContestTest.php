<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Media;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use App\Events\RegistrationService;
use App\Events\SkinService;

/** Lot 12, étape 1d : le concours de skin (spec 12, § 9.4 et § 15). */
class SkinContestTest extends EventsTestCase
{
    private SkinService $skins;

    protected function setUp(): void
    {
        parent::setUp();
        $this->skins = $this->service(SkinService::class);
    }

    private function media(string $seed): Media
    {
        $media = new Media(hash('sha256', $seed), 'webp' . $seed, 400, 500, 'thumb', 384, 480, null, static::paris('2026-12-16 12:00'));
        $this->em->persist($media);
        $this->em->flush();

        return $media;
    }

    /** @return array{CommunityEvent, list<User>, list<int>} le concours, 5 candidats, leurs skins */
    private function contest(): array
    {
        $e = $this->event(V::SKIN);
        $users = [];
        $entries = [];
        foreach (['Velyria', 'Ondine', 'Brumaire', 'Tisonne', 'Corbalt'] as $pseudo) {
            $users[] = $u = $this->member($pseudo);
            $entries[] = $this->skins->submit($e, $u, $this->media($pseudo), 'Le skin de ' . $pseudo)->getId();
        }

        return [$e, $users, $entries];
    }

    public function testUploadRegistersReplacesAndWithdraws(): void
    {
        $e = $this->event(V::SKIN);
        $velyria = $this->member('Velyria');
        $entry = $this->skins->submit($e, $velyria, $this->media('a'), 'Archère des glaces');
        $registrations = $this->service(RegistrationService::class);
        $this->assertSame(V::REGISTERED, $registrations->find($e, $velyria)->getStatus(), 'déposer inscrit');

        $replaced = $this->skins->submit($e, $velyria, $this->media('b'), null);
        $this->assertSame($entry->getId(), $replaced->getId(), 'remplacer garde la même place');
        $this->assertSame(hash('sha256', 'b'), $replaced->getMedia()->getHash());

        $this->skins->withdraw($e, $velyria);
        $this->assertNull($this->skins->mine($e, $velyria));
        $this->assertSame(V::WITHDRAWN, $registrations->find($e, $velyria)->getStatus());

        $this->travel('2026-12-19 18:30');
        $this->expectEventError('registration_closed', fn () => $this->skins->submit($e, $velyria, $this->media('c'), null));
    }

    public function testVotingRules(): void
    {
        [$e, $users, $entries] = $this->contest();
        $voter = $users[0];

        $this->expectEventError('vote_closed', fn () => $this->skins->vote($e, $voter, $entries[1]));
        $this->travel('2026-12-20 10:00');

        $this->expectEventError('own_skin', fn () => $this->skins->vote($e, $voter, $entries[0]));
        $this->skins->vote($e, $voter, $entries[1]);
        $this->expectEventError('already_voted', fn () => $this->skins->vote($e, $voter, $entries[1]));
        $this->skins->vote($e, $voter, $entries[2]);
        $this->skins->vote($e, $voter, $entries[3]);
        $this->expectEventError('no_votes_left', fn () => $this->skins->vote($e, $voter, $entries[4]));
        $this->assertSame([$entries[1], $entries[2], $entries[3]], $this->skins->myVotes($e, $voter));

        // Retirer un vote libère une case.
        $this->skins->unvote($e, $voter, $entries[3]);
        $this->skins->vote($e, $voter, $entries[4]);

        // Un spectateur sans principal ne vote pas ; un skin exclu ne reçoit plus de vote.
        $sans = $this->makeUser('sans', ['ROLE_USER']);
        $this->em->flush();
        $this->expectEventError('no_character', fn () => $this->skins->vote($e, $sans, $entries[1]));
        $this->skins->judge($e, $entries[2], 0, 'Skin d\'un autre personnage', true);
        $this->expectEventError('disqualified', fn () => $this->skins->vote($e, $users[1], $entries[2]));

        $this->travel('2026-12-23 20:00');
        $this->expectEventError('vote_closed', fn () => $this->skins->vote($e, $users[1], $entries[3]));
        $this->expectEventError('vote_closed', fn () => $this->skins->unvote($e, $voter, $entries[1]));
    }

    public function testTallyWithPenaltyTiesAndExclusion(): void
    {
        [$e, $users, $entries] = $this->contest();
        $this->travel('2026-12-21 12:00');
        // Votes : skin 0 ← 3 ; skin 1 ← 3 ; skin 2 ← 2 ; skin 3 ← 1 ; skin 4 ← 0.
        $plan = [0 => [1, 2, 3], 1 => [0, 2], 2 => [0, 1, 3], 3 => [0, 1], 4 => [1, 2]];
        foreach ($plan as $voter => $targets) {
            foreach ($targets as $t) {
                $this->skins->vote($e, $users[$voter], $entries[$t]);
            }
        }
        $this->skins->judge($e, $entries[0], 1, 'Skin déjà présenté en novembre', false);
        $this->skins->judge($e, $entries[4], 0, 'Hors thème', true);

        $byEntry = array_column($this->skins->tally($e), null, 'entryId');
        // Skin 1 : 4 votes ; skin 2 : 3 ; skin 0 : 3 − 1 = 2 ; skin 3 : 2. Exclu : pas de place.
        $this->assertSame(4, $byEntry[$entries[1]]['net']);
        $this->assertSame(1, $byEntry[$entries[1]]['place']);
        $this->assertSame(2, $byEntry[$entries[2]]['place']);
        $this->assertSame(2, $byEntry[$entries[0]]['net']);
        $this->assertSame(3, $byEntry[$entries[0]]['place'], 'ex æquo avec le skin 3');
        $this->assertSame(3, $byEntry[$entries[3]]['place']);
        $this->assertNull($byEntry[$entries[4]]['place']);
        $this->assertTrue($byEntry[$entries[4]]['disqualified']);

        $this->expectEventError('invalid', fn () => $this->skins->judge($e, $entries[3], 2, null, false));
    }
}
