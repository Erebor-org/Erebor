<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\CourseCheckpoint;
use App\Entity\Events\CourseLog;
use App\Entity\Events\CourseRunner;
use App\Entity\Events\Registration;
use App\Entity\Events\Team;
use App\Entity\User;
use App\Events\CoursePassword;
use App\Events\CourseQueries;
use App\Events\CourseService;
use App\Events\EventVocabulary as V;

/**
 * Lot 12.2, étape 1c : la course d'orientation (spec 12.2 § 2 et § 3, réponses du 17 décembre).
 * Inscriptions closes le samedi 19 décembre à 18 h 30, début le dimanche 20 à 21 h (EventsTestCase).
 */
class CourseServiceTest extends EventsTestCase
{
    private function courses(): CourseService
    {
        return $this->service(CourseService::class);
    }

    private function queries(): CourseQueries
    {
        return $this->service(CourseQueries::class);
    }

    private function course(bool $teams = false): CommunityEvent
    {
        $e = $this->event(V::ORIENTATION);
        if ($teams) {
            $e->setParticipation(V::TEAM, V::DRAW, 2, 2);
            $this->em->flush();
        }

        return $e;
    }

    private function register(CommunityEvent $e, User $user, ?bool $present = null, ?Team $team = null): Registration
    {
        $r = new Registration($e, $user, $this->main($user), V::REGISTERED, static::paris('2026-12-10 12:00'));
        $r->setPresent($present)->setTeam($team);
        $this->em->persist($r);
        $this->em->flush();

        return $r;
    }

    private function team(CommunityEvent $e, int $number, User ...$members): Team
    {
        $team = new Team($e, $number, null, $members[0], static::paris('2026-12-19 20:00'));
        $this->em->persist($team);
        foreach ($members as $member) {
            $this->register($e, $member, null, $team);
        }

        return $team;
    }

    /** Trois étapes (la dernière est l'arrivée), tenues par $holder. */
    private function steps(CommunityEvent $e, User $holder): array
    {
        $row = fn (string $n, string $password) => [
            'characterName' => 'Perso-' . $n, 'holderId' => $holder->getId(), 'mapX' => 1, 'mapY' => -2,
            'place' => 'Lieu ' . $n, 'clue' => 'Indice ' . $n, 'backupClue' => 'Secours ' . $n, 'zone' => 'Zone ' . $n,
            'answer' => 'Réponse ' . $n, 'password' => $password,
        ];

        return $this->courses()->saveSteps($e, [$row('Un', 'Rouleau'), $row('Deux', 'Ménottes'), $row('Trois', 'Requiem')]);
    }

    private function current(CourseRunner $runner): ?CourseCheckpoint
    {
        return $this->queries()->current($runner);
    }

    /** @return list<string> */
    private function names(array $steps): array
    {
        return array_map(fn ($s) => $s->getCharacterName(), $steps);
    }

    // ── Les mots de passe ─────────────────────────────────────────────────────────────────────

    public function testPasswordsIgnoreCaseAccentsSpacesAndPunctuation(): void
    {
        foreach (['Rouleau', 'rouleau', 'ROULEAU !', ' rou-leau ', 'Roûleau.'] as $typed) {
            $this->assertTrue(CoursePassword::matches('Rouleau', $typed), $typed);
        }
        $this->assertTrue(CoursePassword::matches('Ménottes', 'MENOTTES'));
        $this->assertFalse(CoursePassword::matches('Rouleau', 'Rouleaux'));
        $this->assertFalse(CoursePassword::matches('Rouleau', '!!!'));
        $this->assertFalse(CoursePassword::matches(null, 'rouleau'));
    }

    // ── Les volontaires ───────────────────────────────────────────────────────────────────────

    public function testHelpersOfferUntilTheClosingAndNeverRun(): void
    {
        $e = $this->course();
        $ontas = $this->member('Ontas');
        $this->courses()->offerHelp($e, $ontas);
        $this->courses()->offerHelp($e, $ontas); // deux fois : sans effet
        $this->assertTrue($this->queries()->isHelper($e, $ontas));
        $this->assertCount(1, $this->queries()->helpers($e));
        $this->courses()->withdrawHelp($e, $ontas);
        $this->assertFalse($this->queries()->isHelper($e, $ontas));

        $runner = $this->member('Lezec');
        $this->register($e, $runner);
        $this->expectEventError('already_registered', fn () => $this->courses()->offerHelp($e, $runner));

        $quiz = $this->event(V::QUIZ);
        $this->expectEventError('not_found', fn () => $this->courses()->offerHelp($quiz, $ontas));

        $this->travel('2026-12-19 19:00');
        $this->expectEventError('registration_closed', fn () => $this->courses()->offerHelp($e, $ontas));
    }

