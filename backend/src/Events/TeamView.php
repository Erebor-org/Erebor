<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\Events\Team;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Les équipes vues par l'API (lot 12.1, spec 12.1 § 8) : les équipes d'un événement (nom,
 * capitaine, membres, état), mon équipe, mes invitations.
 *
 * - Les invitations en attente d'une équipe ne se voient que par son capitaine et les
 *   gestionnaires.
 * - En tirage au sort, les membres ne voient les équipes qu'une fois annoncées.
 */
final class TeamView
{
    /** Combien de membres au plus `invitable` renvoie. */
    public const INVITABLE_LIMIT = 20;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly EventPeople $people,
        private readonly TeamRoster $roster,
        private readonly TeamService $teams,
        private readonly RegistrationService $registrations,
    ) {
    }

    /** Les réglages, pour les cartes et la fiche. */
    public static function settings(CommunityEvent $e): array
    {
        return [
            'participation' => $e->getParticipation(),
            'teamFormation' => $e->getTeamFormation(),
            'teamMin' => $e->getTeamMin(),
            'teamMax' => $e->getTeamMax(),
            'teamsAnnouncedAt' => EventView::iso($e->getTeamsAnnouncedAt()),
        ];
    }

    /**
     * Le nombre d'équipes de chaque événement (non dissoutes), pour les cartes.
     *
     * @param list<int> $eventIds
     * @return array<int, int>
     */
    public function counts(array $eventIds): array
    {
        if ($eventIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->em->getConnection()->fetchAllAssociative(
            'SELECT event_id, count(*) AS n FROM community_event_team WHERE event_id IN (:ids) AND dissolved_at IS NULL GROUP BY event_id',
            ['ids' => $eventIds],
            ['ids' => ArrayParameterType::INTEGER],
        ) as $row) {
            $out[(int) $row['event_id']] = (int) $row['n'];
        }

        return $out;
    }

    /**
     * Ce que la fiche ajoute par équipes : `teams`, `myTeam`, `myInvites`, et pour les
     * gestionnaires `unplaced` (les inscrits sans équipe) et `toSettle`.
     *
     * @return array<string, mixed>
     */
    public function forDetail(CommunityEvent $e, User $viewer, bool $canManage): array
    {
        if (!$e->isTeam()) {
            return ['teams' => null, 'myTeam' => null, 'myInvites' => []];
        }
        $visible = $canManage || !$e->isDrawTeams() || $e->getTeamsAnnouncedAt() !== null;
        $teams = $visible ? $this->list($e, $viewer, $canManage) : [];
        $myTeam = null;
        foreach ($teams as $team) {
            if ($team['mine']) {
                $myTeam = $team;
            }
        }
        $out = [
            'teams' => $teams,
            'myTeam' => $myTeam,
            'myInvites' => $e->isFreeTeams() ? $this->myInvites($e, $viewer) : [],
        ];
        if ($canManage) {
            $out['unplaced'] = $this->persons($this->teams->unplaced($e), $e, $canManage);
            $out['toSettle'] = $this->teams->needsSettling($e);
        }

        return $out;
    }

    /** @return list<array<string, mixed>> les équipes (non dissoutes), par numéro */
    public function list(CommunityEvent $e, ?User $viewer, bool $canManage): array
    {
        $teams = $this->roster->teams($e);
        $members = [];
        $characterIds = [];
        foreach ($teams as $team) {
            $members[$team->getId()] = $this->roster->members($team);
            foreach ($members[$team->getId()] as $r) {
                $characterIds[] = $r->getCharacter()?->getId();
            }
        }
        $characters = $this->people->characters($characterIds);

        $out = [];
        foreach ($teams as $team) {
            $list = $members[$team->getId()];
            $captainPseudo = null;
            $people = [];
            $mine = false;
            foreach ($list as $r) {
                $person = $this->person($r, $characters, $e, $canManage) + ['captain' => $team->isCaptain($r->getUser())];
                if ($person['captain']) {
                    $captainPseudo = $person['pseudo'];
                }
                if ($viewer !== null && $r->getUser()->getId() === $viewer->getId()) {
                    $mine = true;
                }
                $people[] = $person;
            }
            $isCaptain = $viewer !== null && $team->isCaptain($viewer);
            $row = [
                'id' => $team->getId(),
                'number' => $team->getNumber(),
                'name' => TeamRoster::label($team, $captainPseudo),
                'customName' => $team->getName(),
                'open' => $team->isOpen(),
                'captainUserId' => $team->getCaptain()?->getId(),
                'members' => $people,
                'mine' => $mine,
                'isCaptain' => $isCaptain,
            ] + $this->teams->state($team, count($list));
            if ($isCaptain || $canManage) {
                $row['invites'] = $this->invites($team);
            }
            $out[] = $row;
        }

        return $out;
    }

    /** @return array<int, string> le nom de chaque équipe (dissoutes comprises), pour les résultats */
    public function names(CommunityEvent $e): array
    {
        $teams = $this->roster->teams($e, true);
        $mains = $this->people->mains(array_filter(array_map(fn (Team $t) => $t->getCaptain()?->getId(), $teams)));
        $out = [];
        foreach ($teams as $team) {
            $out[$team->getId()] = TeamRoster::label($team, $mains[$team->getCaptain()?->getId() ?? 0]['pseudo'] ?? null);
        }

        return $out;
    }

    /**
     * Les membres qu'un capitaine peut inviter : principal actif, pas déjà inscrits à l'événement,
     * dont le pseudo contient `q` ; avec `invited` s'ils ont déjà une invitation de son équipe.
     *
     * @return list<array<string, mixed>>
     */
    public function invitable(CommunityEvent $e, User $captain, ?string $q): array
    {
        $team = $this->registrations->find($e, $captain)?->getTeam();
        if ($team === null || !$team->isCaptain($captain)) {
            throw EventError::forbidden('Seul le capitaine invite dans son équipe.');
        }
        $q = trim((string) $q);
        $ids = array_map('intval', $this->em->getConnection()->fetchFirstColumn(
            'SELECT u.id FROM "user" u JOIN characters c ON c.id = u.character_id'
            . ' WHERE c.is_archived = false AND c.pseudo ILIKE :q'
            . ' AND NOT EXISTS (SELECT 1 FROM community_event_registration r WHERE r.event_id = :e AND r.user_id = u.id AND r.status <> :w)'
            . ' AND NOT EXISTS (SELECT 1 FROM community_event_course_helper h WHERE h.event_id = :e AND h.user_id = u.id)'
            . ' ORDER BY lower(c.pseudo) LIMIT ' . self::INVITABLE_LIMIT,
            ['q' => '%' . addcslashes($q, '%_\\') . '%', 'e' => $e->getId(), 'w' => V::WITHDRAWN],
        ));
        $invited = array_flip(array_map(fn ($i) => $i->getUser()->getId(), $this->roster->pendingInvites($team)));
        $mains = $this->people->mains($ids);

        return array_values(array_map(fn (int $id) => EventPeople::person($id, $mains[$id] ?? null) + ['invited' => isset($invited[$id])], array_filter($ids, fn (int $id) => isset($mains[$id]))));
    }

    /** @return list<array<string, mixed>> mes invitations en attente pour cet événement */
    private function myInvites(CommunityEvent $e, User $viewer): array
    {
        $invites = $this->roster->invitesFor($e, $viewer);
        $userIds = [];
        foreach ($invites as $invite) {
            $userIds[] = $invite->getInvitedBy()?->getId();
            $userIds[] = $invite->getTeam()->getCaptain()?->getId();
        }
        $mains = $this->people->mains(array_filter($userIds));

        return array_map(function ($invite) use ($mains) {
            $team = $invite->getTeam();
            $captainId = $team->getCaptain()?->getId();
            $by = $invite->getInvitedBy()?->getId();

            return [
                'id' => $invite->getId(),
                'team' => [
                    'id' => $team->getId(),
                    'name' => TeamRoster::label($team, $captainId !== null ? ($mains[$captainId]['pseudo'] ?? null) : null),
                    'size' => $this->roster->size($team),
                    'captain' => $captainId !== null ? EventPeople::person($captainId, $mains[$captainId] ?? null) : null,
                ],
                'invitedBy' => $by !== null ? EventPeople::person($by, $mains[$by] ?? null) : null,
                'createdAt' => EventView::iso($invite->getCreatedAt()),
            ];
        }, $invites);
    }

    /** @return list<array<string, mixed>> les invitations en attente d'une équipe */
    private function invites(Team $team): array
    {
        $invites = $this->roster->pendingInvites($team);
        $mains = $this->people->mains(array_map(fn ($i) => $i->getUser()->getId(), $invites));

        return array_map(fn ($i) => [
            'id' => $i->getId(),
            'user' => EventPeople::person($i->getUser()->getId(), $mains[$i->getUser()->getId()] ?? null),
            'createdAt' => EventView::iso($i->getCreatedAt()),
        ], $invites);
    }

    /**
     * @param list<Registration> $registrations
     * @return list<array<string, mixed>>
     */
    private function persons(array $registrations, CommunityEvent $e, bool $canManage): array
    {
        $characters = $this->people->characters(array_map(fn (Registration $r) => $r->getCharacter()?->getId(), $registrations));

        return array_map(fn (Registration $r) => $this->person($r, $characters, $e, $canManage), $registrations);
    }

    private function person(Registration $r, array $characters, CommunityEvent $e, bool $canManage): array
    {
        $row = EventPeople::person($r->getUser()->getId(), $characters[$r->getCharacter()?->getId()] ?? null) + ['registeredAt' => EventView::iso($r->getRegisteredAt())];
        if ($e->isLoto()) {
            $row['prospection'] = $r->getProspection();
        }
        if ($canManage) {
            $row['present'] = $r->getPresent();
        }

        return $row;
    }
}
