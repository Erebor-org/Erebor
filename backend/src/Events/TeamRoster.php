<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\Events\Team;
use App\Entity\Events\TeamInvite;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * La composition des équipes (lot 12.1, spec 12.1 § 3 et § 4), partagée par l'inscription
 * (RegistrationService) et les équipes (TeamService) : les membres d'une équipe, son état, et ce
 * qui se passe quand quelqu'un part (le capitaine passe au plus ancien, le dernier qui part
 * dissout l'équipe et fait tomber ses invitations).
 *
 * Ne verrouille rien : les appelants travaillent déjà sous le verrou de l'événement (EventLock).
 */
final class TeamRoster
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return list<Team> les équipes de l'événement (sans les dissoutes, sauf demande), par numéro */
    public function teams(CommunityEvent $e, bool $withDissolved = false): array
    {
        $teams = $this->em->getRepository(Team::class)->findBy(['event' => $e], ['number' => 'ASC']);

        return array_values(array_filter($teams, fn (Team $t) => $withDissolved || !$t->isDissolved()));
    }

    public function team(CommunityEvent $e, int $teamId): Team
    {
        $team = $this->em->find(Team::class, $teamId);
        if ($team === null || $team->getEvent()->getId() !== $e->getId() || $team->isDissolved()) {
            throw EventError::notFound('Équipe introuvable.');
        }

        return $team;
    }

    /** @return list<Registration> les inscrits de l'équipe, du plus ancien au plus récent */
    public function members(Team $team): array
    {
        return $this->em->getRepository(Registration::class)->findBy(['team' => $team, 'status' => V::REGISTERED], ['registeredAt' => 'ASC', 'id' => 'ASC']);
    }

    public function size(Team $team): int
    {
        return count($this->members($team));
    }

    public function isFull(Team $team): bool
    {
        $max = $team->getEvent()->getTeamMax();

        return $max !== null && $this->size($team) >= $max;
    }

    /** Le nombre d'équipes qui occupent une place (équipes libres : les places comptent les équipes). */
    public function activeCount(CommunityEvent $e): int
    {
        return (int) $this->em->getConnection()->fetchOne(
            'SELECT count(*) FROM community_event_team WHERE event_id = :e AND dissolved_at IS NULL',
            ['e' => $e->getId()],
        );
    }

    public function nextNumber(CommunityEvent $e): int
    {
        return 1 + (int) $this->em->getConnection()->fetchOne(
            'SELECT COALESCE(max(number), 0) FROM community_event_team WHERE event_id = :e',
            ['e' => $e->getId()],
        );
    }

    /** @return list<TeamInvite> les invitations en attente d'une équipe */
    public function pendingInvites(Team $team): array
    {
        return $this->em->getRepository(TeamInvite::class)->findBy(['team' => $team, 'answeredAt' => null], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<TeamInvite> les invitations en attente reçues par un membre pour cet événement */
    public function invitesFor(CommunityEvent $e, User $user): array
    {
        $invites = $this->em->getRepository(TeamInvite::class)->findBy(['user' => $user, 'answeredAt' => null], ['createdAt' => 'ASC', 'id' => 'ASC']);

        return array_values(array_filter($invites, fn (TeamInvite $i) => $i->getTeam()->getEvent()->getId() === $e->getId() && !$i->getTeam()->isDissolved()));
    }

    /** Un membre entre dans une équipe : ses autres invitations tombent, et celles de l'équipe si elle est pleine. */
    public function joined(Registration $registration, Team $team): void
    {
        $registration->setTeam($team);
        $now = $this->clock->now();
        foreach ($this->invitesFor($team->getEvent(), $registration->getUser()) as $invite) {
            if ($invite->getTeam()->getId() !== $team->getId()) {
                $invite->lapse($now);
            }
        }
        $this->em->flush();
        if ($this->isFull($team)) {
            foreach ($this->pendingInvites($team) as $invite) {
                $invite->lapse($now);
            }
        }
        if ($team->getCaptain() === null) {
            $team->setCaptain($registration->getUser());
        }
        $this->em->flush();
    }

    /**
     * Un membre quitte son équipe (désinscription, retrait, déplacement) : le capitaine passe au plus
     * ancien des restants ; s'il ne reste personne, l'équipe est dissoute et ses invitations tombent.
     *
     * @return array{team: ?Team, captain: ?User, dissolved: bool} ce qui a changé (pour la cloche)
     */
    public function detach(Registration $registration): array
    {
        $team = $registration->getTeam();
        if ($team === null) {
            return ['team' => null, 'captain' => null, 'dissolved' => false];
        }
        $registration->setTeam(null);
        $this->em->flush();
        $rest = $this->members($team);
        $now = $this->clock->now();
        if ($rest === []) {
            $team->dissolve($now);
            foreach ($this->pendingInvites($team) as $invite) {
                $invite->lapse($now);
            }
            $this->em->flush();

            return ['team' => $team, 'captain' => null, 'dissolved' => true];
        }
        $newCaptain = null;
        if ($team->getCaptain() === null || $team->isCaptain($registration->getUser())) {
            $newCaptain = $rest[0]->getUser();
            $team->setCaptain($newCaptain);
            $this->em->flush();
        }

        return ['team' => $team, 'captain' => $newCaptain, 'dissolved' => false];
    }

    /** Le nom affiché : le nom choisi, sinon « Équipe n » (tirage) ou « L'équipe de {capitaine} ». */
    public static function label(Team $team, ?string $captainPseudo): string
    {
        return self::labelOf($team->getName(), $team->getNumber(), $team->getEvent()->isFreeTeams(), $captainPseudo);
    }

    public static function labelOf(?string $name, int $number, bool $free, ?string $captainPseudo): string
    {
        if ($name !== null) {
            return $name;
        }

        return $free && $captainPseudo !== null ? sprintf('L\'équipe de %s', $captainPseudo) : sprintf('Équipe %d', $number);
    }
}