    public function testAHelperWhoHoldsAStepCannotWithdraw(): void
    {
        $e = $this->course();
        $ontas = $this->member('Ontas');
        $this->courses()->offerHelp($e, $ontas);
        $this->steps($e, $ontas);
        $this->expectEventError('holds_step', fn () => $this->courses()->withdrawHelp($e, $ontas));
    }

    // ── Les étapes ───────────────────────────────────────────────────────────────────────────

    public function testStepsAreSavedReorderedAndHeldByHelpersOrManagers(): void
    {
        $e = $this->course();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        [$one, $two, $three] = $this->steps($e, $pierrick);
        $this->assertSame([1, 2, 3], [$one->getPosition(), $two->getPosition(), $three->getPosition()]);

        // Réordonner et retirer : les étapes gardent leur id.
        $steps = $this->courses()->saveSteps($e, [
            ['id' => $three->getId(), 'characterName' => 'Perso-Trois', 'holderId' => $pierrick->getId(), 'password' => 'Requiem', 'clue' => 'Indice Trois'],
            ['id' => $one->getId(), 'characterName' => 'Perso-Un', 'holderId' => $pierrick->getId(), 'password' => 'Rouleau', 'clue' => 'Indice Un'],
        ]);
        $this->assertSame(['Perso-Trois', 'Perso-Un'], $this->names($steps));
        $this->assertSame([$three->getId(), $one->getId()], array_map(fn ($s) => $s->getId(), $steps));
        $this->assertSame([1, 2], array_map(fn ($s) => $s->getPosition(), $steps));
        $this->assertNull($steps[0]->getMapX(), 'des champs absents sont vidés');

        $lambda = $this->member('Lambda');
        $this->expectEventError('invalid', fn () => $this->courses()->saveSteps($e, [['characterName' => 'X', 'holderId' => $lambda->getId()]]));
        $this->expectEventError('invalid', fn () => $this->courses()->saveSteps($e, [['characterName' => '']]));
        $this->expectEventError('invalid', fn () => $this->courses()->saveSteps($e, [['characterName' => 'X', 'mapX' => 3]]));
        $this->expectEventError('invalid', fn () => $this->courses()->saveSteps($e, [['characterName' => 'X', 'password' => '?!']]));
        $this->expectEventError('invalid', fn () => $this->courses()->saveSteps($e, [['id' => 999999, 'characterName' => 'X']]));
        $this->expectEventError('invalid', fn () => $this->courses()->saveSteps($e, array_fill(0, V::COURSE_STEPS_MAX + 1, ['characterName' => 'X'])));
    }

    public function testAfterTheStartOnlyTextsHolderAndPasswordChange(): void
    {
        $e = $this->course();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        [$one, $two, $three] = $this->steps($e, $pierrick);
        $this->register($e, $this->member('Lezec'));
        $this->travel('2026-12-20 21:00');
        $this->courses()->start($e, $pierrick);

        $rows = fn (array $order) => array_map(fn ($s) => ['id' => $s->getId(), 'characterName' => $s->getCharacterName(), 'holderId' => $pierrick->getId(), 'clue' => 'Nouvel indice', 'password' => 'Autre'], $order);
        $this->expectEventError('course_started', fn () => $this->courses()->saveSteps($e, $rows([$two, $one, $three])));
        $this->expectEventError('course_started', fn () => $this->courses()->saveSteps($e, $rows([$one, $two])));

        $steps = $this->courses()->saveSteps($e, $rows([$one, $two, $three]));
        $this->assertSame('Nouvel indice', $steps[0]->getClue());
        $this->assertSame('Autre', $steps[1]->getPassword());
        $this->expectEventError('course_started', fn () => $this->courses()->updateSettings($e, ['shiftedStarts' => true]));
        $this->courses()->updateSettings($e, ['backupAfterMin' => 15, 'livePublic' => false]);
        $this->assertSame(15, $e->getBackupAfterMin());
        $this->assertFalse($e->isCourseLivePublic());
        $this->expectEventError('invalid', fn () => $this->courses()->updateSettings($e, ['zoneAfterMin' => 500]));
    }

