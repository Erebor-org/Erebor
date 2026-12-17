<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\CourseCheckpoint;
use App\Entity\Events\CourseHelper;
use App\Entity\Events\CourseLog;
use App\Entity\Events\CourseRunner;
use App\Entity\Events\CourseStep;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * La course d'orientation (lot 12.2, spec 12.2 § 2 et § 3 ; audit `docs/audits/course-orientation-etape0.md`).
 *
 * - Les coureurs naissent au top départ (réponse 3) : les présents en individuel, les équipes par
 *   équipes (lot 12.1). Jusque-là, les équipes et les présents peuvent encore bouger.
 * - Chaque écriture passe sous le verrou de l'événement (EventLock) et incrémente
 *   `course_version`, l'ETag du direct. On ne lit l'état de la course que sous ce verrou.
 * - Toutes les heures viennent de l'horloge du serveur ; les décomptes du navigateur ne décident de rien.
 * - Les droits : ce service vérifie le coureur, le capitaine et le donneur ; EVENT_MANAGE est vérifié
 *   par le contrôleur des gestionnaires.
 */
final class CourseService
{
    private const METHOD_LABELS = [V::CODE => 'mot de passe', V::HOLDER => 'par le donneur', V::MANAGER => 'à la main'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EventLock $lock,
        private readonly ClockInterface $clock,
        private readonly CourseQueries $queries,
        private readonly ResultsService $results,
        private readonly RegistrationService $registrations,
        private readonly EventManagers $managers,
        private readonly CourseAnnouncements $announce,
        #[Autowire(service: 'limiter.course_code')] private readonly RateLimiterFactoryInterface $codeLimiter,
    ) {
    }

    // ── La préparation (gestionnaires) ─────────────────────────────────────────────────────

    /** Les réglages (spec § 2). Les départs décalés se figent au top départ ; le reste peut bouger. */
    public function updateSettings(CommunityEvent $e, array $data): CommunityEvent
    {
        self::assertOrientation($e);
        $aid = function (string $key) use ($data): ?int {
            if (!array_key_exists($key, $data)) {
                return null;
            }
            $value = $data[$key];
            if (!is_int($value) || $value < 0 || $value > V::COURSE_AID_MAX_MIN) {
                throw EventError::invalid(sprintf('Un délai d\'aide va de 0 à %d minutes.', V::COURSE_AID_MAX_MIN));
            }

            return $value;
        };
        $flag = function (string $key) use ($data): ?bool {
            if (!array_key_exists($key, $data)) {
                return null;
            }
            if (!is_bool($data[$key])) {
                throw EventError::invalid('Un interrupteur vaut vrai ou faux.');
            }

            return $data[$key];
        };
        $backup = $aid('backupAfterMin');
        $zone = $aid('zoneAfterMin');
        $shifted = $flag('shiftedStarts');
        $names = $flag('showNames');
        $live = $flag('livePublic');

        return $this->lock->run($e, function (CommunityEvent $e) use ($backup, $zone, $shifted, $names, $live) {
            self::assertEditable($e);
            if ($shifted !== null && $shifted !== $e->hasShiftedStarts() && $e->isCourseStarted()) {
                throw EventError::conflict('course_started', 'La course est partie : les départs ne se décalent plus.');
            }
            $backup !== null && $e->setBackupAfterMin($backup);
            $zone !== null && $e->setZoneAfterMin($zone);
            $shifted !== null && $e->setShiftedStarts($shifted);
            $names !== null && $e->setShowCourseNames($names);
            $live !== null && $e->setCourseLivePublic($live);
            $e->bumpCourse()->touch($this->clock->now());

            return $e;
        });
    }

