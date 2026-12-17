<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\Events\Result;
use App\Entity\Events\Team;
use App\Entity\Events\TeamInvite;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Les équipes (lot 12.1, spec 12.1 § 4 et § 5, réponses de Damien du 17 décembre 2026).
 *
 * - **Équipes libres** (`FREE`), jusqu'à la clôture : créer son équipe (on en devient capitaine),
 *   rejoindre une équipe ouverte, accepter ou refuser une invitation ; le capitaine invite, renomme,
 *   ouvre ou ferme, retire, passe le rôle. Créer, rejoindre et accepter inscrivent le membre par le
 *   chemin du lot 12 (principal actif, clôture), sous le verrou de l'événement. Pas de liste
 *   d'attente d'équipes. Une équipe d'un seul membre attend ses coéquipiers.
 * - **Tirage au sort** (`DRAW`) : l'inscription est individuelle ; l'animateur tire les équipes
 *   parmi les présents (tailles aussi égales que possible), les retouche, puis les annonce.
 * - **L'animateur** peut tout faire, aussi après la clôture : créer, composer, déplacer, nommer le
 *   capitaine, renommer, dissoudre, inscrire un membre dans l'équipe qu'il veut.
 *
 * Les droits du capitaine sont vérifiés ici (jamais par le front) ; ceux de l'animateur par le
 * voter EVENT_MANAGE sur ses routes.
 */