    // ── Le top départ ────────────────────────────────────────────────────────────────────────

    public function testTheStartIsRefusedWhenSomethingIsMissing(): void
    {
        $e = $this->course();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $start = fn () => $this->courses()->start($e, $pierrick);

        $this->steps($e, $pierrick);
        $this->register($e, $this->member('Lezec'));
        $this->expectEventError('registration_open', $start);

        $this->travel('2026-12-20 20:55');
        $this->courses()->saveSteps($e, [['characterName' => 'Seul', 'holderId' => $pierrick->getId(), 'password' => 'Mot']]);
        $this->expectEventError('course_not_ready', $start); // pas d'indice

        $this->courses()->saveSteps($e, [['characterName' => 'Seul', 'clue' => 'Indice', 'password' => 'Mot']]);
        $this->expectEventError('course_not_ready', $start); // pas de donneur

        $this->courses()->saveSteps($e, []);
        $this->expectEventError('course_not_ready', $start); // pas d'étape

        // Le donneur ne court pas.
        $this->courses()->saveSteps($e, [['characterName' => 'Seul', 'clue' => 'Indice', 'password' => 'Mot', 'holderId' => $pierrick->getId()]]);
        $this->register($e, $pierrick);
        $this->expectEventError('holder_runs', $start);
    }

    public function testTheStartNeedsRunners(): void
    {
        $e = $this->course();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $this->steps($e, $pierrick);
        $this->register($e, $this->member('Absent'), false);
        $this->travel('2026-12-20 21:00');
        $this->expectEventError('no_runner', fn () => $this->courses()->start($e, $pierrick));
    }

    public function testIndividualRunnersAreTheMembersPresentAtTheStart(): void
    {
        $e = $this->course();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $this->steps($e, $pierrick);
        $lezec = $this->member('Lezec');
        $siisko = $this->member('Siisko');
        $this->register($e, $lezec, true);
        $this->register($e, $siisko); // non pointé : présent
        $this->register($e, $this->member('Absent'), false);
        $this->assertSame([], $this->queries()->runners($e), 'aucun coureur avant le top départ');

        $this->travel('2026-12-20 21:00');
        $runners = $this->courses()->start($e, $pierrick);
        $this->assertCount(2, $runners);
        $this->assertSame([$lezec->getId(), $siisko->getId()], array_map(fn (CourseRunner $r) => $r->getUser()->getId(), $runners));
        $this->assertNull($runners[0]->getTeam());
        $this->assertEquals(static::paris('2026-12-20 21:00'), $e->getCourseStartedAt());
        foreach ($runners as $runner) {
            $this->assertSame(0, $runner->getStartOffset());
            $this->assertSame('Perso-Un', $this->current($runner)->getStep()->getCharacterName());
            $this->assertEquals(static::paris('2026-12-20 21:00'), $this->current($runner)->getStartedAt());
        }
        $this->assertSame($runners[0], $this->queries()->runnerOf($e, $lezec));
        $this->expectEventError('course_started', fn () => $this->courses()->start($e, $pierrick));
    }

    public function testShiftedStartsAreDealtInTurn(): void
    {
        $e = $this->course();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $this->steps($e, $pierrick); // 2 étapes intermédiaires
        $this->courses()->updateSettings($e, ['shiftedStarts' => true]);
        foreach (['A', 'B', 'C'] as $name) {
            $this->register($e, $this->member('Coureur' . $name));
        }
        $this->travel('2026-12-20 21:00');
        $runners = $this->courses()->start($e, $pierrick);
        $this->assertSame([0, 1, 0], array_map(fn (CourseRunner $r) => $r->getStartOffset(), $runners));
        $this->assertSame(['Perso-Un', 'Perso-Deux', 'Perso-Un'], array_map(fn ($r) => $this->current($r)->getStep()->getCharacterName(), $runners));
    }

