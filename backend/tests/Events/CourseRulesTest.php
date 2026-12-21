<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\Events\Result;
use App\Entity\Events\Team;
use App\Entity\User;
use App\Events\CourseService;
use App\Events\EventVocabulary as V;
use App\Events\RegistrationService;
use App\Events\ResultsService;
use App\Events\TeamService;
use App\Events\TeamView;

/**
 * Lot 12.2, étape 1d : la course branchée sur les lots 12 et 12.1 (spec 12.2 § 3).
 * - Les résultats : préremplis par le classement de la course, en individuel comme au lot 12 et
 *   par équipes comme au lot 12.1 (points de la place pour chacun, gain de l'équipe partagé).
 * - Un volontaire ne peut pas être inscrit ; après le top départ, présents et équipes sont figés.
 */
class CourseRulesTest extends EventsTestCase
{
    private function courses(): CourseService
    {
        return $this->service(CourseService::class);
    }

    private function results(): ResultsService
    {
        return $this->service(ResultsService::class);
    }

    private function register(CommunityEvent $e, User $user, ?Team $team = null, ?bool $present = null): Registration
    {
        $r = new Registration($e, $user, $this->main($user), V::REGISTERED, static::paris('2026-12-10 12:00'));
        $r->setTeam($team)->setPresent($present);
        $this->em->persist($r);
        $this->em->flush();

        return $r;
    }

    private function steps(CommunityEvent $e, User $holder): void
    {
        $this->courses()->saveSteps($e, array_map(fn (array $s) => [
            'characterName' => $s[0], 'clue' => 'Indice ' . $s[0], 'password' => $s[1], 'holderId' => $holder->getId(),
            'backupClue' => 'Secours', 'zone' => 'Zone',
        ], [['Lord-Julietta', 'Babord'], ['Paranoia', 'Ombre'], ['Graveyard', 'Requiem']]));
    }

    // ── Les volontaires ───────────────────────────────────────────────────────────────────────

    public function testAHelperCannotRegisterNorBeInvitedNorBeAdded(): void
    {
        $e = $this->event(V::ORIENTATION);
        $ontas = $this->member('Ontas');
        $this->courses()->offerHelp($e, $ontas);
        $this->expectEventError('helper', fn () => $this->service(RegistrationService::class)->register($e, $ontas, null));
        $this->expectEventError('helper', fn () => $this->service(RegistrationService::class)->adminRegister($e, $ontas, null));

        $free = $this->event(V::ORIENTATION);
        $free->setParticipation(V::TEAM, V::FREE, 2, 2);
        $this->em->flush();
        $this->courses()->offerHelp($free, $ontas);
        $teams = $this->service(TeamService::class);
        $this->expectEventError('helper', fn () => $teams->create($free, $ontas, null, null));
        $lezec = $this->member('Lezec');
        $team = $teams->create($free, $lezec, null, null);
        $this->expectEventError('helper', fn () => $teams->invite($free, $team->getId(), $lezec, $ontas->getId()));
        $this->expectEventError('helper', fn () => $teams->adminRegister($free, $ontas, $team->getId(), null));
        $this->assertSame([], array_filter($this->service(TeamView::class)->invitable($free, $lezec, 'Ontas'), fn ($p) => $p['userId'] === $ontas->getId()));
        $vincent = $this->member('Vincent');
        $this->assertSame([$vincent->getId()], array_column($this->service(TeamView::class)->invitable($free, $lezec, ''), 'userId'), 'le membre libre est invitable, le volontaire non');

        // Ailleurs, rien ne change : un volontaire d'une course s'inscrit à un quiz.
        $this->service(RegistrationService::class)->register($this->event(V::QUIZ), $ontas, null);
    }

    // ── Après le top départ ───────────────────────────────────────────────────────────────────