    /**
     * Les étapes, liste complète dans l'ordre (spec § 4). Les étapes existantes gardent leur id.
     * Après le top départ (réponse 7), le nombre et l'ordre ne bougent plus : seuls les textes, le
     * donneur et le mot de passe changent.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<CourseStep>
     */
    public function saveSteps(CommunityEvent $e, array $rows): array
    {
        self::assertOrientation($e);
        if (!array_is_list($rows) || count($rows) > V::COURSE_STEPS_MAX) {
            throw EventError::invalid(sprintf('Une course a %d étapes au plus.', V::COURSE_STEPS_MAX));
        }
        $parsed = array_map(fn ($row) => $this->parseStep($e, is_array($row) ? $row : []), $rows);
        $ids = array_values(array_filter(array_column($parsed, 'id')));
        if (count($ids) !== count(array_unique($ids))) {
            throw EventError::invalid('Une étape apparaît deux fois.');
        }

        return $this->lock->run($e, function (CommunityEvent $e) use ($parsed, $ids) {
            self::assertEditable($e);
            $existing = [];
            foreach ($this->queries->steps($e) as $step) {
                $existing[$step->getId()] = $step;
            }
            foreach ($ids as $id) {
                if (!isset($existing[$id])) {
                    throw EventError::invalid('Cette étape n\'existe pas (ou plus) : recharge la page.');
                }
            }
            if ($e->isCourseStarted() && array_column($parsed, 'id') !== array_keys($existing)) {
                throw EventError::conflict('course_started', 'La course est partie : on ne change plus le nombre ni l\'ordre des étapes, seulement leurs textes, leur donneur et leur mot de passe.');
            }

            if (!$e->isCourseStarted()) {
                // Les positions sont uniques par événement : on les libère avant de les réécrire.
                foreach ($existing as $id => $step) {
                    if (!in_array($id, $ids, true)) {
                        $this->em->remove($step);
                        unset($existing[$id]);
                    }
                }
                foreach (array_values($existing) as $i => $step) {
                    $step->setPosition(-1 - $i);
                }
                $this->em->flush();
            }

            $out = [];
            $named = [];
            foreach ($parsed as $i => $row) {
                $step = $row['id'] !== null ? $existing[$row['id']] : null;
                $was = $step?->getHolder()?->getId();
                if ($step === null) {
                    $step = new CourseStep($e, $i + 1, $row['characterName']);
                    $this->em->persist($step);
                }
                if (!$e->isCourseStarted()) {
                    $step->setPosition($i + 1);
                }
                $step->setCharacterName($row['characterName'])
                    ->setHolder($row['holder'])
                    ->setMap($row['mapX'], $row['mapY'])
                    ->setPlace($row['place'])
                    ->setClue($row['clue'])
                    ->setBackupClue($row['backupClue'])
                    ->setZone($row['zone'])
                    ->setAnswer($row['answer'])
                    ->setPassword($row['password']);
                if ($row['holder'] !== null && $row['holder']->getId() !== $was) {
                    $named[] = $step;
                }
                $out[] = $step;
            }
            $e->bumpCourse()->touch($this->clock->now());
            if ($named !== []) {
                $this->em->flush(); // l'identifiant des nouvelles étapes, pour la cloche
                foreach ($named as $step) {
                    $this->announce->holderNamed($step);
                }
            }

            return $out;
        });
    }