    public function testTeamRunnersAreTheTeamsAndTheyMustBeSettled(): void
    {
        $e = $this->course(true);
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $this->steps($e, $pierrick);
        $lezec = $this->member('Lezec');
        $siisko = $this->member('Siisko');
        $teamA = $this->team($e, 1, $lezec, $siisko);
        $raif = $this->member('RaifQa');
        $loose = $this->register($e, $raif);
        $this->travel('2026-12-20 21:00');

        $this->expectEventError('teams_unsettled', fn () => $this->courses()->start($e, $pierrick));

        $teamB = new Team($e, 2, null, $raif, static::paris('2026-12-20 20:00'));
        $this->em->persist($teamB);
        $loose->setTeam($teamB);
        $this->em->flush();
        $this->expectEventError('team_short', fn () => $this->courses()->start($e, $pierrick)); // 1 sur 2

        $cheaker = $this->member('Cheaker');
        $this->register($e, $cheaker, null, $teamB);
        $dissolved = new Team($e, 3, null, null, static::paris('2026-12-20 20:00'));
        $dissolved->dissolve(static::paris('2026-12-20 20:30'));
        $this->em->persist($dissolved);
        $this->em->flush();

        $runners = $this->courses()->start($e, $pierrick);
        $this->assertSame([$teamA->getId(), $teamB->getId()], array_map(fn (CourseRunner $r) => $r->getTeam()->getId(), $runners));
        $this->assertNull($runners[0]->getUser());
        $this->assertSame($runners[0], $this->queries()->runnerOf($e, $siisko), 'tout membre présent de l\'équipe court');
        $this->assertSame(['Lezec', 'Siisko'], array_map(fn (Registration $r) => $r->getCharacter()->getPseudo(), $this->queries()->members($runners[0])));
        $this->assertNull($this->queries()->runnerOf($e, $pierrick));
    }

    // ── La validation ────────────────────────────────────────────────────────────────────────

    /** @return array{0: CommunityEvent, 1: User, 2: list<CourseRunner>, 3: list<User>} */
    private function startedTeams(): array
    {
        $e = $this->course(true);
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $this->steps($e, $pierrick);
        $people = [$this->member('Lezec'), $this->member('Siisko'), $this->member('RaifQa'), $this->member('Cheaker')];
        $this->team($e, 1, $people[0], $people[1]);
        $this->team($e, 2, $people[2], $people[3]);
        $this->travel('2026-12-20 21:00');
        $runners = $this->courses()->start($e, $pierrick);

        return [$e, $pierrick, $runners, $people];
    }

    public function testAnyTeamMemberTypesThePasswordOfTheCurrentStepOnly(): void
    {
        [$e, , [$teamA], [$lezec, $siisko, $raif]] = $this->startedTeams();

        $this->travel('2026-12-20 21:12');
        $this->expectEventError('wrong_code', fn () => $this->courses()->code($e, $siisko, 'Ménottes')); // le mot de passe de l'étape suivante
        $this->assertSame(1, $this->current($teamA)->getFailedAttempts());

        $out = $this->courses()->code($e, $siisko, '  ROULEAU ! ');
        $this->assertSame('Perso-Deux', $out['next']->getCharacterName());
        $this->assertFalse($out['finished']);
        $first = $this->queries()->checkpoints($teamA)[0];
        $this->assertEquals(static::paris('2026-12-20 21:12'), $first->getValidatedAt());
        $this->assertSame(V::CODE, $first->getMethod());
        $this->assertSame($siisko->getId(), $first->getValidatedBy()->getId());
        $this->assertEquals(static::paris('2026-12-20 21:12'), $this->current($teamA)->getStartedAt());

        $this->expectEventError('not_found', fn () => $this->courses()->code($e, $this->member('Spectateur'), 'Ménottes'));
        $this->expectEventError('invalid', fn () => $this->courses()->code($e, $lezec, '   '));
        $this->assertGreaterThan(0, $e->getCourseVersion());
    }