    public function testPresentsAndTeamsAreFrozenOnceTheCourseStarts(): void
    {
        $e = $this->event(V::ORIENTATION);
        $e->setParticipation(V::TEAM, V::DRAW, 2, 2);
        $this->em->flush();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $this->steps($e, $pierrick);
        $people = [$this->member('Lezec'), $this->member('Siisko'), $this->member('RaifQa'), $this->member('Cheaker')];
        $teamA = new Team($e, 1, null, $people[0], static::paris('2026-12-19 20:00'));
        $teamB = new Team($e, 2, null, $people[2], static::paris('2026-12-19 20:00'));
        $this->em->persist($teamA);
        $this->em->persist($teamB);
        foreach ($people as $i => $p) {
            $this->register($e, $p, $i < 2 ? $teamA : $teamB);
        }
        $this->travel('2026-12-20 21:00');
        $registrations = $this->service(RegistrationService::class);
        $teams = $this->service(TeamService::class);
        $registrations->setPresent($e, $people[3], true); // avant : permis
        $this->courses()->start($e, $pierrick);

        $this->expectEventError('course_started', fn () => $registrations->setPresent($e, $people[3], false));
        $this->expectEventError('course_started', fn () => $registrations->adminRemove($e, $people[3]));
        $this->expectEventError('course_started', fn () => $registrations->adminRegister($e, $this->member('Retard'), null));
        $this->expectEventError('course_started', fn () => $teams->compose($e, $teamA->getId(), [$people[0]->getId(), $people[2]->getId()]));
        $this->expectEventError('course_started', fn () => $teams->dissolve($e, $teamB->getId()));
        $this->expectEventError('course_started', fn () => $teams->draw($e));
        // Le capitaine peut encore changer (déconnexion) : c'est lui qui déclare l'abandon.
        $teams->adminUpdate($e, $teamA->getId(), ['captainUserId' => $people[1]->getId()]);
        $this->assertSame($people[1]->getId(), $teamA->getCaptain()->getId());
    }

    // ── Les résultats ─────────────────────────────────────────────────────────────────────────

    public function testIndividualResultsComeFromTheCourseRanking(): void
    {
        $e = $this->event(V::ORIENTATION, ['setPotKamas' => 10000000]);
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $this->steps($e, $pierrick);
        [$a, $b, $c, $d] = [$this->member('Rapide'), $this->member('Lent'), $this->member('Bloque'), $this->member('Abandon')];
        foreach ([$a, $b, $c, $d] as $m) {
            $this->register($e, $m);
        }
        $this->register($e, $this->member('Absent'), null, false);
        $this->travel('2026-12-20 21:00');
        $this->courses()->start($e, $pierrick);

        $this->travel('2026-12-20 21:12');
        $this->courses()->seeBackup($e, $b);
        foreach ([$a, $b, $c] as $m) {
            $this->courses()->code($e, $m, 'babord');
        }
        $this->travel('2026-12-20 21:30');
        $this->courses()->code($e, $a, 'ombre');
        $this->courses()->code($e, $a, 'requiem');
        $this->travel('2026-12-20 21:40');
        $this->courses()->code($e, $b, 'ombre');
        $this->courses()->code($e, $b, 'requiem');
        $this->courses()->abandon($e, $d);

        $before = $this->results()->proposal($e);
        $this->assertSame([null, null, null, null], array_column($before, 'place'), 'rien avant « Terminer la course »');

        $this->courses()->finish($e, $pierrick);
        $proposal = $this->results()->proposal($e);
        $this->assertSame([$a->getId(), $b->getId(), $c->getId(), $d->getId()], array_column($proposal, 'userId'));
        $this->assertSame([1, 2, 3, 4], array_column($proposal, 'place'));
        $this->assertSame([30, 23, 20, 17], array_column($proposal, 'points'));
        $this->assertSame([5000000, 3000000, 2000000, null], array_column($proposal, 'proposedKamas'));
        $this->assertSame(['30:00 · sans aide', '40:00 · indice de secours', '1 étape sur 3 · sans aide', '0 étape sur 3 · abandon · sans aide'], array_column($proposal, 'note'));

        // Publier sans rien saisir garde le classement et les notes.
        $this->results()->close($e);
        $saved = $this->em->getRepository(Result::class)->findBy(['event' => $e], ['place' => 'ASC']);
        $this->assertCount(4, $saved, 'l\'absent n\'a pas de résultat');
        $this->assertSame('30:00 · sans aide', $saved[0]->getNote());
        $this->assertSame(5000000, $saved[0]->getKamasWon());
    }