    /** @return array{id: ?int, characterName: string, holder: ?User, mapX: ?int, mapY: ?int, place: ?string, clue: ?string, backupClue: ?string, zone: ?string, answer: ?string, password: ?string} */
    private function parseStep(CommunityEvent $e, array $row): array
    {
        $id = $row['id'] ?? null;
        if ($id !== null && !is_int($id)) {
            throw EventError::invalid('L\'identifiant d\'une étape est un nombre.');
        }
        $holder = null;
        if (($row['holderId'] ?? null) !== null) {
            $holder = is_int($row['holderId']) ? $this->em->find(User::class, $row['holderId']) : null;
            if ($holder === null) {
                throw EventError::invalid('Ce donneur n\'existe pas.');
            }
            if (!$this->managers->canManage($holder) && !$this->queries->isHelper($e, $holder)) {
                throw EventError::invalid('Le donneur est un volontaire de la course ou un gestionnaire des événements.');
            }
        }
        $x = $row['mapX'] ?? null;
        $y = $row['mapY'] ?? null;
        if (($x === null) !== ($y === null)) {
            throw EventError::invalid('Une position a ses deux coordonnées, ou aucune.');
        }
        foreach ([$x, $y] as $c) {
            if ($c !== null && (!is_int($c) || abs($c) > V::COURSE_COORD_MAX)) {
                throw EventError::invalid(sprintf('Une coordonnée va de -%1$d à %1$d.', V::COURSE_COORD_MAX));
            }
        }
        $text = fn (string $key, int $max, string $label) => Text::clean(is_string($row[$key] ?? null) ? $row[$key] : null, $max, $label);
        $password = $text('password', V::COURSE_PASSWORD_MAX, 'Le mot de passe');
        if ($password !== null && CoursePassword::normalize($password) === '') {
            throw EventError::invalid('Le mot de passe contient au moins une lettre ou un chiffre.');
        }

        return [
            'id' => $id,
            'characterName' => Text::required(is_string($row['characterName'] ?? null) ? $row['characterName'] : null, V::COURSE_CHARACTER_MAX, 'Le personnage'),
            'holder' => $holder,
            'mapX' => $x,
            'mapY' => $y,
            'place' => $text('place', V::COURSE_PLACE_MAX, 'Le lieu'),
            'clue' => $text('clue', V::COURSE_CLUE_MAX, 'L\'indice'),
            'backupClue' => $text('backupClue', V::COURSE_CLUE_MAX, 'L\'indice de secours'),
            'zone' => $text('zone', V::COURSE_ZONE_MAX, 'La zone'),
            'answer' => $text('answer', V::COURSE_ANSWER_MAX, 'La réponse'),
            'password' => $password,
        ];
    }

    // ── Les volontaires (membres) ────────────────────────────────────────────────────────────

    /** « Je veux aider à l'organisation » (spec § 5.4) : jusqu'à la clôture des inscriptions, pas pour un inscrit. */
    public function offerHelp(CommunityEvent $e, User $user): CourseHelper
    {
        self::assertOrientation($e);

        return $this->lock->run($e, function (CommunityEvent $e) use ($user) {
            $this->assertRegistrationOpen($e);
            if ($this->registrations->find($e, $user)?->isActive()) {
                throw EventError::conflict('already_registered', 'Tu es inscrit pour courir : désinscris-toi d\'abord pour aider à l\'organisation.');
            }
            $helper = $this->queries->helper($e, $user);
            if ($helper === null) {
                $helper = new CourseHelper($e, $user, $this->clock->now());
                $this->em->persist($helper);
                $e->bumpCourse();
            }

            return $helper;
        });
    }

    public function withdrawHelp(CommunityEvent $e, User $user): void
    {
        self::assertOrientation($e);
        $this->lock->run($e, function (CommunityEvent $e) use ($user) {
            $this->assertRegistrationOpen($e);
            if ($this->queries->heldBy($e, $user) !== []) {
                throw EventError::conflict('holds_step', 'Tu tiens une étape : demande à l\'animateur de la confier à quelqu\'un d\'autre.');
            }
            $helper = $this->queries->helper($e, $user);
            if ($helper !== null) {
                $this->em->remove($helper);
                $e->bumpCourse();
            }
        });
    }

    // ── Le top départ ──────────────────────────────────────────────────────────────────────

    /**
     * Le top départ (spec § 1.4 et § 4) : vérifie les étapes et les coureurs, crée les coureurs, leur
     * décalage et leur premier passage, au même instant pour tous.
     *
     * @return list<CourseRunner>
     */
    public function start(CommunityEvent $e, User $by): array
    {
        self::assertOrientation($e);

        $runners = $this->lock->run($e, function (CommunityEvent $e) use ($by) {
            $now = $this->clock->now();
            ['steps' => $steps, 'groups' => $groups] = $this->plan($e);

            $offsets = CourseRoute::offsets(count($groups), count($steps), $e->hasShiftedStarts());
            $runners = [];
            foreach ($groups as $i => $group) {
                $runner = $group['team'] !== null
                    ? CourseRunner::forTeam($e, $group['team'], $offsets[$i])
                    : CourseRunner::forMember($e, $group['members'][0]->getUser(), $offsets[$i]);
                $this->em->persist($runner);
                $this->em->persist(new CourseCheckpoint($runner, CourseRoute::of($steps, $offsets[$i])->first(), $now));
                $runners[] = $runner;
            }
            $e->setCourseStartedAt($now)->bumpCourse()->touch($now);
            $this->em->flush();
            $this->announce->started($e, $runners, $by);

            return $runners;
        });
        $this->announce->startedOnDiscord($e, count($runners));

        return $runners;
    }