    public function testFiveWrongPasswordsAMinuteAndTheTeamWaits(): void
    {
        [$e, , [$teamA], [$lezec, $siisko]] = $this->startedTeams();
        for ($i = 0; $i < V::COURSE_CODE_TRIES; $i++) {
            $this->expectEventError('wrong_code', fn () => $this->courses()->code($e, $i % 2 ? $lezec : $siisko, 'faux' . $i));
        }
        $error = $this->expectEventError('too_many', fn () => $this->courses()->code($e, $lezec, 'Rouleau'));
        $this->assertSame(429, $error->status());
        $this->assertSame(V::COURSE_CODE_TRIES, $this->current($teamA)->getFailedAttempts());
    }

    public function testTheHolderValidatesOnlyOnHisStepAndOnlyTheRunnerThere(): void
    {
        [$e, $pierrick, [$teamA, $teamB], [$lezec]] = $this->startedTeams();
        $ontas = $this->member('Ontas', ['ROLE_ANIMATEUR']);
        [$one, $two] = $this->queries()->steps($e);
        $this->courses()->saveSteps($e, array_map(fn ($s) => [
            'id' => $s->getId(), 'characterName' => $s->getCharacterName(), 'clue' => $s->getClue(), 'password' => $s->getPassword(),
            'holderId' => $s === $two ? $ontas->getId() : $pierrick->getId(),
        ], $this->queries()->steps($e)));

        $this->expectEventError('not_holder', fn () => $this->courses()->holderValidate($e, $ontas, $one->getId(), $teamA->getId()));
        $this->expectEventError('not_holder', fn () => $this->courses()->holderValidate($e, $lezec, $one->getId(), $teamA->getId()));
        $this->expectEventError('not_at_step', fn () => $this->courses()->holderValidate($e, $ontas, $two->getId(), $teamA->getId()));

        $out = $this->courses()->holderValidate($e, $pierrick, $one->getId(), $teamA->getId());
        $this->assertSame($two, $out['next']);
        $this->assertSame(V::HOLDER, $this->queries()->checkpoints($teamA)[0]->getMethod());
        $this->courses()->holderValidate($e, $ontas, $two->getId(), $teamA->getId());
        $this->expectEventError('not_at_step', fn () => $this->courses()->holderValidate($e, $ontas, $two->getId(), $teamA->getId()));

        // L'animateur valide l'étape en cours de n'importe quel coureur.
        $this->courses()->managerValidate($e, $pierrick, $teamB->getId());
        $this->assertSame(V::MANAGER, $this->queries()->checkpoints($teamB)[0]->getMethod());
    }

    public function testTheLastStepIsTheFinishAndCancellingUndoesIt(): void
    {
        [$e, $pierrick, [$teamA], [$lezec]] = $this->startedTeams();
        $this->travel('2026-12-20 21:10');
        $this->courses()->code($e, $lezec, 'rouleau');
        $this->travel('2026-12-20 21:20');
        $this->courses()->code($e, $lezec, 'menottes');
        $this->travel('2026-12-20 21:36:04');
        $out = $this->courses()->code($e, $lezec, 'requiem');
        $this->assertTrue($out['finished']);
        $this->assertNull($out['next']);
        $this->assertEquals(static::paris('2026-12-20 21:36:04'), $teamA->getFinishedAt());
        $this->assertNull($this->current($teamA));
        $this->expectEventError('runner_done', fn () => $this->courses()->code($e, $lezec, 'requiem'));

        // Annuler la dernière validation : l'arrivée redevient l'étape en cours.
        $this->travel('2026-12-20 21:40');
        $this->courses()->cancelLast($e, $pierrick, $teamA->getId());
        $this->assertNull($teamA->getFinishedAt());
        $this->assertSame('Perso-Trois', $this->current($teamA)->getStep()->getCharacterName());
        $this->assertEquals(static::paris('2026-12-20 21:20'), $this->current($teamA)->getStartedAt());
        // Puis la précédente : le passage suivant disparaît.
        $this->courses()->cancelLast($e, $pierrick, $teamA->getId());
        $this->assertSame('Perso-Deux', $this->current($teamA)->getStep()->getCharacterName());
        $this->assertCount(2, $this->queries()->checkpoints($teamA));
        $logs = $this->em->getRepository(CourseLog::class)->findBy(['event' => $e, 'kind' => V::LOG_CANCEL], ['id' => 'ASC']);
        $this->assertCount(2, $logs);
        $this->assertSame($pierrick->getId(), $logs[0]->getBy()->getId());
        $this->assertStringContainsString('Perso-Trois', $logs[0]->getText());

        $this->courses()->cancelLast($e, $pierrick, $teamA->getId());
        $this->expectEventError('nothing_to_cancel', fn () => $this->courses()->cancelLast($e, $pierrick, $teamA->getId()));
    }

