<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\SkinEntry;
use App\Entity\Events\SkinVote;
use App\Entity\Media;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Le concours de skin (spec 12, § 9.4) : le dépôt (qui inscrit), le vote et le classement.
 *
 * - Déposer, remplacer ou retirer son skin : tant que le dépôt est ouvert.
 * - Voter : pendant le vote, avec son principal actif ; pas pour son propre skin ; au plus
 *   `skin_votes_per_member` votes (un par skin) ; un skin exclu n'en reçoit plus.
 * - Les compteurs restent secrets jusqu'aux résultats (CLOSED) ; seuls les gestionnaires voient le
 *   classement provisoire (tally).
 * - Le classement : votes moins la pénalité ; à égalité, même place ; un skin exclu n'est pas classé.
 * - Par équipes (lot 12.1) : un skin par membre ; on ne vote pas pour un coéquipier ; le score
 *   d'une équipe est la somme des nets de ses skins non exclus. En tirage au sort, le vote attend
 *   que les équipes soient annoncées (réponse 9 du 17 décembre).
 */
final class SkinService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly EventLock $lock,
        private readonly EventMembers $members,
        private readonly RegistrationService $registrations,
    ) {
    }

    public function submit(CommunityEvent $e, User $user, Media $media, ?string $title): SkinEntry
    {
        $this->assertSkin($e);
        $title = Text::clean($title, V::SKIN_TITLE_MAX, 'Le nom du skin');
        if (!EventMoment::registrationOpen($e, $this->clock->now())) {
            throw EventError::refused('registration_closed', 'Le dépôt des skins est clos.');
        }
        $registration = $this->registrations->find($e, $user);
        if ($registration === null || !$registration->isActive()) {
            $this->registrations->enrol($e, $user, null);
        }
        $entry = $this->mine($e, $user);
        if ($entry === null) {
            $entry = new SkinEntry($e, $user, $media, $title, $this->clock->now());
            $this->em->persist($entry);
        } else {
            $entry->replace($media, $title, $this->clock->now());
        }
        $this->em->flush();

        return $entry;
    }

    /** Retirer son skin, et se désinscrire. */
    public function withdraw(CommunityEvent $e, User $user): void
    {
        $this->assertSkin($e);
        $entry = $this->mine($e, $user);
        if ($entry === null) {
            throw EventError::notFound('Tu n\'as pas déposé de skin.');
        }
        if (!EventMoment::registrationOpen($e, $this->clock->now())) {
            throw EventError::refused('registration_closed', 'Le dépôt des skins est clos : demande à l\'animateur.');
        }
        $this->em->remove($entry);
        $this->em->flush();
        $registration = $this->registrations->find($e, $user);
        if ($registration?->isActive()) {
            $this->registrations->withdraw($e, $user);
        }
    }

    public function mine(CommunityEvent $e, User $user): ?SkinEntry
    {
        return $this->em->getRepository(SkinEntry::class)->findOneBy(['event' => $e, 'user' => $user]);
    }

    /** @return list<SkinEntry> dans l'ordre de dépôt */
    public function entries(CommunityEvent $e): array
    {
        return $this->em->getRepository(SkinEntry::class)->findBy(['event' => $e], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    public function vote(CommunityEvent $e, User $voter, int $entryId): void
    {
        $this->assertSkin($e);
        $this->members->main($voter);
        $this->lock->run($e, function (CommunityEvent $e) use ($voter, $entryId) {
            if (!EventMoment::voteOpen($e, $this->clock->now())) {
                throw EventError::refused('vote_closed', 'Le vote n\'est pas ouvert.');
            }
            if ($e->isDrawTeams() && $e->getTeamsAnnouncedAt() === null) {
                throw EventError::refused('teams_pending', 'Le vote ouvre dès que les équipes sont annoncées.');
            }
            $entry = $this->entry($e, $entryId);
            if ($entry->getUser()->getId() === $voter->getId()) {
                throw EventError::refused('own_skin', 'Tu ne peux pas voter pour ton propre skin.');
            }
            if ($e->isTeam() && $this->sameTeam($e, $voter->getId(), $entry->getUser()->getId())) {
                throw EventError::refused('teammate_skin', 'Tu ne peux pas voter pour le skin d\'un coéquipier.');
            }
            if ($entry->isDisqualified()) {
                throw EventError::refused('disqualified', 'Ce skin a été exclu du concours.');
            }
            $mine = $this->myVotes($e, $voter);
            if (in_array($entry->getId(), $mine, true)) {
                throw EventError::conflict('already_voted', 'Tu as déjà voté pour ce skin.');
            }
            if (count($mine) >= $e->getSkinVotesPerMember()) {
                throw EventError::refused('no_votes_left', sprintf('Tu as déjà donné tes %d votes : retire-en un pour changer.', $e->getSkinVotesPerMember()));
            }
            $this->em->persist(new SkinVote($entry, $voter, $this->clock->now()));
            $this->em->flush();
        });
    }

    public function unvote(CommunityEvent $e, User $voter, int $entryId): void
    {
        $this->assertSkin($e);
        if (!EventMoment::voteOpen($e, $this->clock->now())) {
            throw EventError::refused('vote_closed', 'Le vote est clos.');
        }
        $entry = $this->entry($e, $entryId);
        $deleted = $this->em->getConnection()->executeStatement(
            'DELETE FROM community_event_skin_vote WHERE entry_id = :e AND voter_user_id = :u',
            ['e' => $entry->getId(), 'u' => $voter->getId()],
        );
        if ($deleted === 0) {
            throw EventError::notFound('Tu n\'avais pas voté pour ce skin.');
        }
    }

    /** @return list<int> les skins pour lesquels ce membre a voté */
    public function myVotes(CommunityEvent $e, User $voter): array
    {
        return array_map('intval', $this->em->getConnection()->fetchFirstColumn(
            'SELECT v.entry_id FROM community_event_skin_vote v JOIN community_event_skin_entry s ON s.id = v.entry_id WHERE s.event_id = :e AND v.voter_user_id = :u ORDER BY v.created_at',
            ['e' => $e->getId(), 'u' => $voter->getId()],
        ));
    }

    /**
     * Le classement : pour chaque skin, ses votes, la pénalité, le net et la place (1 à 10, ex æquo
     * permis ; null au-delà ou exclu). À ne montrer aux membres qu'une fois les résultats publiés.
     *
     * @return list<array{entryId: int, userId: int, votes: int, penalty: int, net: int, disqualified: bool, place: ?int}>
     */
    public function tally(CommunityEvent $e): array
    {
        $votes = [];
        foreach ($this->em->getConnection()->fetchAllAssociative(
            'SELECT s.id, count(v.entry_id) AS n FROM community_event_skin_entry s LEFT JOIN community_event_skin_vote v ON v.entry_id = s.id WHERE s.event_id = :e GROUP BY s.id',
            ['e' => $e->getId()],
        ) as $row) {
            $votes[(int) $row['id']] = (int) $row['n'];
        }
        $rows = [];
        foreach ($this->entries($e) as $entry) {
            $n = $votes[$entry->getId()] ?? 0;
            $rows[] = [
                'entryId' => $entry->getId(),
                'userId' => $entry->getUser()->getId(),
                'votes' => $n,
                'penalty' => $entry->getPenaltyVotes(),
                'net' => $n - $entry->getPenaltyVotes(),
                'disqualified' => $entry->isDisqualified(),
                'place' => null,
            ];
        }
        usort($rows, fn ($a, $b) => [$a['disqualified'], $b['net'], $a['entryId']] <=> [$b['disqualified'], $a['net'], $b['entryId']]);
        $previous = null;
        foreach ($rows as $i => $row) {
            if ($row['disqualified']) {
                continue;
            }
            $place = $previous !== null && $previous['net'] === $row['net'] ? $previous['place'] : $i + 1;
            $rows[$i]['place'] = $place <= V::PLACES_MAX ? $place : null;
            $previous = ['net' => $row['net'], 'place' => $place];
        }

        return $rows;
    }

    /**
     * Le classement des équipes (par équipes) : la somme des nets de leurs skins non exclus ; à
     * égalité, même place (1 à 10). Seules les équipes données (`$teamIds`, celles qui ont assez de
     * présents) sont classées.
     *
     * @param list<int> $teamIds
     * @return list<array{teamId: int, net: int, entries: list<int>, place: ?int}>
     */
    public function teamTally(CommunityEvent $e, array $teamIds): array
    {
        $teamOf = $this->teamsByUser($e);
        $wanted = array_flip($teamIds);
        $rows = [];
        foreach ($this->tally($e) as $row) {
            $teamId = $teamOf[$row['userId']] ?? null;
            if ($teamId === null || !isset($wanted[$teamId]) || $row['disqualified']) {
                continue;
            }
            $rows[$teamId] ??= ['teamId' => $teamId, 'net' => 0, 'entries' => [], 'place' => null];
            $rows[$teamId]['net'] += $row['net'];
            $rows[$teamId]['entries'][] = $row['entryId'];
        }
        $rows = array_values($rows);
        usort($rows, fn ($a, $b) => [$b['net'], $a['teamId']] <=> [$a['net'], $b['teamId']]);
        $previous = null;
        foreach ($rows as $i => $row) {
            $place = $previous !== null && $previous['net'] === $row['net'] ? $previous['place'] : $i + 1;
            $rows[$i]['place'] = $place <= V::PLACES_MAX ? $place : null;
            $previous = ['net' => $row['net'], 'place' => $place];
        }

        return $rows;
    }

    /** @return array<int, int> l'équipe de chaque inscrit (compte → équipe) */
    public function teamsByUser(CommunityEvent $e): array
    {
        $out = [];
        foreach ($this->em->getConnection()->fetchAllAssociative(
            'SELECT user_id, team_id FROM community_event_registration WHERE event_id = :e AND status = :s AND team_id IS NOT NULL',
            ['e' => $e->getId(), 's' => V::REGISTERED],
        ) as $row) {
            $out[(int) $row['user_id']] = (int) $row['team_id'];
        }

        return $out;
    }

    private function sameTeam(CommunityEvent $e, int $a, int $b): bool
    {
        $teams = $this->teamsByUser($e);

        return isset($teams[$a], $teams[$b]) && $teams[$a] === $teams[$b];
    }

    /** Pénalité en votes (avec sa raison) ou exclusion, par un gestionnaire. */
    public function judge(CommunityEvent $e, int $entryId, int $penaltyVotes, ?string $reason, bool $disqualified): SkinEntry
    {
        $this->assertSkin($e);
        if ($e->isClosed()) {
            throw EventError::refused('closed', 'Les résultats sont publiés : rouvre-les d\'abord.');
        }
        if ($penaltyVotes < 0 || $penaltyVotes > 99) {
            throw EventError::invalid('La pénalité va de 0 à 99 votes.');
        }
        $reason = Text::clean($reason, V::PENALTY_REASON_MAX, 'La raison');
        if (($penaltyVotes > 0 || $disqualified) && $reason === null) {
            throw EventError::invalid('Donne la raison de la pénalité ou de l\'exclusion.');
        }
        $entry = $this->entry($e, $entryId);
        $entry->setPenalty($penaltyVotes, $reason)->setDisqualified($disqualified);
        $this->em->flush();

        return $entry;
    }

    private function entry(CommunityEvent $e, int $entryId): SkinEntry
    {
        $entry = $this->em->find(SkinEntry::class, $entryId);
        if ($entry === null || $entry->getEvent()->getId() !== $e->getId()) {
            throw EventError::notFound('Skin introuvable.');
        }

        return $entry;
    }

    private function assertSkin(CommunityEvent $e): void
    {
        if (!$e->isSkin()) {
            throw EventError::notFound('Cet événement n\'est pas un concours de skin.');
        }
    }
}