    /**
     * Ce qui manque pour le top départ, sans rien écrire (la vérification « Prêt » de la régie) ;
     * null si tout est prêt.
     */
    public function startProblem(CommunityEvent $e): ?string
    {
        try {
            $this->plan($e);

            return null;
        } catch (EventError $error) {
            return $error->getMessage();
        }
    }

    /**
     * Les vérifications du top départ et les coureurs qu'il créerait : les équipes ou les présents
     * (spec § 3), avec leurs membres.
     *
     * @return array{steps: list<CourseStep>, groups: list<array{team: ?\App\Entity\Events\Team, members: list<\App\Entity\Events\Registration>}>}
     */
    private function plan(CommunityEvent $e): array
    {
        if ($e->getStatus() !== V::PUBLISHED) {
            throw EventError::refused('not_open', 'La course part d\'un événement publié, avant ses résultats.');
        }
        if ($e->isCourseStarted()) {
            throw EventError::conflict('course_started', 'La course est déjà partie.');
        }
        if (EventMoment::registrationOpen($e, $this->clock->now())) {
            throw EventError::conflict('registration_open', 'Les inscriptions sont encore ouvertes : le top départ se donne après leur clôture.');
        }
        $steps = $this->queries->steps($e);
        $this->assertReady($steps);

        $groups = [];
        if ($e->isTeam()) {
            ['teams' => $teams, 'unplaced' => $unplaced] = $this->results->presentTeams($e);
            if ($unplaced !== []) {
                throw EventError::conflict('teams_unsettled', sprintf('%s %s sans équipe : tire ou compose les équipes d\'abord.', self::people($unplaced), count($unplaced) > 1 ? 'sont présents' : 'est présent'));
            }
            foreach ($teams as $row) {
                if (!$row['classable']) {
                    throw EventError::conflict('team_short', sprintf('%s a moins de %d membres présents : complète-la ou dissous-la.', self::teamName($row['team'], $row['members']), $e->getTeamMin()));
                }
                $groups[] = ['team' => $row['team'], 'members' => $row['members']];
            }
        } else {
            $presents = array_values($this->results->presents($e));
            usort($presents, fn ($a, $b) => [$a->getRegisteredAt(), $a->getId()] <=> [$b->getRegisteredAt(), $b->getId()]);
            foreach ($presents as $registration) {
                $groups[] = ['team' => null, 'members' => [$registration]];
            }
        }
        if ($groups === []) {
            throw EventError::conflict('no_runner', 'Aucun coureur présent : pointe les présents d\'abord.');
        }
        $holders = [];
        foreach ($steps as $step) {
            $holders[$step->getHolder()->getId()] = true;
        }
        $holding = [];
        foreach ($groups as $group) {
            foreach ($group['members'] as $registration) {
                if (isset($holders[$registration->getUser()->getId()])) {
                    $holding[] = $registration;
                }
            }
        }
        if ($holding !== []) {
            throw EventError::conflict('holder_runs', sprintf('%s tient une étape et court aussi : confie l\'étape à quelqu\'un d\'autre ou retire-le des coureurs.', self::people($holding)));
        }

        return ['steps' => $steps, 'groups' => $groups];
    }