final class TeamService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly EventLock $lock,
        private readonly EventMembers $members,
        private readonly RegistrationService $registrations,
        private readonly TeamRoster $roster,
        private readonly TeamShuffler $shuffler,
        private readonly ResultsService $results,
        private readonly TeamNotifications $bell,
        private readonly CourseQueries $course,
    ) {
    }

    // ── Les membres (équipes libres) ───────────────────────────────────────────────────────────

    /** Créer mon équipe : je m'inscris et j'en suis le capitaine. */
    public function create(CommunityEvent $e, User $user, ?string $name, ?int $prospection): Team
    {
        $this->assertFree($e);
        $name = Text::clean($name, V::TEAM_NAME_MAX, 'Le nom de l\'équipe');
        $character = $this->members->main($user);
        $prospection = $this->registrations->prospection($e, $prospection);

        return $this->lock->run($e, function (CommunityEvent $e) use ($user, $character, $name, $prospection) {
            $this->assertOpen($e);
            $this->assertNotRegistered($e, $user, 'Tu es déjà inscrit : quitte ton équipe pour en créer une.');
            if ($this->registrations->isFull($e)) {
                throw EventError::refused('no_team_slot', 'Plus de place pour une nouvelle équipe : rejoins une équipe ouverte.');
            }
            $team = $this->newTeam($e, $name, $user);
            $registration = $this->registrations->enrolLocked($e, $user, $character, $prospection, V::REGISTERED);
            $this->roster->joined($registration, $team);

            return $team;
        });
    }

    /** Rejoindre une équipe ouverte, tant qu'il y reste de la place. */
    public function join(CommunityEvent $e, int $teamId, User $user, ?int $prospection): Team
    {
        $this->assertFree($e);
        $character = $this->members->main($user);
        $prospection = $this->registrations->prospection($e, $prospection);

        return $this->lock->run($e, function (CommunityEvent $e) use ($teamId, $user, $character, $prospection) {
            $this->assertOpen($e);
            $team = $this->roster->team($e, $teamId);
            if (!$team->isOpen()) {
                throw EventError::refused('team_closed', 'Cette équipe se rejoint sur invitation.');
            }
            $this->assertNotRegistered($e, $user, 'Tu es déjà dans une équipe : quitte-la d\'abord.');
            $this->assertRoom($team);
            $registration = $this->registrations->enrolLocked($e, $user, $character, $prospection, V::REGISTERED);
            $this->roster->joined($registration, $team);
            $this->bell->joined($team, $user);
            $this->em->flush();

            return $team;
        });
    }

    /** Le capitaine invite un membre actif, qui n'est pas déjà dans une équipe de l'événement. */
    public function invite(CommunityEvent $e, int $teamId, User $captain, int $inviteeId): TeamInvite
    {
        $this->assertFree($e);

        return $this->lock->run($e, function (CommunityEvent $e) use ($teamId, $captain, $inviteeId) {
            $this->assertOpen($e);
            $team = $this->captainTeam($e, $teamId, $captain);
            $invitee = $this->em->find(User::class, $inviteeId);
            if ($invitee === null) {
                throw EventError::notFound('Membre introuvable.');
            }
            if ($invitee->getId() === $captain->getId()) {
                throw EventError::invalid('Tu es déjà dans ton équipe.');
            }
            $this->assertHasMain($invitee);
            if ($e->isOrientation() && $this->course->isHelper($e, $invitee)) {
                throw EventError::conflict('helper', 'Ce membre aide à l\'organisation de la course : il ne court pas.');
            }
            if ($this->registrations->find($e, $invitee)?->isActive()) {
                throw EventError::conflict('already_in_team', 'Ce membre est déjà dans une équipe de cet événement.');
            }
            $this->assertRoom($team);
            foreach ($this->roster->pendingInvites($team) as $pending) {
                if ($pending->getUser()->getId() === $invitee->getId()) {
                    throw EventError::conflict('already_invited', 'Ce membre est déjà invité.');
                }
            }
            $invite = new TeamInvite($team, $invitee, $captain, $this->clock->now());
            $this->em->persist($invite);
            $this->em->flush();
            $this->bell->invited($invite);
            $this->em->flush();

            return $invite;
        });
    }

    /** Le capitaine annule une invitation en attente. */
    public function cancelInvite(CommunityEvent $e, int $teamId, User $captain, int $inviteId): TeamInvite
    {
        return $this->lock->run($e, function (CommunityEvent $e) use ($teamId, $captain, $inviteId) {
            $team = $this->captainTeam($e, $teamId, $captain);
            $invite = $this->em->find(TeamInvite::class, $inviteId);
            if ($invite === null || $invite->getTeam()->getId() !== $team->getId() || !$invite->isPending()) {
                throw EventError::notFound('Invitation introuvable.');
            }
            $invite->lapse($this->clock->now());
            $this->em->flush();

            return $invite;
        });
    }

    /** L'invité accepte : il est inscrit dans l'équipe. */
    public function accept(CommunityEvent $e, int $inviteId, User $user, ?int $prospection): Team
    {
        $this->assertFree($e);
        $character = $this->members->main($user);
        $prospection = $this->registrations->prospection($e, $prospection);

        return $this->lock->run($e, function (CommunityEvent $e) use ($inviteId, $user, $character, $prospection) {
            $this->assertOpen($e);
            $invite = $this->myInvite($e, $inviteId, $user);
            $team = $invite->getTeam();
            $this->assertNotRegistered($e, $user, 'Tu es déjà dans une équipe : quitte-la d\'abord.');
            if ($this->roster->isFull($team)) {
                $invite->lapse($this->clock->now());
                $this->em->flush();
                throw EventError::refused('team_full', 'Cette équipe est complète : l\'invitation est tombée.');
            }
            $invite->answer(true, $this->clock->now());
            $registration = $this->registrations->enrolLocked($e, $user, $character, $prospection, V::REGISTERED);
            $this->roster->joined($registration, $team);
            $this->bell->answered($invite);
            $this->em->flush();

            return $team;
        });
    }

    public function refuse(CommunityEvent $e, int $inviteId, User $user): TeamInvite
    {
        return $this->lock->run($e, function (CommunityEvent $e) use ($inviteId, $user) {
            $invite = $this->myInvite($e, $inviteId, $user);
            $invite->answer(false, $this->clock->now());
            $this->bell->answered($invite);
            $this->em->flush();

            return $invite;
        });
    }

    /** Quitter son équipe = se désinscrire (règles du lot 12 : jusqu'à la clôture). */
    public function leave(CommunityEvent $e, User $user): void
    {
        $this->registrations->withdraw($e, $user);
    }

    /** Le capitaine retire un membre de son équipe (qui est alors désinscrit). */
    public function removeMember(CommunityEvent $e, int $teamId, User $captain, int $memberId): void
    {
        if ($memberId === $captain->getId()) {
            $this->leave($e, $captain);

            return;
        }
        $this->lock->run($e, function (CommunityEvent $e) use ($teamId, $captain, $memberId) {
            $this->assertOpen($e);
            $team = $this->captainTeam($e, $teamId, $captain);
            $registration = $this->memberOf($team, $memberId);
            $this->registrations->removeLocked($e, $registration, false, TeamNotifications::HOW_CAPTAIN);
        });
    }

    /** Le capitaine passe le rôle à un membre de son équipe. */
    public function passCaptain(CommunityEvent $e, int $teamId, User $captain, int $toUserId): Team
    {
        return $this->lock->run($e, function (CommunityEvent $e) use ($teamId, $captain, $toUserId) {
            $this->assertOpen($e);
            $team = $this->captainTeam($e, $teamId, $captain);
            $team->setCaptain($this->memberOf($team, $toUserId)->getUser());
            $this->bell->captainNamed($team, $captain);
            $this->em->flush();

            return $team;
        });
    }

    /**
     * Le capitaine renomme son équipe ou l'ouvre (`{name?, open?}`). Le capitaine d'une équipe
     * tirée au sort peut la renommer (§ 5), jusqu'aux résultats.
     *
     * @param array<string, mixed> $data
     */
    public function update(CommunityEvent $e, int $teamId, User $captain, array $data): Team
    {
        return $this->lock->run($e, function (CommunityEvent $e) use ($teamId, $captain, $data) {
            $team = $this->captainTeam($e, $teamId, $captain);
            if ($e->isClosed() || $e->isCancelled()) {
                throw EventError::refused('closed', 'Cet événement est terminé.');
            }
            if (array_key_exists('open', $data)) {
                if (!$e->isFreeTeams()) {
                    throw EventError::refused('draw_teams', 'Les équipes sont tirées au sort : on ne les rejoint pas.');
                }
                $this->assertOpen($e);
            }
            $this->applyNameAndOpen($team, $data);
            $this->em->flush();

            return $team;
        });
    }

    // ── L'animateur ────────────────────────────────────────────────────────────────────────────

    /**
     * Inscrire un membre dans l'équipe qu'il veut (réponse 8 du 17 décembre) : une équipe existante
     * (ouverte ou non, pas pleine), ou une nouvelle dont il est capitaine (`$teamId` null). Même
     * clos ou complet, comme l'inscription par un gestionnaire au lot 12.
     */
    public function adminRegister(CommunityEvent $e, User $member, ?int $teamId, ?int $prospection, ?string $name = null): Team
    {
        $this->assertFree($e);
        $this->assertManageable($e);
        $character = $this->members->main($member);
        $prospection = $this->registrations->prospection($e, $prospection);
        $name = Text::clean($name, V::TEAM_NAME_MAX, 'Le nom de l\'équipe');

        return $this->lock->run($e, function (CommunityEvent $e) use ($member, $teamId, $character, $prospection, $name) {
            $this->assertTeamsEditable($e);
            $this->assertNotRegistered($e, $member, 'Ce membre est déjà inscrit.');
            $team = $teamId === null ? $this->newTeam($e, $name, $member) : $this->roster->team($e, $teamId);
            $this->assertRoom($team);
            $registration = $this->registrations->enrolLocked($e, $member, $character, $prospection, V::REGISTERED);
            $this->roster->joined($registration, $team);
            $this->bell->joined($team, $member);
            $this->em->flush();

            return $team;
        });
    }

    /**
     * Créer une équipe avec des inscrits (`$userIds`, le premier capitaine). Un membre déplacé quitte
     * son ancienne équipe.
     *
     * @param list<int> $userIds
     */
    public function adminCreate(CommunityEvent $e, ?string $name, array $userIds): Team
    {
        $this->assertTeam($e);
        $this->assertManageable($e);
        $name = Text::clean($name, V::TEAM_NAME_MAX, 'Le nom de l\'équipe');
        if ($userIds === []) {
            throw EventError::invalid('Une équipe a au moins un membre.');
        }

        return $this->lock->run($e, function (CommunityEvent $e) use ($name, $userIds) {
            $this->assertTeamsEditable($e);
            $team = $this->newTeam($e, $name, null);

            return $this->composeLocked($e, $team, $userIds);
        });
    }

    /**
     * Composer une équipe : la liste complète de ses membres (des inscrits). Ceux qui n'y sont plus
     * restent inscrits, sans équipe (à placer) ; ceux qui arrivent quittent leur ancienne équipe.
     *
     * @param list<int> $userIds
     */
    public function compose(CommunityEvent $e, int $teamId, array $userIds): Team
    {
        $this->assertTeam($e);
        $this->assertManageable($e);

        return $this->lock->run($e, function (CommunityEvent $e) use ($teamId, $userIds) {
            $this->assertTeamsEditable($e);

            return $this->composeLocked($e, $this->roster->team($e, $teamId), $userIds);
        });
    }

    /**
     * Renommer, ouvrir ou fermer, nommer le capitaine (`{name?, open?, captainUserId?}`).
     *
     * @param array<string, mixed> $data
     */
    public function adminUpdate(CommunityEvent $e, int $teamId, array $data): Team
    {
        $this->assertTeam($e);
        $this->assertManageable($e);

        return $this->lock->run($e, function (CommunityEvent $e) use ($teamId, $data) {
            $team = $this->roster->team($e, $teamId);
            if (array_key_exists('open', $data) && !$e->isFreeTeams()) {
                throw EventError::refused('draw_teams', 'Les équipes sont tirées au sort : on ne les rejoint pas.');
            }
            $this->applyNameAndOpen($team, $data);
            if (array_key_exists('captainUserId', $data)) {
                $id = filter_var($data['captainUserId'], FILTER_VALIDATE_INT);
                if ($id === false) {
                    throw EventError::invalid('Le capitaine est un membre de l\'équipe.');
                }
                $was = $team->getCaptain()?->getId();
                $team->setCaptain($this->memberOf($team, $id)->getUser());
                if ($was !== $id) {
                    $this->bell->captainNamed($team, null);
                }
            }
            $this->em->flush();

            return $team;
        });
    }

    /** Dissoudre une équipe : elle libère sa place ; ses membres restent inscrits, sans équipe (à placer). */
    public function dissolve(CommunityEvent $e, int $teamId): void
    {
        $this->assertTeam($e);
        $this->assertManageable($e);
        $this->lock->run($e, function (CommunityEvent $e) use ($teamId) {
            $this->assertTeamsEditable($e);
            $team = $this->roster->team($e, $teamId);
            $name = $this->bell->name($team);
            $members = [];
            foreach ($this->roster->members($team) as $registration) {
                $registration->setTeam(null);
                $members[] = $registration->getUser();
            }
            $this->em->flush();
            $now = $this->clock->now();
            $team->dissolve($now);
            foreach ($this->roster->pendingInvites($team) as $invite) {
                $invite->lapse($now);
            }
            if ($this->announced($e)) {
                $this->bell->dissolved($team, $name, $members);
            }
            $this->em->flush();
        });
    }

    /**
     * Le tirage au sort (§ 5), parmi les présents (inscrits non pointés absents ; skin : déposé et non
     * exclu) : `ceil(présents / team_max)` équipes, tailles aussi égales que possible, ordre et
     * capitaines au hasard. Retirer au sort remplace le tirage précédent.
     *
     * @return array{teams: list<Team>, short: list<Team>} les équipes, et celles sous le minimum
     */
    public function draw(CommunityEvent $e): array
    {
        if (!$e->isDrawTeams()) {
            throw EventError::refused('not_draw', 'Cet événement ne tire pas ses équipes au sort.');
        }
        $this->assertManageable($e);

        return $this->lock->run($e, function (CommunityEvent $e) {
            $this->assertTeamsEditable($e);
            if (EventMoment::registrationOpen($e, $this->clock->now())) {
                throw EventError::refused('registration_open', $e->isSkin() ? 'Le tirage se fait une fois le dépôt clos.' : 'Le tirage se fait une fois les inscriptions closes.');
            }
            $this->assertTeamsEditable($e);
            if ($this->em->getRepository(Result::class)->count(['event' => $e]) > 0) {
                throw EventError::refused('results_entered', 'Des résultats sont saisis : modifie les équipes à la main.');
            }
            $presents = array_values($this->results->presents($e));
            if ($presents === []) {
                throw EventError::refused('no_present', 'Personne n\'est présent : rien à tirer.');
            }

            // Le tirage précédent disparaît (l'événement n'est pas terminé).
            foreach ($this->em->getRepository(Registration::class)->findBy(['event' => $e]) as $registration) {
                $registration->setTeam(null);
            }
            $this->em->flush();
            foreach ($this->roster->teams($e, true) as $old) {
                $this->em->remove($old);
            }
            $this->em->flush();

            $count = (int) ceil(count($presents) / $e->getTeamMax());
            $base = intdiv(count($presents), $count);
            $extra = count($presents) % $count;
            $shuffled = $this->shuffler->shuffle($presents);
            $now = $this->clock->now();
            $teams = [];
            $short = [];
            $offset = 0;
            for ($i = 0; $i < $count; $i++) {
                $size = $base + ($i < $extra ? 1 : 0);
                $group = array_slice($shuffled, $offset, $size);
                $offset += $size;
                $team = new Team($e, $i + 1, null, $this->shuffler->pick($group)->getUser(), $now);
                $this->em->persist($team);
                foreach ($group as $registration) {
                    $registration->setTeam($team);
                }
                $teams[] = $team;
                if ($size < $e->getTeamMin()) {
                    $short[] = $team;
                }
            }
            $this->em->flush();
            if ($e->getTeamsAnnouncedAt() !== null) {
                // Retiré au sort après l'annonce : tout le monde est concerné.
                foreach ($teams as $team) {
                    $this->bell->teamChanged($team);
                }
                $this->em->flush();
            }

            return ['teams' => $teams, 'short' => $short];
        });
    }

    /**
     * « Annoncer les équipes » (tirage) : une seule fois. La cloche de chaque membre part ici ;
     * Discord, après la réponse (EventAnnouncements::teams).
     */
    public function announce(CommunityEvent $e): CommunityEvent
    {
        if (!$e->isDrawTeams()) {
            throw EventError::refused('not_draw', 'Cet événement ne tire pas ses équipes au sort.');
        }
        $this->assertManageable($e);

        return $this->lock->run($e, function (CommunityEvent $e) {
            if ($e->getTeamsAnnouncedAt() !== null) {
                throw EventError::conflict('already_announced', 'Les équipes sont déjà annoncées.');
            }
            if ($this->roster->teams($e) === []) {
                throw EventError::refused('no_teams', 'Tire d\'abord les équipes au sort.');
            }
            $e->setTeamsAnnouncedAt($this->clock->now());
            $this->bell->drawn($e);
            $this->em->flush();

            return $e;
        });
    }

    // ── Les états ──────────────────────────────────────────────────────────────────────────────

    /**
     * L'état d'une équipe : `complete` (au maximum), `open` (on la rejoint), `invite` (sur
     * invitation), avec `missing` (combien il en manque pour le minimum) et `toSettle` (sous le
     * minimum après la clôture).
     *
     * @return array{state: string, size: int, missing: int, toSettle: bool}
     */
    public function state(Team $team, ?int $size = null): array
    {
        $e = $team->getEvent();
        $size ??= $this->roster->size($team);
        $missing = max(0, ($e->getTeamMin() ?? 0) - $size);
        $state = $e->getTeamMax() !== null && $size >= $e->getTeamMax() ? 'complete' : ($team->isOpen() ? 'open' : 'invite');

        return [
            'state' => $state,
            'size' => $size,
            'missing' => $missing,
            'toSettle' => $missing > 0 && !EventMoment::registrationOpen($e, $this->clock->now()) && !$e->isClosed() && !$e->isCancelled(),
        ];
    }

    /** Ce qui attend l'animateur : des équipes sous le minimum après la clôture, ou des inscrits sans équipe. */
    public function needsSettling(CommunityEvent $e): bool
    {
        if (!$e->isTeam() || $e->isClosed() || $e->isCancelled() || EventMoment::registrationOpen($e, $this->clock->now())) {
            return false;
        }
        if ($e->isDrawTeams() && $this->roster->teams($e) === []) {
            return false; // pas encore tiré : c'est « à tirer », pas « à régler »
        }
        foreach ($this->roster->teams($e) as $team) {
            if ($this->state($team)['missing'] > 0) {
                return true;
            }
        }

        return $this->unplaced($e) !== [];
    }

    /** @return list<Registration> les inscrits sans équipe (après une dissolution, un retrait de la composition…) */
    public function unplaced(CommunityEvent $e): array
    {
        return $this->em->getRepository(Registration::class)->findBy(['event' => $e, 'status' => V::REGISTERED, 'team' => null], ['registeredAt' => 'ASC', 'id' => 'ASC']);
    }

    // ── Les règles ─────────────────────────────────────────────────────────────────────────────

    /** @param list<int> $userIds */
    private function composeLocked(CommunityEvent $e, Team $team, array $userIds): Team
    {
        $ids = [];
        foreach ($userIds as $id) {
            $id = filter_var($id, FILTER_VALIDATE_INT);
            if ($id === false) {
                throw EventError::invalid('Les membres d\'une équipe sont des inscrits.');
            }
            $ids[$id] = true;
        }
        $ids = array_keys($ids);
        if ($e->getTeamMax() !== null && count($ids) > $e->getTeamMax()) {
            throw EventError::refused('team_full', sprintf('Une équipe a %d membres au plus.', $e->getTeamMax()));
        }
        $registrations = [];
        foreach ($ids as $id) {
            $registration = $this->em->getRepository(Registration::class)->findOneBy(['event' => $e, 'user' => $id, 'status' => V::REGISTERED]);
            if ($registration === null) {
                throw EventError::invalid('Les membres d\'une équipe sont des inscrits.');
            }
            $registrations[$id] = $registration;
        }
        $out = [];
        foreach ($this->roster->members($team) as $current) {
            if (!isset($registrations[$current->getUser()->getId()])) {
                $current->setTeam(null);
                $out[] = $current;
            }
        }
        $this->em->flush();
        $changed = $out !== [];
        $left = [];
        foreach ($registrations as $registration) {
            if ($registration->getTeam()?->getId() !== $team->getId()) {
                $from = $this->roster->detach($registration);
                if ($from['team'] !== null && !$from['dissolved']) {
                    $left[$from['team']->getId()] = $from['team'];
                }
                $this->roster->joined($registration, $team);
                $changed = true;
            }
        }
        $members = $this->roster->members($team);
        if ($members === []) {
            $team->dissolve($this->clock->now());
        } elseif ($team->getCaptain() === null || !in_array($team->getCaptain()->getId(), array_map(fn (Registration $r) => $r->getUser()->getId(), $members), true)) {
            $team->setCaptain($registrations[$ids[0]]->getUser());
        }
        $this->em->flush();

        // La cloche des membres concernés : l'équipe composée, celles qu'ils quittent, ceux qui
        // en sortent. En tirage, seulement après l'annonce (l'annonce prévient tout le monde).
        if ($changed && $this->announced($e)) {
            if ($members !== []) {
                $this->bell->teamChanged($team);
            }
            foreach ($left as $other) {
                $this->bell->teamChanged($other);
            }
            foreach ($out as $registration) {
                $this->bell->unplaced($registration, $team);
            }
            $this->em->flush();
        }

        return $team;
    }

    /** Les membres sont-ils prévenus d'un changement d'équipe : toujours en libre, après l'annonce en tirage. */
    private function announced(CommunityEvent $e): bool
    {
        return $e->isFreeTeams() || $e->getTeamsAnnouncedAt() !== null;
    }

    private function newTeam(CommunityEvent $e, ?string $name, ?User $captain): Team
    {
        $team = new Team($e, $this->roster->nextNumber($e), $name, $captain, $this->clock->now());
        $this->em->persist($team);
        $this->em->flush();

        return $team;
    }

    /** @param array<string, mixed> $data */
    private function applyNameAndOpen(Team $team, array $data): void
    {
        if (array_key_exists('name', $data)) {
            $team->setName(Text::clean(is_string($data['name']) ? $data['name'] : null, V::TEAM_NAME_MAX, 'Le nom de l\'équipe'));
        }
        if (array_key_exists('open', $data)) {
            if (!is_bool($data['open'])) {
                throw EventError::invalid('open : vrai ou faux.');
            }
            $team->setOpen($data['open']);
        }
    }

    private function captainTeam(CommunityEvent $e, int $teamId, User $captain): Team
    {
        $team = $this->roster->team($e, $teamId);
        if (!$team->isCaptain($captain)) {
            throw EventError::forbidden('Seul le capitaine gère son équipe.');
        }

        return $team;
    }

    private function memberOf(Team $team, int $userId): Registration
    {
        foreach ($this->roster->members($team) as $registration) {
            if ($registration->getUser()->getId() === $userId) {
                return $registration;
            }
        }
        throw EventError::notFound('Ce membre n\'est pas dans l\'équipe.');
    }

    private function myInvite(CommunityEvent $e, int $inviteId, User $user): TeamInvite
    {
        $invite = $this->em->find(TeamInvite::class, $inviteId);
        if ($invite === null || $invite->getUser()->getId() !== $user->getId() || $invite->getTeam()->getEvent()->getId() !== $e->getId()) {
            throw EventError::notFound('Invitation introuvable.');
        }
        if (!$invite->isPending() || $invite->getTeam()->isDissolved()) {
            throw EventError::conflict('invite_gone', 'Cette invitation n\'est plus valable.');
        }

        return $invite;
    }

    private function assertNotRegistered(CommunityEvent $e, User $user, string $message): void
    {
        if ($this->registrations->find($e, $user)?->isActive()) {
            throw EventError::conflict('already_registered', $message);
        }
    }

    private function assertRoom(Team $team): void
    {
        if ($this->roster->isFull($team)) {
            throw EventError::refused('team_full', 'Cette équipe est complète.');
        }
    }

    private function assertHasMain(User $user): void
    {
        try {
            $this->members->main($user);
        } catch (EventError) {
            throw EventError::refused('no_character', 'Ce membre n\'a pas de personnage principal actif.');
        }
    }

    private function assertOpen(CommunityEvent $e): void
    {
        if (!EventMoment::registrationOpen($e, $this->clock->now())) {
            throw EventError::refused('registration_closed', 'Les inscriptions sont closes : demande à l\'animateur.');
        }
    }

    private function assertTeam(CommunityEvent $e): void
    {
        if (!$e->isTeam()) {
            throw EventError::refused('not_team', 'Cet événement se joue en individuel.');
        }
    }

    private function assertFree(CommunityEvent $e): void
    {
        if (!$e->isFreeTeams()) {
            throw EventError::refused('not_free_teams', $e->isDrawTeams() ? 'Les équipes seront tirées au sort : inscris-toi seul.' : 'Cet événement se joue en individuel.');
        }
    }

    private function assertManageable(CommunityEvent $e): void
    {
        if ($e->isClosed() || $e->isCancelled() || $e->isDraft()) {
            throw EventError::refused('not_open', $e->isClosed() ? 'Les résultats sont publiés : rouvre-les d\'abord.' : 'Cet événement n\'accepte pas d\'équipe.');
        }
    }

    /** Concours de skin : une fois le vote ouvert (et les équipes connues), elles ne bougent plus (réponse 9). */
    private function assertTeamsEditable(CommunityEvent $e): void
    {
        $this->registrations->assertNotRacing($e); // course d'orientation partie (lot 12.2)
        if (!$e->isSkin()) {
            return;
        }
        $moment = EventMoment::of($e, $this->clock->now());
        $voting = in_array($moment, [V::M_LIVE, V::M_RESULTS_PENDING], true);
        if ($voting && ($e->isFreeTeams() || $e->getTeamsAnnouncedAt() !== null)) {
            throw EventError::refused('vote_started', 'Le vote est ouvert : les équipes ne bougent plus.');
        }
    }
}