    public function testShiftedRunnersFinishOnTheCommonLastStep(): void
    {
        $e = $this->course();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $this->steps($e, $pierrick);
        $this->courses()->updateSettings($e, ['shiftedStarts' => true]);
        $a = $this->member('CoureurA');
        $b = $this->member('CoureurB');
        $this->register($e, $a);
        $this->register($e, $b);
        $this->travel('2026-12-20 21:00');
        [, $runnerB] = $this->courses()->start($e, $pierrick);

        $this->expectEventError('wrong_code', fn () => $this->courses()->code($e, $b, 'Rouleau'));
        $this->assertSame('Perso-Un', $this->courses()->code($e, $b, 'Ménottes')['next']->getCharacterName());
        $this->assertSame('Perso-Trois', $this->courses()->code($e, $b, 'Rouleau')['next']->getCharacterName());
        $this->assertTrue($this->courses()->code($e, $b, 'Requiem')['finished']);
        $this->assertTrue($runnerB->isFinished());
    }

    // ── Les aides ────────────────────────────────────────────────────────────────────────────

    public function testTheBackupClueAfterTenMinutesAndTheZoneFiveMinutesAfterSeeingIt(): void
    {
        [$e, , [$teamA], [$lezec, $siisko]] = $this->startedTeams();

        $this->travel('2026-12-20 21:09:59');
        $error = $this->expectEventError('too_early', fn () => $this->courses()->seeBackup($e, $lezec));
        $this->assertSame(409, $error->status());
        $this->assertStringContainsString('21 h 10', $error->getMessage());
        $this->expectEventError('backup_first', fn () => $this->courses()->seeZone($e, $lezec));

        $this->travel('2026-12-20 21:12');
        $this->assertSame('Secours Un', $this->courses()->seeBackup($e, $siisko)->getStep()->getBackupClue());
        $this->travel('2026-12-20 21:13');
        $this->courses()->seeBackup($e, $lezec); // déjà vu : l'heure ne change pas
        $this->assertEquals(static::paris('2026-12-20 21:12'), $this->current($teamA)->getBackupSeenAt());

        $this->travel('2026-12-20 21:16:59');
        $this->expectEventError('too_early', fn () => $this->courses()->seeZone($e, $lezec));
        $this->travel('2026-12-20 21:17');
        $this->courses()->seeZone($e, $lezec);
        $this->assertEquals(static::paris('2026-12-20 21:17'), $this->current($teamA)->getZoneSeenAt());

        // L'étape suivante repart de zéro.
        $this->courses()->code($e, $lezec, 'Rouleau');
        $this->expectEventError('too_early', fn () => $this->courses()->seeBackup($e, $lezec));
        $this->assertNull($this->current($teamA)->getBackupSeenAt());
    }

    public function testAStepWithoutBackupTextHasNoAid(): void
    {
        $e = $this->course();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $this->courses()->saveSteps($e, [['characterName' => 'Seul', 'clue' => 'Indice', 'password' => 'Mot', 'holderId' => $pierrick->getId()]]);
        $lezec = $this->member('Lezec');
        $this->register($e, $lezec);
        $this->travel('2026-12-20 21:00');
        $this->courses()->start($e, $pierrick);
        $this->travel('2026-12-20 21:30');
        $this->expectEventError('no_aid', fn () => $this->courses()->seeBackup($e, $lezec));
    }

    // ── L'abandon, le message, la fin ────────────────────────────────────────────────────────

    public function testOnlyTheCaptainAbandonsForTheTeam(): void
    {
        [$e, $pierrick, [$teamA, $teamB], [$lezec, $siisko, $raif]] = $this->startedTeams();
        $this->expectEventError('forbidden', fn () => $this->courses()->abandon($e, $siisko));
        $this->courses()->abandon($e, $lezec);
        $this->assertTrue($teamA->isAbandoned());
        $this->expectEventError('runner_done', fn () => $this->courses()->code($e, $siisko, 'Rouleau'));
        $this->expectEventError('runner_done', fn () => $this->courses()->abandon($e, $lezec));

        $this->courses()->managerAbandon($e, $pierrick, $teamB->getId());
        $this->assertTrue($teamB->isAbandoned());
        $this->assertCount(2, $this->em->getRepository(CourseLog::class)->findBy(['event' => $e, 'kind' => V::LOG_ABANDON]));
    }