    /** @param list<CourseStep> $steps */
    private function assertReady(array $steps): void
    {
        if ($steps === []) {
            throw EventError::conflict('course_not_ready', 'Ajoute au moins une étape (la dernière est l\'arrivée).');
        }
        foreach ($steps as $step) {
            $missing = array_keys(array_filter([
                'un donneur' => $step->getHolder() === null,
                'un indice' => $step->getClue() === null,
                'un mot de passe' => $step->getPassword() === null,
            ]));
            if ($missing !== []) {
                throw EventError::conflict('course_not_ready', sprintf('L\'étape %d (%s) n\'a pas %s.', $step->getPosition(), $step->getCharacterName(), implode(', ni ', $missing)));
            }
        }
    }

    // ── La validation ──────────────────────────────────────────────────────────────────────

    /**
     * Le mot de passe tapé par un coureur (n'importe quel membre de l'équipe) : seul celui de son étape
     * en cours compte. 5 essais ratés par minute et par coureur ; un raté est compté (`failed_attempts`)
     * et le message reste général.
     *
     * @return array{runner: CourseRunner, checkpoint: CourseCheckpoint, finished: bool, next: ?CourseStep}
     */
    public function code(CommunityEvent $e, User $user, mixed $typed): array
    {
        self::assertOrientation($e);
        $typed = is_string($typed) ? trim($typed) : '';
        if ($typed === '' || mb_strlen($typed) > 100) {
            throw EventError::invalid('Tape le mot de passe que le donneur t\'a donné.');
        }
        $runner = $this->queries->runnerOf($e, $user) ?? throw self::notRunning();
        $limiter = $this->codeLimiter->create('runner-' . $runner->getId());
        if ($limiter->consume(0)->getRemainingTokens() <= 0) {
            throw EventError::tooMany('Trop de mots de passe faux : attends une minute avant de réessayer.');
        }

        $outcome = $this->lock->run($e, function (CommunityEvent $e) use ($runner, $user, $typed) {
            $this->em->refresh($runner);
            $checkpoint = $this->currentFor($e, $runner);
            if (!CoursePassword::matches($checkpoint->getStep()->getPassword(), $typed)) {
                $checkpoint->failedAttempt();

                return null; // enregistré : le refus part après la transaction
            }

            return $this->validateLocked($e, $runner, $checkpoint, V::CODE, $user);
        });
        if ($outcome === null) {
            $limiter->consume();
            throw EventError::refused('wrong_code', 'Ce n\'est pas le bon mot de passe.');
        }

        return $this->arrived($e, $outcome);
    }

    /** Le donneur valide un coureur sur son étape, seulement si c'est l'étape en cours de ce coureur. */
    public function holderValidate(CommunityEvent $e, User $holder, int $stepId, int $runnerId): array
    {
        self::assertOrientation($e);

        return $this->arrived($e, $this->lock->run($e, function (CommunityEvent $e) use ($holder, $stepId, $runnerId) {
            $step = $this->queries->step($e, $stepId);
            if (!$step->isHeldBy($holder)) {
                throw new EventError('not_holder', 'Ce n\'est pas ton étape.', 403);
            }
            $runner = $this->queries->runner($e, $runnerId);
            $checkpoint = $this->currentFor($e, $runner);
            if ($checkpoint->getStep() !== $step) {
                throw EventError::conflict('not_at_step', 'Ce coureur n\'est pas (ou plus) à ton étape.');
            }

            return $this->validateLocked($e, $runner, $checkpoint, V::HOLDER, $holder);
        }));
    }

    /** L'animateur valide l'étape en cours de n'importe quel coureur. */
    public function managerValidate(CommunityEvent $e, User $by, int $runnerId): array
    {
        self::assertOrientation($e);

        return $this->arrived($e, $this->lock->run($e, function (CommunityEvent $e) use ($by, $runnerId) {
            $runner = $this->queries->runner($e, $runnerId);

            return $this->validateLocked($e, $runner, $this->currentFor($e, $runner), V::MANAGER, $by);
        }));
    }

