<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\Events\Team;
use App\Entity\User;
use App\Events\EventService;
use App\Events\EventVocabulary as V;
use App\Events\RegistrationService;
use App\Events\TeamRoster;
use App\Events\TeamService;

/**
 * Lot 12.1, étape 1 : les équipes (spec 12.1 § 2, § 4 et § 5, réponses du 17 décembre 2026).
 * Inscriptions ouvertes jusqu'au samedi 19 décembre 18 h 30 (EventsTestCase).
 */
class TeamServiceTest extends EventsTestCase
{
    private function teams(): TeamService
    {
        return $this->service(TeamService::class);
    }

    private function roster(): TeamRoster
    {
        return $this->service(TeamRoster::class);
    }

    private function teamEvent(string $formation = V::FREE, int $min = 2, int $max = 4, string $type = V::QUIZ, array $set = []): CommunityEvent
    {
        $e = $this->event($type, $set);
        $e->setParticipation(V::TEAM, $formation, $min, $max);
        $this->em->flush();

        return $e;
    }

    private function registration(CommunityEvent $e, User $user): ?Registration
    {
        return $this->service(RegistrationService::class)->find($e, $user);
    }

    /** @return list<string> les pseudos des membres, dans l'ordre d'arrivée */
    private function memberNames(Team $team): array
    {
        return array_map(fn (Registration $r) => $r->getCharacter()->getPseudo(), $this->roster()->members($team));
    }

    private function register(CommunityEvent $e, User $user, ?bool $present = null): Registration
    {
        $r = new Registration($e, $user, $this->main($user), V::REGISTERED, static::paris('2026-12-10 12:00'));
        $r->setPresent($present);
        $this->em->persist($r);
        $this->em->flush();

        return $r;
    }

    // ── Les réglages ───────────────────────────────────────────────────────────────────────────

    public function testSettingsLockOnceSomeoneIsRegistered(): void
    {
        $events = $this->service(EventService::class);
        $e = $this->event();
        $events->update($e, ['participation' => V::TEAM, 'teamFormation' => V::FREE, 'teamMin' => 2, 'teamMax' => 3]);
        $this->assertTrue($e->isFreeTeams());
        $this->assertSame([2, 3], [$e->getTeamMin(), $e->getTeamMax()]);

        $this->expectEventError('invalid', fn () => $events->update($e, ['teamMin' => 4]));
        $this->expectEventError('invalid', fn () => $events->update($e, ['teamMax' => 9]));

        $kaelith = $this->member('Kaelith');
        $this->teams()->create($e, $kaelith, null, null);
        $this->expectEventError('participation_locked', fn () => $events->update($e, ['participation' => V::INDIVIDUAL]));
        $this->expectEventError('participation_locked', fn () => $events->update($e, ['teamMax' => 4]));

        // Désinscrit : plus personne d'actif, on peut changer.
        $this->teams()->leave($e, $kaelith);
        $events->update($e, ['participation' => V::INDIVIDUAL]);
        $this->assertFalse($e->isTeam());
        $this->assertNull($e->getTeamFormation());
        $this->assertNull($e->getTeamMax());
    }

    public function testDrawSizeStillChangesWithRegistrations(): void
    {
        $events = $this->service(EventService::class);
        $e = $this->teamEvent(V::DRAW);
        $this->service(RegistrationService::class)->register($e, $this->member('Vorgan'), null);
        $events->update($e, ['teamMax' => 3]);
        $this->assertSame(3, $e->getTeamMax());
        $this->expectEventError('participation_locked', fn () => $events->update($e, ['teamFormation' => V::FREE]));
    }

