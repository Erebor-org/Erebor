<?php

namespace App\Events;

use App\Entity\Characters;
use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Les inscriptions (spec 12, § 8) : avec le personnage principal seulement, jusqu'à la clôture ;
 * la liste d'attente quand c'est plein ; au désistement, le premier de la liste prend la place
 * (et reçoit une cloche). Après la clôture, la liste d'attente ne bouge plus ; seul un
 * gestionnaire inscrit encore quelqu'un (même complet).
 *
 * Le concours de skin n'a pas d'inscription directe : déposer son skin inscrit (SkinService).
 *
 * Par équipes (lot 12.1) : en équipes libres, on ne s'inscrit pas seul (TeamService crée, fait
 * rejoindre ou accepter, par `enrolLocked()`, sous le même verrou), les places comptent les
 * équipes et il n'y a pas de liste d'attente ; se désinscrire, c'est quitter son équipe
 * (TeamRoster::detach). En tirage au sort, l'inscription reste individuelle.
 */
final class RegistrationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly EventLock $lock,
        private readonly EventMembers $members,
        private readonly EventSiteNotifications $bell,
        private readonly TeamRoster $roster,
        private readonly TeamNotifications $teamBell,
        private readonly CourseQueries $course,
    ) {
    }

    public function find(CommunityEvent $e, User $user): ?Registration
    {
        return $this->em->getRepository(Registration::class)->findOneBy(['event' => $e, 'user' => $user]);
    }

    /** @return list<Registration> inscrits (REGISTERED) puis liste d'attente, chacun dans l'ordre d'arrivée */
    public function active(CommunityEvent $e): array
    {
        $rows = $this->em->getRepository(Registration::class)->findBy(['event' => $e, 'status' => [V::REGISTERED, V::WAITLIST]], ['registeredAt' => 'ASC', 'id' => 'ASC']);
        usort($rows, fn (Registration $a, Registration $b) => ($a->isWaitlisted() <=> $b->isWaitlisted()));

        return $rows;
    }

    public function register(CommunityEvent $e, User $user, ?int $prospection): Registration
    {
        if ($e->isSkin()) {
            throw EventError::refused('skin_upload', 'Pour participer au concours, dépose ton skin.');
        }
        self::assertNotFreeTeams($e);

        return $this->enrol($e, $user, $prospection);
    }

    /** L'inscription par le dépôt d'un skin (SkinService) : mêmes règles, sans prospection. */
    public function enrol(CommunityEvent $e, User $user, ?int $prospection): Registration
    {
        self::assertNotFreeTeams($e);
        $character = $this->members->main($user);
        $prospection = $this->prospection($e, $prospection);

        return $this->lock->run($e, function (CommunityEvent $e) use ($user, $character, $prospection) {
            if (!EventMoment::registrationOpen($e, $this->clock->now())) {
                throw EventError::refused('registration_closed', 'Les inscriptions sont closes.');
            }

            return $this->enrolLocked($e, $user, $character, $prospection, $this->isFull($e) ? V::WAITLIST : V::REGISTERED);
        });
    }

    /**
     * Le cœur de l'inscription, appelé sous le verrou de l'événement (ici ou par TeamService) : une
     * seule ligne par membre, reprise en fin de file s'il s'était désinscrit.
     */
    public function enrolLocked(CommunityEvent $e, User $user, Characters $character, ?int $prospection, string $status): Registration
    {
        $now = $this->clock->now();
        $this->assertNotHelper($e, $user, 'Tu t\'es proposé pour aider à l\'organisation : retire ta proposition pour courir.');
        $registration = $this->find($e, $user);
        if ($registration?->isActive()) {
            throw EventError::conflict('already_registered', 'Tu es déjà inscrit.');
        }
        if ($registration === null) {
            $registration = new Registration($e, $user, $character, $status, $now);
            $this->em->persist($registration);
        } else {
            $registration->register($status, $character, $now); // se réinscrire : en fin de file
        }
        $registration->setProspection($prospection);
        $this->em->flush();

        return $registration;
    }

    /** Les contrôles d'une inscription, sans rien écrire (avant de traiter l'image d'un skin). */
    public function assertCanEnrol(CommunityEvent $e, User $user): void
    {
        $this->members->main($user);
        if (!EventMoment::registrationOpen($e, $this->clock->now())) {
            throw EventError::refused('registration_closed', $e->isSkin() ? 'Le dépôt des skins est clos.' : 'Les inscriptions sont closes.');
        }
    }

    public function updateProspection(CommunityEvent $e, User $user, ?int $prospection): Registration
    {
        $prospection = $this->prospection($e, $prospection);
        $registration = $this->find($e, $user);
        if ($registration === null || !$registration->isActive()) {
            throw EventError::notFound('Tu n\'es pas inscrit à cet événement.');
        }
        if (!EventMoment::registrationOpen($e, $this->clock->now())) {
            throw EventError::refused('registration_closed', 'Les inscriptions sont closes : demande à l\'animateur.');
        }
        $registration->setProspection($prospection);
        $this->em->flush();

        return $registration;
    }

    /** Se désinscrire, jusqu'à la clôture. @return ?Registration l'inscription promue depuis la liste d'attente */
    public function withdraw(CommunityEvent $e, User $user): ?Registration
    {
        return $this->lock->run($e, function (CommunityEvent $e) use ($user) {
            $registration = $this->find($e, $user);
            if ($registration === null || !$registration->isActive()) {
                throw EventError::notFound('Tu n\'es pas inscrit à cet événement.');
            }
            if (!EventMoment::registrationOpen($e, $this->clock->now())) {
                throw EventError::refused('registration_closed', 'Les inscriptions sont closes : demande à l\'animateur de te retirer.');
            }

            return $this->remove($e, $registration, true);
        });
    }

    /** Un gestionnaire inscrit un membre, même complet ou clos (l'écran prévient du dépassement). */
    public function adminRegister(CommunityEvent $e, User $member, ?int $prospection): Registration
    {
        if ($e->isFreeTeams()) {
            throw EventError::refused('team_required', 'En équipes libres, inscris ce membre dans une équipe (onglet Équipes).');
        }
        $character = $this->members->main($member);
        $prospection = $this->prospection($e, $prospection);
        if ($e->isClosed() || $e->isCancelled() || $e->isDraft()) {
            throw EventError::refused('not_open', 'Cet événement n\'accepte plus d\'inscription.');
        }

        return $this->lock->run($e, function (CommunityEvent $e) use ($member, $character, $prospection) {
            $this->assertNotRacing($e);
            $this->assertNotHelper($e, $member, 'Ce membre aide à l\'organisation de la course : il ne peut pas courir.');
            $registration = $this->find($e, $member);
            if ($registration?->isRegistered()) {
                throw EventError::conflict('already_registered', 'Ce membre est déjà inscrit.');
            }
            if ($registration === null) {
                $registration = new Registration($e, $member, $character, V::REGISTERED, $this->clock->now());
                $this->em->persist($registration);
            } elseif ($registration->isWaitlisted()) {
                $registration->promote();
            } else {
                $registration->register(V::REGISTERED, $character, $this->clock->now());
            }
            $registration->setProspection($prospection ?? $registration->getProspection());
            $this->em->flush();

            return $registration;
        });
    }

    /** Un gestionnaire retire un membre. La liste d'attente ne remonte que tant que les inscriptions sont ouvertes. */
    public function adminRemove(CommunityEvent $e, User $member): ?Registration
    {
        return $this->lock->run($e, function (CommunityEvent $e) use ($member) {
            $this->assertNotRacing($e);
            $registration = $this->find($e, $member);
            if ($registration === null || !$registration->isActive()) {
                throw EventError::notFound('Ce membre n\'est pas inscrit.');
            }

            return $this->remove($e, $registration, EventMoment::registrationOpen($e, $this->clock->now()), TeamNotifications::HOW_ADMIN);
        });
    }

    /** Pointer présent (true), absent (false) ou « pas encore pointé » (null). */
    public function setPresent(CommunityEvent $e, User $member, ?bool $present): Registration
    {
        $registration = $this->find($e, $member);
        if ($registration === null || !$registration->isRegistered()) {
            throw EventError::notFound('Ce membre n\'est pas inscrit.');
        }
        if ($e->isClosed() || $e->isCancelled()) {
            throw EventError::refused('closed', 'Les résultats sont publiés : rouvre-les d\'abord.');
        }
        $this->assertNotRacing($e);
        $registration->setPresent($present);
        $this->em->flush();

        return $registration;
    }

    /** Plein : les inscrits atteignent les places ; en équipes libres, les places comptent les équipes. */
    /**
     * La course d'orientation partie (lot 12.2, spec 12.2 § 3) : les coureurs sont nés des présents et
     * des équipes, qui ne bougent plus.
     */
    public function assertNotRacing(CommunityEvent $e): void
    {
        if ($e->isOrientation() && $e->isCourseStarted()) {
            throw EventError::conflict('course_started', 'La course est partie : les coureurs, les présents et les équipes sont figés.');
        }
    }

    /** Un volontaire de la course d'orientation ne peut pas être inscrit (spec 12.2 § 2). */
    private function assertNotHelper(CommunityEvent $e, User $user, string $message): void
    {
        if ($e->isOrientation() && $this->course->isHelper($e, $user)) {
            throw EventError::conflict('helper', $message);
        }
    }

    public function isFull(CommunityEvent $e): bool
    {
        if ($e->getCapacity() === null) {
            return false;
        }

        return ($e->isFreeTeams() ? $this->roster->activeCount($e) : $this->countRegistered($e)) >= $e->getCapacity();
    }

    public function countRegistered(CommunityEvent $e): int
    {
        return (int) $this->em->getConnection()->fetchOne(
            'SELECT count(*) FROM community_event_registration WHERE event_id = :e AND status = :s',
            ['e' => $e->getId(), 's' => V::REGISTERED],
        );
    }

    /**
     * Désinscrire (sous le verrou) : quitter son équipe d'abord, puis la liste d'attente remonte.
     * @return ?Registration l'inscription promue depuis la liste d'attente
     */
    public function removeLocked(CommunityEvent $e, Registration $registration, bool $promote, string $how): ?Registration
    {
        return $this->remove($e, $registration, $promote, $how);
    }

    /** @param string $how qui le retire, pour la cloche de l'équipe (TeamNotifications::HOW_*) */
    private function remove(CommunityEvent $e, Registration $registration, bool $promote, string $how = TeamNotifications::HOW_LEFT): ?Registration
    {
        $wasRegistered = $registration->isRegistered();
        $team = $registration->getTeam();
        $name = $team !== null ? $this->teamBell->name($team) : '';
        $detached = $this->roster->detach($registration);
        if ($team !== null) {
            $this->teamBell->departed($detached, $registration->getUser(), $name, $how);
        }
        $registration->withdraw($this->clock->now());
        $this->em->flush();
        $promoted = null;
        if ($promote && $wasRegistered && !$this->isFull($e)) {
            $promoted = $this->em->getRepository(Registration::class)->findOneBy(['event' => $e, 'status' => V::WAITLIST], ['registeredAt' => 'ASC', 'id' => 'ASC']);
            if ($promoted !== null) {
                $promoted->promote();
                $this->bell->promoted($e, $promoted->getUser());
                $this->em->flush();
            }
        }

        return $promoted;
    }

    /** La prospection déclarée : obligatoire au loto (bornes du lot 12), ignorée ailleurs. */
    public function prospection(CommunityEvent $e, ?int $prospection): ?int
    {
        if (!$e->isLoto()) {
            return null;
        }
        if ($prospection === null) {
            throw EventError::invalid('Indique ta prospection, Dofus Kaliptus équipé.');
        }
        if ($prospection < V::PROSPECTION_MIN || $prospection > V::PROSPECTION_MAX) {
            throw EventError::invalid(sprintf('La prospection va de %d à %d.', V::PROSPECTION_MIN, V::PROSPECTION_MAX));
        }

        return $prospection;
    }

    private static function assertNotFreeTeams(CommunityEvent $e): void
    {
        if ($e->isFreeTeams()) {
            throw EventError::refused('team_required', 'Cet événement se joue par équipes : crée ton équipe ou rejoins-en une.');
        }
    }
}