    /** @return array{runner: CourseRunner, checkpoint: CourseCheckpoint, finished: bool, next: ?CourseStep} */
    private function validateLocked(CommunityEvent $e, CourseRunner $runner, CourseCheckpoint $checkpoint, string $method, User $by): array
    {
        $now = $this->clock->now();
        $checkpoint->validate($method, $by, $now);
        $next = $this->queries->route($runner, $this->queries->steps($e))->after($checkpoint->getStep());
        if ($next === null) {
            $runner->setFinishedAt($now);
        } else {
            $this->em->persist(new CourseCheckpoint($runner, $next, $now));
        }
        $e->bumpCourse();

        return ['runner' => $runner, 'checkpoint' => $checkpoint, 'finished' => $next === null, 'next' => $next];
    }

    /**
     * L'animateur annule la dernière validation d'un coureur : l'étape redevient en cours, le passage
     * suivant disparaît, l'arrivée s'efface ; l'annulation part au journal de la course.
     */
    public function cancelLast(CommunityEvent $e, User $by, int $runnerId): CourseRunner
    {
        self::assertOrientation($e);

        return $this->lock->run($e, function (CommunityEvent $e) use ($by, $runnerId) {
            self::assertRunning($e);
            $runner = $this->queries->runner($e, $runnerId);
            $this->em->refresh($runner);
            if ($runner->isAbandoned()) {
                throw EventError::conflict('runner_done', 'Ce coureur a abandonné.');
            }
            $last = $this->queries->lastValidated($runner) ?? throw EventError::conflict('nothing_to_cancel', 'Ce coureur n\'a encore validé aucune étape.');
            $current = $this->queries->current($runner);
            if ($current !== null) {
                $this->em->remove($current);
            }
            $text = sprintf('%s, validée %s à %s', $last->getStep()->getCharacterName(), self::METHOD_LABELS[$last->getMethod()] ?? '', EventFormat::hour($last->getValidatedAt()));
            $last->unvalidate();
            $runner->setFinishedAt(null);
            $this->log($e, V::LOG_CANCEL, $runner, $last->getStep(), $text, $by);
            $e->bumpCourse();

            return $runner;
        });
    }

    // ── Les aides ──────────────────────────────────────────────────────────────────────────

    /** L'heure où l'indice de secours d'un passage est disponible. */
    public static function backupAt(CommunityEvent $e, CourseCheckpoint $c): \DateTimeImmutable
    {
        return $c->getStartedAt()->modify(sprintf('+%d minutes', $e->getBackupAfterMin()));
    }

    /** L'heure où la zone est disponible : null tant que l'indice de secours n'a pas été vu. */
    public static function zoneAt(CommunityEvent $e, CourseCheckpoint $c): ?\DateTimeImmutable
    {
        return $c->getBackupSeenAt()?->modify(sprintf('+%d minutes', $e->getZoneAfterMin()));
    }

    /** Voir l'indice de secours (spec § 3) : disponible `course_backup_after_min` après le début de l'étape. */
    public function seeBackup(CommunityEvent $e, User $user): CourseCheckpoint
    {
        return $this->aid($e, $user, function (CommunityEvent $e, CourseCheckpoint $c, \DateTimeImmutable $now) {
            if ($c->getStep()->getBackupClue() === null) {
                throw EventError::conflict('no_aid', 'Cette étape n\'a pas d\'indice de secours.');
            }
            $at = self::backupAt($e, $c);
            if ($now < $at) {
                throw EventError::conflict('too_early', sprintf('L\'indice de secours arrive à %s.', EventFormat::hour($at)));
            }
            if ($c->getBackupSeenAt() === null) {
                $c->setBackupSeenAt($now);
                $e->bumpCourse();
            }
        });
    }

    /** Voir la zone : disponible `course_zone_after_min` après avoir vu l'indice de secours. */
    public function seeZone(CommunityEvent $e, User $user): CourseCheckpoint
    {
        return $this->aid($e, $user, function (CommunityEvent $e, CourseCheckpoint $c, \DateTimeImmutable $now) {
            $at = self::zoneAt($e, $c);
            if ($at === null) {
                throw EventError::conflict('backup_first', 'La zone se débloque après l\'indice de secours.');
            }
            if ($c->getStep()->getZone() === null) {
                throw EventError::conflict('no_aid', 'Cette étape n\'a pas de zone.');
            }
            if ($now < $at) {
                throw EventError::conflict('too_early', sprintf('La zone arrive à %s.', EventFormat::hour($at)));
            }
            if ($c->getZoneSeenAt() === null) {
                $c->setZoneSeenAt($now);
                $e->bumpCourse();
            }
        });
    }