    public function testPlacesCountTeamsInFreeAndPlayersInDraw(): void
    {
        $registrations = $this->service(RegistrationService::class);
        $free = $this->teamEvent(V::FREE, 1, 4, V::QUIZ, ['setCapacity' => 2]);
        $this->teams()->create($free, $this->member('Kaelith'), 'Les Bouftous', null);
        $team = $this->teams()->create($free, $this->member('Mirelune'), null, null);
        $this->assertTrue($registrations->isFull($free), 'deux équipes sur deux places');
        $this->expectEventError('no_team_slot', fn () => $this->teams()->create($free, $this->member('Velyria'), null, null));
        // Pas de liste d'attente d'équipes, mais on rejoint encore une équipe ouverte.
        $this->teams()->update($free, $team->getId(), $this->em->find(User::class, $team->getCaptain()->getId()), ['open' => true]);
        $this->teams()->join($free, $team->getId(), $this->member('Siisko'), null);
        $this->assertSame(['Mirelune', 'Siisko'], $this->memberNames($team));

        $draw = $this->teamEvent(V::DRAW, 2, 4, V::QUIZ, ['setCapacity' => 2]);
        $registrations->register($draw, $this->member('Azkar'), null);
        $registrations->register($draw, $this->member('Corbalt'), null);
        $this->assertSame(V::WAITLIST, $registrations->register($draw, $this->member('Tisonne'), null)->getStatus());
    }

    // ── Les équipes libres ─────────────────────────────────────────────────────────────────────

    public function testCreateRegistersTheCaptainWithTheirMain(): void
    {
        $e = $this->teamEvent();
        $kaelith = $this->member('Kaelith');
        $team = $this->teams()->create($e, $kaelith, '  Les Bouftous savants ', null);

        $this->assertSame('Les Bouftous savants', $team->getName());
        $this->assertSame(1, $team->getNumber());
        $this->assertTrue($team->isCaptain($kaelith));
        $this->assertFalse($team->isOpen(), 'sur invitation par défaut');
        $r = $this->registration($e, $kaelith);
        $this->assertSame(V::REGISTERED, $r->getStatus());
        $this->assertSame($team->getId(), $r->getTeam()->getId());
        $this->assertSame($this->main($kaelith)->getId(), $r->getCharacter()->getId());
        // Une équipe d'un seul membre attend ses coéquipiers.
        $this->assertSame(['state' => 'invite', 'size' => 1, 'missing' => 1, 'toSettle' => false], $this->teams()->state($team));

        $this->expectEventError('already_registered', fn () => $this->teams()->create($e, $kaelith, null, null));
        $this->expectEventError('team_required', fn () => $this->service(RegistrationService::class)->register($e, $this->member('Seul'), null));

        $noMain = $this->makeUser('sansperso', ['ROLE_USER']);
        $this->em->flush();
        $this->expectEventError('no_character', fn () => $this->teams()->create($e, $noMain, null, null));
    }

    public function testLotoTeamNeedsTheProspection(): void
    {
        $e = $this->teamEvent(V::FREE, 2, 4, V::LOTO);
        $this->expectEventError('invalid', fn () => $this->teams()->create($e, $this->member('Kaelith'), null, null));
        $team = $this->teams()->create($e, $this->member('Mirelune'), null, 329);
        $this->assertSame(329, $this->roster()->members($team)[0]->getProspection());
    }

    public function testInviteAcceptRefuse(): void
    {
        $e = $this->teamEvent(V::FREE, 2, 3);
        $kaelith = $this->member('Kaelith');
        $mirelune = $this->member('Mirelune');
        $velyria = $this->member('Velyria');
        $team = $this->teams()->create($e, $kaelith, null, null);

        $invite = $this->teams()->invite($e, $team->getId(), $kaelith, $mirelune->getId());
        $this->expectEventError('already_invited', fn () => $this->teams()->invite($e, $team->getId(), $kaelith, $mirelune->getId()));
        $this->expectEventError('forbidden', fn () => $this->teams()->invite($e, $team->getId(), $velyria, $mirelune->getId()));
        $this->assertCount(1, $this->roster()->invitesFor($e, $mirelune));

        $this->teams()->accept($e, $invite->getId(), $mirelune, null);
        $this->assertSame(['Kaelith', 'Mirelune'], $this->memberNames($team));
        $this->assertTrue($invite->getAccepted());
        $this->expectEventError('already_in_team', fn () => $this->teams()->invite($e, $team->getId(), $kaelith, $mirelune->getId()));
        $this->assertSame('invite', $this->teams()->state($team)['state']);
        $this->assertSame(0, $this->teams()->state($team)['missing']);

        $refused = $this->teams()->invite($e, $team->getId(), $kaelith, $velyria->getId());
        $this->teams()->refuse($e, $refused->getId(), $velyria);
        $this->assertFalse($refused->getAccepted());
        $this->assertNull($this->registration($e, $velyria));
        $this->expectEventError('invite_gone', fn () => $this->teams()->accept($e, $refused->getId(), $velyria, null));

        $noMain = $this->makeUser('sansperso', ['ROLE_USER']);
        $this->em->flush();
        $this->expectEventError('no_character', fn () => $this->teams()->invite($e, $team->getId(), $kaelith, $noMain->getId()));
    }

