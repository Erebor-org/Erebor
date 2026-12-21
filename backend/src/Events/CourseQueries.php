<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\CourseCheckpoint;
use App\Entity\Events\CourseHelper;
use App\Entity\Events\CourseRunner;
use App\Entity\Events\CourseStep;
use App\Entity\Events\Registration;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

/**
 * Les lectures de la course d'orientation (lot 12.2) : étapes, volontaires, coureurs et leurs
 * passages, le classement. Aucune écriture ici (CourseService), aucune mise en forme (CourseView).
 *
 * Les passages en cours sont relus avec HINT_REFRESH : sous le verrou de l'événement, on décide
 * toujours sur l'état de la base, même si l'objet était déjà chargé.
 */
final class CourseQueries
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return list<CourseStep> dans l'ordre du parcours */
    public function steps(CommunityEvent $e): array
    {
        return $this->em->getRepository(CourseStep::class)->findBy(['event' => $e], ['position' => 'ASC']);
    }

    public function step(CommunityEvent $e, int $stepId): CourseStep
    {
        $step = $this->em->find(CourseStep::class, $stepId);
        if ($step === null || $step->getEvent()->getId() !== $e->getId()) {
            throw EventError::notFound('Étape introuvable.');
        }

        return $step;
    }

    /** @return list<CourseStep> les étapes que tient ce membre */
    public function heldBy(CommunityEvent $e, User $user): array
    {
        return $this->em->getRepository(CourseStep::class)->findBy(['event' => $e, 'holder' => $user], ['position' => 'ASC']);
    }

    /** @return list<CourseHelper> */
    public function helpers(CommunityEvent $e): array
    {
        return $this->em->getRepository(CourseHelper::class)->findBy(['event' => $e], ['createdAt' => 'ASC']);
    }

    public function isHelper(CommunityEvent $e, User $user): bool
    {
        return $this->helper($e, $user) !== null;
    }

    public function helper(CommunityEvent $e, User $user): ?CourseHelper
    {
        return $this->em->getRepository(CourseHelper::class)->findOneBy(['event' => $e, 'user' => $user]);
    }

    /** @return list<CourseRunner> dans l'ordre du top départ */
    public function runners(CommunityEvent $e): array
    {
        return $this->em->getRepository(CourseRunner::class)->findBy(['event' => $e], ['id' => 'ASC']);
    }

    public function runner(CommunityEvent $e, int $runnerId): CourseRunner
    {
        $runner = $this->em->find(CourseRunner::class, $runnerId);
        if ($runner === null || $runner->getEvent()->getId() !== $e->getId()) {
            throw EventError::notFound('Coureur introuvable.');
        }

        return $runner;
    }

    /**
     * Le coureur de ce membre : lui-même en individuel, son équipe par équipes (s'il en est un membre
     * présent). Null s'il ne court pas.
     */
    public function runnerOf(CommunityEvent $e, User $user): ?CourseRunner
    {
        $registration = $this->em->getRepository(Registration::class)->findOneBy(['event' => $e, 'user' => $user]);
        if ($registration === null || !$registration->countsAsPresent()) {
            return null;
        }
        if ($e->isTeam()) {
            $team = $registration->getTeam();

            return $team === null ? null : $this->em->getRepository(CourseRunner::class)->findOneBy(['event' => $e, 'team' => $team]);
        }

        return $this->em->getRepository(CourseRunner::class)->findOneBy(['event' => $e, 'user' => $user]);
    }

    /** @return list<Registration> les membres présents qui courent sous ce coureur */
    public function members(CourseRunner $runner): array
    {
        $criteria = $runner->getTeam() !== null
            ? ['event' => $runner->getEvent(), 'team' => $runner->getTeam(), 'status' => V::REGISTERED]
            : ['event' => $runner->getEvent(), 'user' => $runner->getUser(), 'status' => V::REGISTERED];
        $registrations = $this->em->getRepository(Registration::class)->findBy($criteria, ['registeredAt' => 'ASC', 'id' => 'ASC']);

        return array_values(array_filter($registrations, fn (Registration $r) => $r->countsAsPresent()));
    }

    /** L'étape en cours du coureur (son passage non validé), relue en base. */
    public function current(CourseRunner $runner): ?CourseCheckpoint
    {
        return $this->em->createQuery('SELECT c FROM ' . CourseCheckpoint::class . ' c WHERE c.runner = :r AND c.validatedAt IS NULL ORDER BY c.id DESC')
            ->setParameter('r', $runner)
            ->setMaxResults(1)
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }

    /** Le dernier passage validé du coureur, relu en base. */
    public function lastValidated(CourseRunner $runner): ?CourseCheckpoint
    {
        return $this->em->createQuery('SELECT c FROM ' . CourseCheckpoint::class . ' c WHERE c.runner = :r AND c.validatedAt IS NOT NULL ORDER BY c.validatedAt DESC, c.id DESC')
            ->setParameter('r', $runner)
            ->setMaxResults(1)
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }

    /** @return list<CourseCheckpoint> les passages du coureur, dans l'ordre */
    public function checkpoints(CourseRunner $runner): array
    {
        return $this->em->getRepository(CourseCheckpoint::class)->findBy(['runner' => $runner], ['startedAt' => 'ASC', 'id' => 'ASC']);
    }

    /** @return array<int, list<CourseCheckpoint>> tous les passages de la course, par id de coureur */
    public function checkpointsByRunner(CommunityEvent $e): array
    {
        $rows = $this->em->createQuery('SELECT c, s FROM ' . CourseCheckpoint::class . ' c JOIN c.runner r JOIN c.step s WHERE r.event = :e ORDER BY c.startedAt ASC, c.id ASC')
            ->setParameter('e', $e)
            ->getResult();
        $out = [];
        foreach ($rows as $checkpoint) {
            $out[$checkpoint->getRunner()->getId()][] = $checkpoint;
        }

        return $out;
    }

    public function route(CourseRunner $runner, array $steps): CourseRoute
    {
        return CourseRoute::of($steps, $runner->getStartOffset());
    }

    /**
     * Le classement (CourseRanking) avec, pour chaque coureur, ses étapes passées et les aides vues.
     *
     * @return list<array{runner: CourseRunner, place: int, chrono: ?int, validated: int, lastValidatedAt: ?\DateTimeImmutable, backup: bool, zone: bool}>
     */
    public function ranking(CommunityEvent $e): array
    {
        $started = $e->getCourseStartedAt();
        if ($started === null) {
            return [];
        }
        $byRunner = $this->checkpointsByRunner($e);
        $runners = [];
        $rows = [];
        foreach ($this->runners($e) as $runner) {
            $checkpoints = $byRunner[$runner->getId()] ?? [];
            $validated = array_values(array_filter($checkpoints, fn (CourseCheckpoint $c) => $c->isValidated()));
            $last = null;
            foreach ($validated as $c) {
                $last = $last === null || $c->getValidatedAt() > $last ? $c->getValidatedAt() : $last;
            }
            $runners[$runner->getId()] = [
                'runner' => $runner,
                'validated' => count($validated),
                'lastValidatedAt' => $last,
                'backup' => array_filter($checkpoints, fn (CourseCheckpoint $c) => $c->getBackupSeenAt() !== null) !== [],
                'zone' => array_filter($checkpoints, fn (CourseCheckpoint $c) => $c->getZoneSeenAt() !== null) !== [],
            ];
            $rows[] = ['key' => $runner->getId(), 'finishedAt' => $runner->getFinishedAt(), 'validated' => count($validated), 'lastValidatedAt' => $last];
        }

        return array_map(
            fn (array $r) => ['runner' => $runners[$r['key']]['runner'], 'place' => $r['place'], 'chrono' => $r['chrono']] + $runners[$r['key']],
            CourseRanking::rank($started, $rows),
        );
    }

    /** Les aides utilisées : « sans aide », « indice de secours », « indice de secours et zone ». */
    public static function aidsText(bool $backup, bool $zone): string
    {
        return $zone ? 'indice de secours et zone' : ($backup ? 'indice de secours' : 'sans aide');
    }

    /**
     * La note proposée aux résultats (réponse 8) : « 36:04 · sans aide » pour un arrivé ;
     * « 3 étapes sur 6 · abandon · indice de secours » sinon.
     *
     * @param array{chrono: ?int, validated: int, backup: bool, zone: bool, runner: CourseRunner} $row
     */
    public function resultNote(array $row, int $stepCount): string
    {
        $parts = [];
        if ($row['chrono'] !== null) {
            $parts[] = CourseRanking::chronoText($row['chrono']);
        } else {
            $parts[] = sprintf('%d étape%s sur %d', $row['validated'], $row['validated'] > 1 ? 's' : '', $stepCount);
            if ($row['runner']->isAbandoned()) {
                $parts[] = 'abandon';
            }
        }
        $parts[] = self::aidsText($row['backup'], $row['zone']);

        return implode(' · ', $parts);
    }
}