    private function aid(CommunityEvent $e, User $user, callable $see): CourseCheckpoint
    {
        self::assertOrientation($e);
        $runner = $this->queries->runnerOf($e, $user) ?? throw self::notRunning();

        return $this->lock->run($e, function (CommunityEvent $e) use ($runner, $see) {
            $this->em->refresh($runner);
            $checkpoint = $this->currentFor($e, $runner);
            $see($e, $checkpoint, $this->clock->now());

            return $checkpoint;
        });
    }

    // ── L'abandon, le message, la fin ──────────────────────────────────────────────────────

    /** L'abandon déclaré par le coureur : lui-même en individuel, le capitaine par équipes. */
    public function abandon(CommunityEvent $e, User $user): CourseRunner
    {
        self::assertOrientation($e);
        $runner = $this->queries->runnerOf($e, $user) ?? throw self::notRunning();
        if ($runner->getTeam() !== null && !$runner->getTeam()->isCaptain($user)) {
            throw EventError::forbidden('Seul le capitaine déclare l\'abandon de l\'équipe.');
        }

        return $this->lock->run($e, fn (CommunityEvent $e) => $this->abandonLocked($e, $runner, $user));
    }

    public function managerAbandon(CommunityEvent $e, User $by, int $runnerId): CourseRunner
    {
        self::assertOrientation($e);

        return $this->lock->run($e, fn (CommunityEvent $e) => $this->abandonLocked($e, $this->queries->runner($e, $runnerId), $by));
    }

    private function abandonLocked(CommunityEvent $e, CourseRunner $runner, User $by): CourseRunner
    {
        $this->em->refresh($runner);
        $this->currentFor($e, $runner); // la course tourne et le coureur aussi
        $now = $this->clock->now();
        $runner->setAbandonedAt($now);
        $this->log($e, V::LOG_ABANDON, $runner, null, null, $by);
        $e->bumpCourse();

        return $runner;
    }

    /** Un message de l'animateur à tous les coureurs (spec § 4), de la préparation à la fin de la course. */
    public function message(CommunityEvent $e, User $by, mixed $text): CommunityEvent
    {
        self::assertOrientation($e);
        $text = Text::required(is_string($text) ? $text : null, V::COURSE_MESSAGE_MAX, 'Le message');

        return $this->lock->run($e, function (CommunityEvent $e) use ($by, $text) {
            self::assertRunning($e);
            $now = $this->clock->now();
            $e->setCourseMessage($text, $now);
            $this->log($e, V::LOG_MESSAGE, null, null, $text, $by);
            $this->announce->message($e, $text);
            $e->bumpCourse();

            return $e;
        });
    }

    /** « Terminer la course » : tout se fige ; le classement préremplit les résultats (ResultsService). */
    public function finish(CommunityEvent $e, User $by): CommunityEvent
    {
        self::assertOrientation($e);

        return $this->lock->run($e, function (CommunityEvent $e) use ($by) {
            self::assertRunning($e);
            $now = $this->clock->now();
            $e->setCourseFinishedAt($now)->bumpCourse()->touch($now);
            $this->announce->finished($e, $by);

            return $e;
        });
    }

