<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\CourseCheckpoint;
use App\Entity\Events\CourseLog;
use App\Entity\Events\CourseRunner;
use App\Entity\Events\CourseStep;
use App\Entity\Events\Registration;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * La course d'orientation vue par chacun (lot 12.2, spec 12.2 § 4 et § 6). Une méthode par public,
 * chacune construite champ par champ, jamais en sérialisant une entité :
 *
 * - `public()` : tout membre. Réglages, noms des personnages (si `course_show_names`, sans l'ordre
 *   avec les départs décalés), coureurs et progression (si `course_live_public`, ou pour un coureur
 *   ou un gestionnaire). Le parcours (indices, lieux, coordonnées, réponses, donneurs, jamais les
 *   mots de passe) seulement après la publication des résultats, si l'animateur le dévoile.
 * - `mine()` : un coureur. Son étape en cours seulement (personnage, indice, aides vues), ses étapes
 *   passées (nom, heures), jamais les suivantes.
 * - `station()` : un donneur. Ses étapes (dont le mot de passe) et l'état des coureurs **sur ses
 *   étapes seulement**.
 * - `admin()` : les gestionnaires. Tout.
 *
 * Les secrets (`clue`, `backup_clue`, `zone`, `place`, `map_x/y`, `answer`, `password`) ne sont lus
 * qu'ici, et les tests de fuite (CourseApiTest) vérifient chaque public.
 */