    public function testAnIndividualRunnerAbandonsHimself(): void
    {
        $e = $this->course();
        $pierrick = $this->member('Pierrick', ['ROLE_ANIMATEUR']);
        $this->steps($e, $pierrick);
        $lezec = $this->member('Lezec');
        $this->register($e, $lezec);
        $this->travel('2026-12-20 21:00');
        [$runner] = $this->courses()->start($e, $pierrick);
        $this->courses()->abandon($e, $lezec);
        $this->assertTrue($runner->isAbandoned());
    }

    public function testTheMessageAndTheFinishFreezeEverything(): void
    {
        [$e, $pierrick, [$teamA], [$lezec]] = $this->startedTeams();
        $this->travel('2026-12-20 21:45');
        $this->courses()->message($e, $pierrick, 'Paranoia est dans la dimension, cherchez bien.');
        $this->assertSame('Paranoia est dans la dimension, cherchez bien.', $e->getCourseMessage());
        $this->assertEquals(static::paris('2026-12-20 21:45'), $e->getCourseMessageAt());
        $this->expectEventError('invalid', fn () => $this->courses()->message($e, $pierrick, str_repeat('x', V::COURSE_MESSAGE_MAX + 1)));

        $version = $e->getCourseVersion();
        $this->courses()->finish($e, $pierrick);
        $this->assertEquals(static::paris('2026-12-20 21:45'), $e->getCourseFinishedAt());
        $this->assertGreaterThan($version, $e->getCourseVersion());
        $this->expectEventError('course_not_running', fn () => $this->courses()->code($e, $lezec, 'Rouleau'));
        $this->expectEventError('course_not_running', fn () => $this->courses()->managerValidate($e, $pierrick, $teamA->getId()));
        $this->expectEventError('course_not_running', fn () => $this->courses()->cancelLast($e, $pierrick, $teamA->getId()));
        $this->expectEventError('course_not_running', fn () => $this->courses()->seeBackup($e, $lezec));
        $this->expectEventError('course_not_running', fn () => $this->courses()->finish($e, $pierrick));
    }

    public function testTheRankingAfterTheFinish(): void
    {
        [$e, $pierrick, [$teamA, $teamB], [$lezec, , $raif]] = $this->startedTeams();
        $this->travel('2026-12-20 21:10');
        $this->courses()->code($e, $raif, 'Rouleau');
        $this->courses()->code($e, $lezec, 'Rouleau');
        $this->travel('2026-12-20 21:20');
        $this->courses()->seeBackup($e, $lezec);
        $this->courses()->code($e, $lezec, 'Ménottes');
        $this->courses()->code($e, $lezec, 'Requiem');
        $this->courses()->finish($e, $pierrick);

        $ranking = $this->queries()->ranking($e);
        $this->assertSame([$teamA, $teamB], array_column($ranking, 'runner'));
        $this->assertSame([1, 2], array_column($ranking, 'place'));
        $this->assertSame(20 * 60, $ranking[0]['chrono']);
        $this->assertSame([3, 1], array_column($ranking, 'validated'));
        $this->assertSame('20:00 · indice de secours', $this->queries()->resultNote($ranking[0], 3));
        $this->assertSame('1 étape sur 3 · sans aide', $this->queries()->resultNote($ranking[1], 3));
    }

    public function testTheEndMessageAndTheReveal(): void
    {
        $e = $this->course();
        $this->courses()->setEnding($e, ['endMessage' => 'Merci à tous !', 'revealed' => false]);
        $this->assertSame('Merci à tous !', $e->getCourseEndMessage());
        $this->assertFalse($e->isCourseRevealed());
        $this->courses()->setEnding($e, ['endMessage' => '']);
        $this->assertNull($e->getCourseEndMessage());
        $this->assertFalse($e->isCourseRevealed(), 'un champ absent ne change pas');
    }
}