    public function testInvitesLapseWhenTheTeamFillsOrTheInviteeJoinsElsewhere(): void
    {
        $e = $this->teamEvent(V::FREE, 1, 2);
        $kaelith = $this->member('Kaelith');
        $vorgan = $this->member('Vorgan');
        $mirelune = $this->member('Mirelune');
        $velyria = $this->member('Velyria');
        $a = $this->teams()->create($e, $kaelith, 'A', null);
        $b = $this->teams()->create($e, $vorgan, 'B', null);

        $toMirelune = $this->teams()->invite($e, $a->getId(), $kaelith, $mirelune->getId());
        $toVelyria = $this->teams()->invite($e, $a->getId(), $kaelith, $velyria->getId());
        $fromB = $this->teams()->invite($e, $b->getId(), $vorgan, $mirelune->getId());

        // Mirelune entre dans A : l'invitation de B tombe ; A est pleine (2) : celle de Velyria aussi.
        $this->teams()->accept($e, $toMirelune->getId(), $mirelune, null);
        $this->em->refresh($fromB);
        $this->em->refresh($toVelyria);
        $this->assertFalse($fromB->isPending());
        $this->assertNull($fromB->getAccepted());
        $this->assertFalse($toVelyria->isPending());
        $this->assertSame('complete', $this->teams()->state($a)['state']);
        $this->expectEventError('team_full', fn () => $this->teams()->invite($e, $a->getId(), $kaelith, $velyria->getId()));
    }

    public function testJoinOnlyAnOpenTeamWithRoom(): void
    {
        $e = $this->teamEvent(V::FREE, 2, 2);
        $kaelith = $this->member('Kaelith');
        $mirelune = $this->member('Mirelune');
        $team = $this->teams()->create($e, $kaelith, null, null);
        $this->expectEventError('team_closed', fn () => $this->teams()->join($e, $team->getId(), $mirelune, null));

        $this->teams()->update($e, $team->getId(), $kaelith, ['open' => true, 'name' => 'La Table ronde']);
        $this->assertSame('open', $this->teams()->state($team)['state']);
        $this->teams()->join($e, $team->getId(), $mirelune, null);
        $this->assertSame('complete', $this->teams()->state($team)['state']);
        $this->expectEventError('team_full', fn () => $this->teams()->join($e, $team->getId(), $this->member('Velyria'), null));
    }

    public function testCaptainPassesWhenLeavingAndTheLastOneDissolves(): void
    {
        $e = $this->teamEvent(V::FREE, 2, 4, V::QUIZ, ['setCapacity' => 1]);
        $kaelith = $this->member('Kaelith');
        $mirelune = $this->member('Mirelune');
        $velyria = $this->member('Velyria');
        $team = $this->teams()->create($e, $kaelith, null, null);
        $this->teams()->update($e, $team->getId(), $kaelith, ['open' => true]);
        static::mockTime('2026-12-16 12:05:00 Europe/Paris');
        $this->teams()->join($e, $team->getId(), $mirelune, null);
        static::mockTime('2026-12-16 12:10:00 Europe/Paris');
        $this->teams()->join($e, $team->getId(), $velyria, null);

        // Le capitaine part : le plus ancien des restants (Mirelune) prend le rôle.
        $this->teams()->leave($e, $kaelith);
        $this->assertTrue($team->isCaptain($mirelune));
        $this->assertSame(V::WITHDRAWN, $this->registration($e, $kaelith)->getStatus());
        $this->assertNull($this->registration($e, $kaelith)->getTeam());

        // Passer le rôle, retirer un membre (désinscrit).
        $this->expectEventError('forbidden', fn () => $this->teams()->passCaptain($e, $team->getId(), $velyria, $velyria->getId()));
        $this->teams()->passCaptain($e, $team->getId(), $mirelune, $velyria->getId());
        $this->assertTrue($team->isCaptain($velyria));
        $this->teams()->removeMember($e, $team->getId(), $velyria, $mirelune->getId());
        $this->assertSame(V::WITHDRAWN, $this->registration($e, $mirelune)->getStatus());

        // La dernière sortie dissout l'équipe, qui libère sa place.
        $this->assertTrue($this->service(RegistrationService::class)->isFull($e));
        $this->teams()->leave($e, $velyria);
        $this->assertTrue($team->isDissolved());
        $this->assertFalse($this->service(RegistrationService::class)->isFull($e));
        $this->teams()->create($e, $this->member('Siisko'), null, null);
    }