final class CourseView
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Connection $db,
        private readonly ClockInterface $clock,
        private readonly CourseQueries $queries,
        private readonly CourseService $courses,
        private readonly EventPeople $people,
        private readonly EventManagers $managers,
        private readonly RegistrationService $registrations,
        private readonly CourseAnnouncements $announce,
    ) {
    }

    // ── Le public ──────────────────────────────────────────────────────────────────────────

    public function public(CommunityEvent $e, User $viewer, bool $canManage): array
    {
        $steps = $this->queries->steps($e);
        $runner = $e->isCourseStarted() ? $this->queries->runnerOf($e, $viewer) : null;
        $registration = $this->registrations->find($e, $viewer);
        $holder = array_filter($steps, fn (CourseStep $s) => $s->isHeldBy($viewer)) !== [];
        $helper = $this->queries->isHelper($e, $viewer);
        $seesLive = $e->isCourseLivePublic() || $runner !== null || $canManage || $e->isClosed();

        $out = $this->head($e) + [
            'names' => $this->names($e, $steps, $canManage),
            'namesOrdered' => !$e->hasShiftedStarts(),
            'me' => [
                'runnerId' => $runner?->getId(),
                'holder' => $holder,
                'helper' => $helper,
                'canHelp' => !$helper && !$registration?->isActive() && EventMoment::registrationOpen($e, $this->clock->now()),
                'canManage' => $canManage,
            ],
            'live' => $seesLive,
            'runners' => $seesLive ? $this->ranking($e) : [],
            'route' => $e->isCourseUnveiled() ? $this->revealedRoute($e, $steps) : null,
        ];

        return $out;
    }

    // ── Le coureur ─────────────────────────────────────────────────────────────────────────

    public function mine(CommunityEvent $e, CourseRunner $runner, User $viewer): array
    {
        $steps = $this->queries->steps($e);
        $route = $this->queries->route($runner, $steps);
        $checkpoints = $this->queries->checkpoints($runner);
        $current = null;
        $passed = [];
        foreach ($checkpoints as $c) {
            if ($c->isValidated()) {
                $passed[] = [
                    'index' => $route->indexOf($c->getStep()) + 1,
                    'characterName' => $c->getStep()->getCharacterName(),
                    'startedAt' => EventView::iso($c->getStartedAt()),
                    'validatedAt' => EventView::iso($c->getValidatedAt()),
                    'method' => $c->getMethod(),
                    'backup' => $c->getBackupSeenAt() !== null,
                    'zone' => $c->getZoneSeenAt() !== null,
                ];
            } elseif ($runner->isRunning() && $e->isCourseRunning()) {
                $current = $this->currentStep($e, $route, $c);
            }
        }
        usort($passed, fn ($a, $b) => $a['index'] <=> $b['index']);
        $ranking = $this->ranking($e);
        $mine = array_values(array_filter($ranking, fn ($r) => $r['id'] === $runner->getId()))[0] ?? null;

        return $this->head($e) + [
            'runner' => $this->runnerCards($e, [$runner])[$runner->getId()] + [
                'isCaptain' => $runner->getTeam()?->isCaptain($viewer) ?? false,
                'state' => $runner->isFinished() ? 'FINISHED' : ($runner->isAbandoned() ? 'ABANDONED' : 'RUNNING'),
                'finishedAt' => EventView::iso($runner->getFinishedAt()),
                'abandonedAt' => EventView::iso($runner->getAbandonedAt()),
                'chrono' => $mine['chrono'] ?? null,
                'place' => $mine['place'] ?? null,
            ],
            'passed' => $passed,
            'current' => $current,
            'message' => $e->getCourseMessage() === null ? null : ['text' => $e->getCourseMessage(), 'at' => EventView::iso($e->getCourseMessageAt())],
            'ranking' => $ranking,
        ];
    }

    /** L'étape en cours : son personnage et son indice ; les aides, leur heure puis leur texte une fois vues. */
    private function currentStep(CommunityEvent $e, CourseRoute $route, CourseCheckpoint $c): array
    {
        $step = $c->getStep();

        return [
            'index' => $route->indexOf($step) + 1,
            'last' => $route->isLast($step),
            'characterName' => $step->getCharacterName(),
            'clue' => $step->getClue(),
            'startedAt' => EventView::iso($c->getStartedAt()),
            'hasBackup' => $step->getBackupClue() !== null,
            'backupAt' => EventView::iso(CourseService::backupAt($e, $c)),
            'backupSeenAt' => EventView::iso($c->getBackupSeenAt()),
            'backup' => $c->getBackupSeenAt() !== null ? $step->getBackupClue() : null,
            'hasZone' => $step->getZone() !== null,
            'zoneAt' => EventView::iso(CourseService::zoneAt($e, $c)),
            'zoneSeenAt' => EventView::iso($c->getZoneSeenAt()),
            'zone' => $c->getZoneSeenAt() !== null ? $step->getZone() : null,
        ];
    }

    // ── Le donneur ─────────────────────────────────────────────────────────────────────────

    /** @param list<CourseStep> $held les étapes que tient le donneur */
    public function station(CommunityEvent $e, array $held): array
    {
        $runners = $this->queries->runners($e);
        $cards = $this->runnerCards($e, $runners);
        $byRunner = $this->queries->checkpointsByRunner($e);
        $stepCount = count($this->queries->steps($e));

        $out = [];
        foreach ($held as $step) {
            $rows = [];
            foreach ($runners as $runner) {
                $here = null;
                foreach ($byRunner[$runner->getId()] ?? [] as $c) {
                    if ($c->getStep() === $step) {
                        $here = $c;
                    }
                }
                $state = match (true) {
                    $here?->isValidated() => 'PASSED',
                    $here !== null && $runner->isRunning() => 'HERE',
                    $runner->isAbandoned() => 'ABANDONED',
                    default => 'NOT_YET',
                };
                $rows[] = [
                    'runnerId' => $runner->getId(),
                    'name' => $cards[$runner->getId()]['name'],
                    'captain' => $cards[$runner->getId()]['captain'],
                    'state' => $state,
                    'since' => $state === 'HERE' ? EventView::iso($here->getStartedAt()) : null,
                    'validatedAt' => $state === 'PASSED' ? EventView::iso($here->getValidatedAt()) : null,
                    'method' => $state === 'PASSED' ? $here->getMethod() : null,
                ];
            }
            $order = ['HERE' => 0, 'NOT_YET' => 1, 'PASSED' => 2, 'ABANDONED' => 3];
            usort($rows, fn ($a, $b) => [$order[$a['state']], $a['since'] ?? '', $a['validatedAt'] ?? ''] <=> [$order[$b['state']], $b['since'] ?? '', $b['validatedAt'] ?? '']);
            $out[] = [
                'id' => $step->getId(),
                'position' => $step->getPosition(),
                'stepCount' => $stepCount,
                'last' => $step->getPosition() === $stepCount,
                'characterName' => $step->getCharacterName(),
                'mapX' => $step->getMapX(),
                'mapY' => $step->getMapY(),
                'place' => $step->getPlace(),
                'password' => $step->getPassword(),
                'passedCount' => count(array_filter($rows, fn ($r) => $r['state'] === 'PASSED')),
                'runners' => $rows,
            ];
        }

        return $this->head($e) + ['steps' => $out];
    }

    // ── Les gestionnaires ──────────────────────────────────────────────────────────────────

    public function admin(CommunityEvent $e): array
    {
        $steps = $this->queries->steps($e);
        $runners = $this->queries->runners($e);
        $cards = $this->runnerCards($e, $runners);
        $byRunner = $this->queries->checkpointsByRunner($e);
        $ranking = [];
        foreach ($this->ranking($e) as $row) {
            $ranking[$row['id']] = $row;
        }
        $helpers = $this->queries->helpers($e);
        $people = $this->people->mains([
            ...array_map(fn (CourseStep $s) => $s->getHolder()?->getId(), $steps),
            ...array_map(fn ($h) => $h->getUser()->getId(), $helpers),
        ]);
        $person = fn (?User $u) => $u === null ? null : EventPeople::person($u->getId(), $people[$u->getId()] ?? null);

        $stepRows = array_map(fn (CourseStep $s) => [
            'id' => $s->getId(),
            'position' => $s->getPosition(),
            'characterName' => $s->getCharacterName(),
            'holder' => $person($s->getHolder()),
            'mapX' => $s->getMapX(),
            'mapY' => $s->getMapY(),
            'place' => $s->getPlace(),
            'clue' => $s->getClue(),
            'backupClue' => $s->getBackupClue(),
            'zone' => $s->getZone(),
            'answer' => $s->getAnswer(),
            'password' => $s->getPassword(),
        ], $steps);

        $runnerRows = [];
        foreach ($runners as $runner) {
            $route = $this->queries->route($runner, $steps);
            $cells = [];
            foreach ($byRunner[$runner->getId()] ?? [] as $c) {
                $cells[$c->getStep()->getId()] = [
                    'state' => $c->isValidated() ? 'PASSED' : 'HERE',
                    'startedAt' => EventView::iso($c->getStartedAt()),
                    'validatedAt' => EventView::iso($c->getValidatedAt()),
                    'method' => $c->getMethod(),
                    'backupSeenAt' => EventView::iso($c->getBackupSeenAt()),
                    'zoneSeenAt' => EventView::iso($c->getZoneSeenAt()),
                    'failedAttempts' => $c->getFailedAttempts(),
                ];
            }
            $runnerRows[] = $cards[$runner->getId()] + [
                'startOffset' => $runner->getStartOffset(),
                'route' => array_map(fn (CourseStep $s) => $s->getId(), $route->steps()),
                'cells' => (object) $cells,
                'finishedAt' => EventView::iso($runner->getFinishedAt()),
                'abandonedAt' => EventView::iso($runner->getAbandonedAt()),
                'place' => $ranking[$runner->getId()]['place'] ?? null,
                'chrono' => $ranking[$runner->getId()]['chrono'] ?? null,
                'validated' => $ranking[$runner->getId()]['validated'] ?? 0,
            ];
        }

        return $this->head($e) + [
            'location' => $e->getLocation(),
            'steps' => $stepRows,
            'startProblem' => $e->isCourseStarted() ? null : $this->courses->startProblem($e),
            'helpers' => array_map(fn ($h) => $person($h->getUser()) + [
                'holds' => array_values(array_map(fn (CourseStep $s) => $s->getPosition(), array_filter($steps, fn (CourseStep $s) => $s->isHeldBy($h->getUser())))),
                'since' => EventView::iso($h->getCreatedAt()),
            ], $helpers),
            'holderChoices' => $this->holderChoices($e, $helpers),
            'runners' => $runnerRows,
            'feed' => $this->feed($e, $runners, $cards, $byRunner),
            'message' => $e->getCourseMessage() === null ? null : ['text' => $e->getCourseMessage(), 'at' => EventView::iso($e->getCourseMessageAt())],
            // Le message de fin (Discord, à la publication) : celui de l'animateur, sinon celui préparé.
            'ending' => ['endMessage' => $e->getCourseEndMessage(), 'defaultEndMessage' => $this->announce->defaultEndMessage($e), 'revealed' => $e->isCourseRevealed()],
        ];
    }

    /** Les donneurs possibles : les volontaires, puis les gestionnaires des événements. */
    private function holderChoices(CommunityEvent $e, array $helpers): array
    {
        $ids = array_map(fn ($h) => $h->getUser()->getId(), $helpers);
        foreach ($this->db->fetchAllAssociative("SELECT id, roles FROM \"user\" WHERE roles::text ~ 'ANIMATEUR|SUPER_ADMIN|OWNERS|DAMS'") as $row) {
            $roles = json_decode((string) $row['roles'], true) ?: [];
            if ($this->managers->rolesCanManage([...$roles, 'ROLE_USER'])) {
                $ids[] = (int) $row['id'];
            }
        }
        $ids = array_values(array_unique($ids));
        $mains = $this->people->mains($ids);
        $helperIds = array_flip(array_map(fn ($h) => $h->getUser()->getId(), $helpers));
        $out = [];
        foreach ($ids as $id) {
            if (isset($mains[$id])) {
                $out[] = EventPeople::person($id, $mains[$id]) + ['helper' => isset($helperIds[$id])];
            }
        }

        return $out;
    }

    /**
     * Le fil de la régie, du plus récent au plus ancien : validations (avec leur méthode), aides vues,
     * arrivées, puis le journal de la course (annulations, abandons, messages).
     *
     * @param array<int, array<string, mixed>> $cards
     * @param array<int, list<CourseCheckpoint>> $byRunner
     */
    private function feed(CommunityEvent $e, array $runners, array $cards, array $byRunner): array
    {
        $items = [];
        foreach ($runners as $runner) {
            $name = $cards[$runner->getId()]['name'];
            foreach ($byRunner[$runner->getId()] ?? [] as $c) {
                $step = $c->getStep()->getCharacterName();
                if ($c->getBackupSeenAt() !== null) {
                    $items[] = ['at' => $c->getBackupSeenAt(), 'kind' => 'BACKUP', 'runnerId' => $runner->getId(), 'runner' => $name, 'step' => $step];
                }
                if ($c->getZoneSeenAt() !== null) {
                    $items[] = ['at' => $c->getZoneSeenAt(), 'kind' => 'ZONE', 'runnerId' => $runner->getId(), 'runner' => $name, 'step' => $step];
                }
                if ($c->isValidated()) {
                    $finish = $runner->getFinishedAt() !== null && $c->getValidatedAt() == $runner->getFinishedAt() && $this->isLastValidated($c, $byRunner[$runner->getId()]);
                    $items[] = ['at' => $c->getValidatedAt(), 'kind' => $finish ? 'FINISH' : 'VALIDATED', 'runnerId' => $runner->getId(), 'runner' => $name, 'step' => $step, 'method' => $c->getMethod(), 'by' => $c->getValidatedBy()?->getId()];
                }
            }
        }
        $logs = $this->em->getRepository(CourseLog::class)->findBy(['event' => $e], ['at' => 'DESC', 'id' => 'DESC'], 200);
        foreach ($logs as $log) {
            $items[] = [
                'at' => $log->getAt(),
                'kind' => $log->getKind(),
                'runnerId' => $log->getRunner()?->getId(),
                'runner' => $log->getRunner() !== null ? ($cards[$log->getRunner()->getId()]['name'] ?? null) : null,
                'step' => $log->getStep()?->getCharacterName(),
                'text' => $log->getText(),
                'by' => $log->getBy()?->getId(),
            ];
        }
        usort($items, fn ($a, $b) => $b['at'] <=> $a['at']);
        $byIds = array_values(array_unique(array_filter(array_column($items, 'by'))));
        $mains = $this->people->mains($byIds);

        return array_map(fn (array $i) => ['at' => EventView::iso($i['at'])] + $i + [
            'byName' => isset($i['by']) && $i['by'] !== null ? ($mains[$i['by']]['pseudo'] ?? null) : null,
        ], array_slice($items, 0, 200));
    }

    /** @param list<CourseCheckpoint> $all */
    private function isLastValidated(CourseCheckpoint $c, array $all): bool
    {
        foreach ($all as $other) {
            if ($other !== $c && $other->getValidatedAt() !== null && $other->getValidatedAt() > $c->getValidatedAt()) {
                return false;
            }
        }

        return true;
    }

    // ── Les briques communes ───────────────────────────────────────────────────────────────

    /** Ce que toutes les vues partagent : l'état de la course, ses réglages et l'heure du serveur. */
    private function head(CommunityEvent $e): array
    {
        return [
            'eventId' => $e->getId(),
            'version' => $e->getCourseVersion(),
            'serverNow' => EventView::iso($this->clock->now()),
            'state' => !$e->isCourseStarted() ? 'PREP' : ($e->isCourseRunning() ? 'RUNNING' : 'FINISHED'),
            'participation' => $e->getParticipation(),
            'startedAt' => EventView::iso($e->getCourseStartedAt()),
            'finishedAt' => EventView::iso($e->getCourseFinishedAt()),
            'unveiled' => $e->isCourseUnveiled(),
            'stepCount' => count($this->queries->steps($e)),
            'settings' => [
                'shiftedStarts' => $e->hasShiftedStarts(),
                'backupAfterMin' => $e->getBackupAfterMin(),
                'zoneAfterMin' => $e->getZoneAfterMin(),
                'showNames' => $e->showsCourseNames(),
                'livePublic' => $e->isCourseLivePublic(),
            ],
        ];
    }

    /** Les noms des personnages : publics si `course_show_names` ; dans le désordre (alphabétique) avec les départs décalés. */
    private function names(CommunityEvent $e, array $steps, bool $canManage): array
    {
        if (!$e->showsCourseNames() && !$canManage && !$e->isCourseUnveiled()) {
            return [];
        }
        $names = array_map(fn (CourseStep $s) => $s->getCharacterName(), $steps);
        if ($e->hasShiftedStarts() && !$e->isCourseUnveiled()) {
            sort($names, SORT_NATURAL | SORT_FLAG_CASE);
        }

        return $names;
    }

    /**
     * Le classement en direct, sans étape, personnage ni lieu : étapes passées, heure de la dernière
     * validation, chrono d'arrivée, abandon.
     */
    public function ranking(CommunityEvent $e): array
    {
        $rows = $this->queries->ranking($e);
        $cards = $this->runnerCards($e, array_column($rows, 'runner'));

        return array_map(fn (array $r) => $cards[$r['runner']->getId()] + [
            'place' => $r['place'],
            'validated' => $r['validated'],
            'lastValidatedAt' => EventView::iso($r['lastValidatedAt']),
            'finishedAt' => EventView::iso($r['runner']->getFinishedAt()),
            'chrono' => $r['chrono'],
            'abandoned' => $r['runner']->isAbandoned(),
            'aids' => CourseQueries::aidsText($r['backup'], $r['zone']),
        ], $rows);
    }

    /** Le parcours dévoilé (après la publication, si l'animateur le dévoile) : tout sauf les mots de passe. */
    private function revealedRoute(CommunityEvent $e, array $steps): array
    {
        $mains = $this->people->mains(array_map(fn (CourseStep $s) => $s->getHolder()?->getId(), $steps));

        return array_map(fn (CourseStep $s) => [
            'position' => $s->getPosition(),
            'characterName' => $s->getCharacterName(),
            'clue' => $s->getClue(),
            'mapX' => $s->getMapX(),
            'mapY' => $s->getMapY(),
            'place' => $s->getPlace(),
            'answer' => $s->getAnswer(),
            'holder' => $s->getHolder() === null ? null : EventPeople::person($s->getHolder()->getId(), $mains[$s->getHolder()->getId()] ?? null),
        ], $steps);
    }

    /**
     * Le nom et les membres de chaque coureur (l'équipe et son capitaine, ou le membre).
     *
     * @param list<CourseRunner> $runners
     * @return array<int, array{id: int, teamId: ?int, name: string, members: list<array<string, mixed>>, captain: ?array<string, mixed>}>
     */
    private function runnerCards(CommunityEvent $e, array $runners): array
    {
        if ($runners === []) {
            return [];
        }
        /** @var list<Registration> $registrations */
        $registrations = array_values(array_filter(
            $this->em->getRepository(Registration::class)->findBy(['event' => $e, 'status' => V::REGISTERED], ['registeredAt' => 'ASC', 'id' => 'ASC']),
            fn (Registration $r) => $r->countsAsPresent(),
        ));
        $characters = $this->people->characters(array_map(fn (Registration $r) => $r->getCharacter()?->getId(), $registrations));
        $out = [];
        foreach ($runners as $runner) {
            $members = [];
            $captain = null;
            foreach ($registrations as $r) {
                $in = $runner->getTeam() !== null
                    ? $r->getTeam()?->getId() === $runner->getTeam()->getId()
                    : $r->getUser()->getId() === $runner->getUser()?->getId();
                if (!$in) {
                    continue;
                }
                $person = EventPeople::person($r->getUser()->getId(), $characters[$r->getCharacter()?->getId()] ?? null)
                    + ['captain' => $runner->getTeam()?->isCaptain($r->getUser()) ?? false];
                if ($person['captain']) {
                    $captain = $person;
                }
                $members[] = $person;
            }
            $name = $runner->getTeam() !== null
                ? TeamRoster::label($runner->getTeam(), $captain['pseudo'] ?? null)
                : ($members[0]['pseudo'] ?? EventPeople::FORMER);
            $out[$runner->getId()] = [
                'id' => $runner->getId(),
                'teamId' => $runner->getTeam()?->getId(),
                'name' => $name,
                'members' => $members,
                'captain' => $captain,
            ];
        }

        return $out;
    }
}