    /** Le message de fin (null = celui que prépare le serveur) et « Dévoiler le parcours » (réponse 5). */
    public function setEnding(CommunityEvent $e, array $data): CommunityEvent
    {
        self::assertOrientation($e);
        $message = array_key_exists('endMessage', $data)
            ? Text::clean(is_string($data['endMessage']) ? $data['endMessage'] : null, V::COURSE_END_MESSAGE_MAX, 'Le message de fin')
            : false;
        $revealed = $data['revealed'] ?? null;
        if ($revealed !== null && !is_bool($revealed)) {
            throw EventError::invalid('« Dévoiler le parcours » vaut vrai ou faux.');
        }

        return $this->lock->run($e, function (CommunityEvent $e) use ($message, $revealed) {
            if ($e->isCancelled()) {
                throw EventError::refused('not_open', 'Cet événement est annulé.');
            }
            $message !== false && $e->setCourseEndMessage($message);
            $revealed !== null && $e->setCourseRevealed($revealed);
            $e->bumpCourse()->touch($this->clock->now());

            return $e;
        });
    }

    // ── Les garde-fous ─────────────────────────────────────────────────────────────────────

    /** L'étape en cours du coureur, sous le verrou ; refus si la course ou le coureur ne tournent pas. */
    private function currentFor(CommunityEvent $e, CourseRunner $runner): CourseCheckpoint
    {
        self::assertRunning($e);
        if (!$runner->isRunning()) {
            throw EventError::conflict('runner_done', $runner->isFinished() ? 'Ce coureur a déjà franchi l\'arrivée.' : 'Ce coureur a abandonné.');
        }

        return $this->queries->current($runner) ?? throw EventError::conflict('runner_done', 'Ce coureur n\'a plus d\'étape en cours.');
    }

    private function log(CommunityEvent $e, string $kind, ?CourseRunner $runner, ?CourseStep $step, ?string $text, User $by): void
    {
        $this->em->persist(new CourseLog($e, $kind, $runner, $step, $text === null ? null : mb_substr($text, 0, V::COURSE_MESSAGE_MAX), $by, $this->clock->now()));
    }

    private function assertRegistrationOpen(CommunityEvent $e): void
    {
        if (!EventMoment::registrationOpen($e, $this->clock->now())) {
            throw EventError::refused('registration_closed', 'Les propositions d\'aide sont closes avec les inscriptions : écris à l\'animateur.');
        }
    }

    /**
     * Une arrivée part sur Discord une fois la transaction validée (une validation annulée ensuite
     * ne la reprend pas : le direct et les résultats, eux, suivent).
     *
     * @param array{runner: CourseRunner, checkpoint: CourseCheckpoint, finished: bool, next: ?CourseCheckpoint} $outcome
     */
    private function arrived(CommunityEvent $e, array $outcome): array
    {
        if ($outcome['finished']) {
            $this->announce->arrival($e, $outcome['runner']);
        }

        return $outcome;
    }

    private static function assertOrientation(CommunityEvent $e): void
    {
        if (!$e->isOrientation()) {
            throw EventError::notFound('Cet événement n\'est pas une course d\'orientation.');
        }
    }

    private static function assertEditable(CommunityEvent $e): void
    {
        if ($e->isClosed() || $e->isCancelled()) {
            throw EventError::refused('not_open', $e->isClosed() ? 'Les résultats sont publiés : rouvre-les d\'abord.' : 'Cet événement est annulé.');
        }
    }

    private static function assertRunning(CommunityEvent $e): void
    {
        if ($e->getStatus() !== V::PUBLISHED || !$e->isCourseRunning()) {
            throw EventError::conflict('course_not_running', $e->isCourseStarted() ? 'La course est terminée.' : 'La course n\'a pas encore commencé.');
        }
    }

    private static function notRunning(): EventError
    {
        return EventError::notFound('Tu ne cours pas cette course.');
    }

    /** @param list<\App\Entity\Events\Registration> $members */
    private static function teamName(\App\Entity\Events\Team $team, array $members): string
    {
        $captain = null;
        foreach ($members as $registration) {
            if ($team->isCaptain($registration->getUser())) {
                $captain = $registration->getCharacter()?->getPseudo();
            }
        }

        return TeamRoster::label($team, $captain);
    }

    /** @param list<\App\Entity\Events\Registration> $registrations */
    private static function people(array $registrations): string
    {
        return implode(', ', array_map(fn ($r) => $r->getCharacter()?->getPseudo() ?? $r->getUser()->getUsername(), $registrations));
    }
}