    public function testAMemberCannotTouchAnotherTeam(): void
    {
        $e = $this->teamEvent();
        $kaelith = $this->member('Kaelith');
        $vorgan = $this->member('Vorgan');
        $a = $this->teams()->create($e, $kaelith, 'A', null);
        $this->teams()->create($e, $vorgan, 'B', null);
        $this->expectEventError('forbidden', fn () => $this->teams()->update($e, $a->getId(), $vorgan, ['name' => 'Piratée']));
        $this->expectEventError('forbidden', fn () => $this->teams()->removeMember($e, $a->getId(), $vorgan, $kaelith->getId()));
        $this->expectEventError('forbidden', fn () => $this->teams()->passCaptain($e, $a->getId(), $vorgan, $vorgan->getId()));
        $this->assertSame('A', $a->getName());
    }

    public function testNothingChangesForMembersAfterTheClosure(): void
    {
        $e = $this->teamEvent();
        $kaelith = $this->member('Kaelith');
        $mirelune = $this->member('Mirelune');
        $team = $this->teams()->create($e, $kaelith, null, null);
        $invite = $this->teams()->invite($e, $team->getId(), $kaelith, $mirelune->getId());

        $this->travel('2026-12-19 19:00');
        $this->expectEventError('registration_closed', fn () => $this->teams()->create($e, $this->member('Velyria'), null, null));
        $this->expectEventError('registration_closed', fn () => $this->teams()->accept($e, $invite->getId(), $mirelune, null));
        $this->expectEventError('registration_closed', fn () => $this->teams()->leave($e, $kaelith));
        $this->expectEventError('registration_closed', fn () => $this->teams()->invite($e, $team->getId(), $kaelith, $mirelune->getId()));

        // Seule et sous le minimum : « à régler ».
        $this->assertTrue($this->teams()->state($team)['toSettle']);
        $this->assertTrue($this->teams()->needsSettling($e));
    }

    // ── L'animateur ────────────────────────────────────────────────────────────────────────────

    public function testTheAnimatorRegistersAMemberInTheTeamTheyWant(): void
    {
        $e = $this->teamEvent(V::FREE, 2, 3);
        $kaelith = $this->member('Kaelith');
        $team = $this->teams()->create($e, $kaelith, null, null); // sur invitation
        $this->travel('2026-12-19 19:00'); // même après la clôture

        $mirelune = $this->member('Mirelune');
        $this->teams()->adminRegister($e, $mirelune, $team->getId(), null);
        $this->assertSame(['Kaelith', 'Mirelune'], $this->memberNames($team));

        $own = $this->teams()->adminRegister($e, $this->member('Vorgan'), null, null, 'Les Wabbits');
        $this->assertSame('Les Wabbits', $own->getName());
        $this->assertSame(2, $own->getNumber());

        $this->expectEventError('team_required', fn () => $this->service(RegistrationService::class)->adminRegister($e, $this->member('Seul'), null));
        $this->expectEventError('already_registered', fn () => $this->teams()->adminRegister($e, $mirelune, $own->getId(), null));
    }