    public function testTeamResultsGiveEachMemberThePlaceAndAShare(): void
    {
        $e = $this->event(V::ORIENTATION, ['setPotKamas' => 10000000]);
        $e->setParticipation(V::TEAM, V::DRAW, 2, 2);
        $this->em->flush();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $this->steps($e, $pierrick);
        $people = [$this->member('Lezec'), $this->member('Siisko'), $this->member('RaifQa'), $this->member('Cheaker')];
        $teamA = new Team($e, 1, null, $people[0], static::paris('2026-12-19 20:00'));
        $teamB = new Team($e, 2, null, $people[2], static::paris('2026-12-19 20:00'));
        $this->em->persist($teamA);
        $this->em->persist($teamB);
        foreach ($people as $i => $p) {
            $this->register($e, $p, $i < 2 ? $teamA : $teamB);
        }
        $this->travel('2026-12-20 21:00');
        $this->courses()->start($e, $pierrick);
        $this->travel('2026-12-20 21:36:04');
        foreach (['babord', 'ombre', 'requiem'] as $code) {
            $this->courses()->code($e, $people[3], $code);
        }
        $this->courses()->finish($e, $pierrick);

        $proposal = $this->results()->proposal($e);
        $this->assertSame([$teamB->getId(), $teamA->getId()], array_column($proposal, 'teamId'));
        $this->assertSame([1, 2], array_column($proposal, 'place'));
        $this->assertSame([5000000, 3000000], array_column($proposal, 'proposedKamas'));
        $this->assertSame([2500000, 1500000], array_column($proposal, 'share'));
        $this->assertSame('36:04 · sans aide', $proposal[0]['note']);

        $this->results()->close($e);
        $byUser = [];
        foreach ($this->em->getRepository(Result::class)->findBy(['event' => $e]) as $r) {
            $byUser[$r->getUser()->getId()] = $r;
        }
        foreach ([[2, 1, 30, 2500000], [3, 1, 30, 2500000], [0, 2, 23, 1500000], [1, 2, 23, 1500000]] as [$i, $place, $points, $kamas]) {
            $this->assertSame($place, $byUser[$people[$i]->getId()]->getPlace());
            $this->assertSame($points, $byUser[$people[$i]->getId()]->getPoints());
            $this->assertSame($kamas, $byUser[$people[$i]->getId()]->getKamasWon());
            $this->assertSame($i < 2 ? $teamA->getId() : $teamB->getId(), $byUser[$people[$i]->getId()]->getTeam()->getId());
        }
        $this->assertSame(5000000, $teamB->getKamasWon());
    }

    public function testBeyondTheTenthPlaceOnlyTheParticipationCounts(): void
    {
        $e = $this->event(V::ORIENTATION);
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $this->steps($e, $pierrick);
        $members = [];
        for ($i = 1; $i <= 11; $i++) {
            $members[] = $m = $this->member('Coureur' . $i);
            $this->register($e, $m);
        }
        $this->travel('2026-12-20 21:00');
        $this->courses()->start($e, $pierrick);
        foreach ($members as $i => $m) {
            $this->travel(sprintf('2026-12-20 21:%02d', 10 + $i));
            $this->courses()->code($e, $m, 'babord');
        }
        $this->courses()->finish($e, $pierrick);
        $proposal = $this->results()->proposal($e);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, null], array_column($proposal, 'place'));
        $this->assertSame(5, $proposal[10]['points']);
    }
}