    public function testComposeMovesMembersAndDissolveLeavesThemToPlace(): void
    {
        $e = $this->teamEvent(V::FREE, 2, 3);
        $kaelith = $this->member('Kaelith');
        $vorgan = $this->member('Vorgan');
        $mirelune = $this->member('Mirelune');
        $a = $this->teams()->create($e, $kaelith, 'A', null);
        $b = $this->teams()->create($e, $vorgan, 'B', null);
        $this->teams()->adminRegister($e, $mirelune, $b->getId(), null);

        // Vorgan (capitaine de B) passe dans A : B garde Mirelune, qui devient capitaine.
        $this->teams()->compose($e, $a->getId(), [$kaelith->getId(), $vorgan->getId()]);
        $this->assertSame(['Kaelith', 'Vorgan'], $this->memberNames($a));
        $this->assertSame(['Mirelune'], $this->memberNames($b));
        $this->assertTrue($b->isCaptain($mirelune));
        $this->expectEventError('team_full', fn () => $this->teams()->compose($e, $a->getId(), [$kaelith->getId(), $vorgan->getId(), $mirelune->getId(), 999]));

        $this->teams()->adminUpdate($e, $a->getId(), ['captainUserId' => $vorgan->getId(), 'name' => 'Krosmoz Academy']);
        $this->assertTrue($a->isCaptain($vorgan));
        $this->expectEventError('not_found', fn () => $this->teams()->adminUpdate($e, $a->getId(), ['captainUserId' => $mirelune->getId()]));

        $this->teams()->dissolve($e, $b->getId());
        $this->assertTrue($b->isDissolved());
        $this->assertSame(V::REGISTERED, $this->registration($e, $mirelune)->getStatus());
        $this->assertNull($this->registration($e, $mirelune)->getTeam());
        $this->assertCount(1, $this->teams()->unplaced($e));
        $this->travel('2026-12-19 19:00');
        $this->assertTrue($this->teams()->needsSettling($e), 'un inscrit sans équipe');
    }

    // ── Le tirage au sort ──────────────────────────────────────────────────────────────────────

    /** @return list<int> les tailles des équipes tirées, de la plus grande à la plus petite */
    private function drawSizes(int $presents, int $max, int $absents = 0): array
    {
        $e = $this->teamEvent(V::DRAW, 2, $max);
        for ($i = 0; $i < $presents; $i++) {
            $this->register($e, $this->member(sprintf('P%d-%d-%d', $presents, $max, $i)));
        }
        for ($i = 0; $i < $absents; $i++) {
            $this->register($e, $this->member(sprintf('A%d-%d-%d', $presents, $max, $i)), false);
        }
        $this->travel('2026-12-20 21:00');
        ['teams' => $teams] = $this->teams()->draw($e);
        $sizes = [];
        foreach ($teams as $team) {
            $members = $this->roster()->members($team);
            $sizes[] = count($members);
            $this->assertContains($team->getCaptain()->getId(), array_map(fn (Registration $r) => $r->getUser()->getId(), $members), 'le capitaine est dans son équipe');
            foreach ($members as $r) {
                $this->assertNotFalse($r->getPresent(), 'seulement les présents');
            }
            $this->assertNull($team->getName());
        }
        rsort($sizes);
        $this->travel('2026-12-16 12:00');

        return $sizes;
    }

    public function testDrawBalancesTheTeams(): void
    {
        $this->assertSame([4, 4, 4, 4], $this->drawSizes(16, 4));
        $this->assertSame([3, 3, 3, 3, 2, 2], $this->drawSizes(16, 3));
        $this->assertSame([3, 3, 3, 3, 2], $this->drawSizes(14, 3, 2));
    }

    public function testDrawOnlyAfterTheClosureAndRedrawReplaces(): void
    {
        $e = $this->teamEvent(V::DRAW, 2, 2);
        foreach (['Azkar', 'Corbalt', 'Tisonne'] as $pseudo) {
            $this->register($e, $this->member($pseudo));
        }
        $this->expectEventError('registration_open', fn () => $this->teams()->draw($e));
        $this->expectEventError('not_free_teams', fn () => $this->teams()->create($e, $this->member('Libre'), null, null));

        $this->travel('2026-12-19 19:00');
        $first = $this->teams()->draw($e);
        $this->assertCount(2, $first['teams']);
        $this->assertCount(1, $first['short'], '3 joueurs en équipes de 2 : une équipe d\'un seul');
        $second = $this->teams()->draw($e);
        $this->assertCount(2, $this->roster()->teams($e, true), 'le tirage précédent est remplacé');
        $this->assertSame([1, 2], array_map(fn (Team $t) => $t->getNumber(), $second['teams']));

        $this->teams()->announce($e);
        $this->assertNotNull($e->getTeamsAnnouncedAt());
        $this->expectEventError('already_announced', fn () => $this->teams()->announce($e));
    }
}
