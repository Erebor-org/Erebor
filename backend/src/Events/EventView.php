<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Draw;
use App\Entity\Events\Registration;
use App\Entity\Events\Result;
use App\Entity\Events\TypePoll;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use App\Media\MediaUrls;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Ce que l'API des événements renvoie (spec 12, § 8). Les compteurs du concours de skin ne sortent
 * qu'une fois les résultats publiés ; la présence pointée et les réponses nominatives au sondage
 * ne sortent que pour les gestionnaires.
 */
final class EventView
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly EventPeople $people,
        private readonly EventIllustrations $illustrations,
        private readonly RegistrationService $registrations,
        private readonly PotService $pot,
        private readonly PotItems $potItems,
        private readonly PollService $polls,
        private readonly EventService $events,
        private readonly SkinService $skins,
        private readonly LotoService $loto,
        private readonly ResultsService $results,
        private readonly EventScoring $scoring,
        private readonly EventRankingQueries $ranking,
        private readonly TypePollService $typePolls,
        private readonly MediaUrls $media,
        private readonly TeamView $teamView,
        private readonly TeamService $teams,
    ) {
    }

    // ── Les cartes ──────────────────────────────────────────────────────────────────────────────

    /**
     * @param list<CommunityEvent> $events
     * @return list<array<string, mixed>>
     */
    public function cards(array $events, User $viewer): array
    {
        if ($events === []) {
            return [];
        }
        $ids = array_map(fn (CommunityEvent $e) => $e->getId(), $events);
        $db = $this->em->getConnection();
        $params = ['ids' => $ids];
        $types = ['ids' => ArrayParameterType::INTEGER];

        $counts = [];
        $preview = [];
        foreach ($db->fetchAllAssociative(
            'SELECT event_id, user_id, character_id, status FROM community_event_registration WHERE event_id IN (:ids) AND status IN (:active) ORDER BY registered_at, id',
            $params + ['active' => [V::REGISTERED, V::WAITLIST]], $types + ['active' => ArrayParameterType::STRING],
        ) as $row) {
            $id = (int) $row['event_id'];
            $counts[$id][$row['status']] = ($counts[$id][$row['status']] ?? 0) + 1;
            if ($row['status'] === V::REGISTERED && count($preview[$id] ?? []) < 5) {
                $preview[$id][] = ['userId' => (int) $row['user_id'], 'characterId' => $row['character_id'] !== null ? (int) $row['character_id'] : null];
            }
        }
        $mine = [];
        foreach ($db->fetchAllAssociative(
            'SELECT event_id, status FROM community_event_registration WHERE event_id IN (:ids) AND user_id = :u',
            $params + ['u' => $viewer->getId()], $types,
        ) as $row) {
            $mine[(int) $row['event_id']] = $row['status'] === V::WITHDRAWN ? null : $row['status'];
        }
        $winners = [];
        foreach ($db->fetchAllAssociative(
            'SELECT r.event_id, r.user_id, r.character_id FROM community_event_result r JOIN community_event e ON e.id = r.event_id WHERE r.event_id IN (:ids) AND r.place = 1 AND e.status = :closed ORDER BY r.id',
            $params + ['closed' => V::CLOSED], $types,
        ) as $row) {
            $winners[(int) $row['event_id']][] = ['userId' => $row['user_id'] !== null ? (int) $row['user_id'] : null, 'characterId' => $row['character_id'] !== null ? (int) $row['character_id'] : null];
        }
        $characterIds = [];
        foreach ([$preview, $winners] as $lists) {
            foreach ($lists as $list) {
                foreach ($list as $p) {
                    $characterIds[] = $p['characterId'];
                }
            }
        }
        $characters = $this->people->characters($characterIds);
        $teamCounts = $this->teamView->counts($ids);
        $hosts = $this->people->mains(array_filter(array_map(fn (CommunityEvent $e) => $e->getHost()?->getId(), $events)));
        $person = fn (array $p) => EventPeople::person($p['userId'], $characters[$p['characterId']] ?? null);

        $now = $this->clock->now();
        $out = [];
        foreach ($events as $e) {
            $id = $e->getId();
            $moment = EventMoment::of($e, $now);
            $out[] = [
                'id' => $id,
                'slug' => $e->getSlug(),
                'type' => $e->getType(),
                'typeLabel' => V::TYPES[$e->getType()] ?? $e->getType(),
                'status' => $e->getStatus(),
                'moment' => $moment,
                'group' => EventMoment::group($moment),
                'title' => $e->getTitle(),
                'theme' => $e->getTheme(),
                'illustration' => $this->illustrations->view($e->getIllustration()),
                'season' => $e->getSeason(),
                'countsForSeason' => $e->countsForSeason(),
                'startsAt' => self::iso($e->getStartsAt()),
                'endsAt' => self::iso($e->getEndsAt()),
                'registrationClosesAt' => self::iso($e->getRegistrationClosesAt()),
                'resultsExpectedAt' => self::iso($e->getResultsExpectedAt()),
                'pollClosesAt' => self::iso($e->getPollClosesAt()),
                'skinVoteStartsAt' => self::iso($e->getSkinVoteStartsAt()),
                'skinVoteEndsAt' => self::iso($e->getSkinVoteEndsAt()),
                'location' => $e->getLocation(),
                'host' => $e->getHost() ? EventPeople::person($e->getHost()->getId(), $hosts[$e->getHost()->getId()] ?? null) : null,
                'pot' => ['kamas' => $e->getPotKamas(), 'items' => $e->getPotItems(), 'itemList' => $this->potItems->view($e->getPotItemList(), $e->getPotItems()), 'goal' => $e->getPotGoalKamas()],
                'registered' => $counts[$id][V::REGISTERED] ?? 0,
                'waitlist' => $counts[$id][V::WAITLIST] ?? 0,
                'capacity' => $e->getCapacity(),
                'registeredPreview' => array_map($person, $preview[$id] ?? []),
                'myRegistration' => $mine[$id] ?? null,
                'winners' => array_map($person, $winners[$id] ?? []),
                'cancelReason' => $e->getCancelReason(),
                'cancelledAt' => self::iso($e->getCancelledAt()),
                'teamCount' => $e->isTeam() ? ($teamCounts[$id] ?? 0) : null,
            ] + TeamView::settings($e);
        }

        return $out;
    }

    // ── La page d'un événement ──────────────────────────────────────────────────────────────────

    public function detail(CommunityEvent $e, User $viewer, bool $canManage): array
    {
        $view = $this->cards([$e], $viewer)[0];
        $now = $this->clock->now();
        $view['description'] = $e->getDescription();
        $view['canManage'] = $canManage;
        // Le barème, pour « En bref » (spec 12, § 9.2) : points par place, plus la participation.
        $view['scoring'] = $e->countsForSeason() ? ['scale' => $this->scoring->scale(), 'participation' => $this->scoring->participation()] : null;

        // Les participants : inscrits, puis la liste d'attente (dans l'ordre).
        $active = $this->registrations->active($e);
        $characters = $this->people->characters(array_map(fn (Registration $r) => $r->getCharacter()?->getId(), $active));
        $line = function (Registration $r) use ($characters, $e, $canManage) {
            $row = EventPeople::person($r->getUser()->getId(), $characters[$r->getCharacter()?->getId()] ?? null) + ['registeredAt' => self::iso($r->getRegisteredAt())];
            if ($e->isLoto()) {
                $row['prospection'] = $r->getProspection();
            }
            if ($canManage) {
                $row['present'] = $r->getPresent();
            }
            if ($e->isTeam() && ($canManage || !$e->isDrawTeams() || $e->getTeamsAnnouncedAt() !== null)) {
                $row['teamId'] = $r->getTeam()?->getId();
            }

            return $row;
        };
        $registered = array_values(array_filter($active, fn (Registration $r) => $r->isRegistered()));
        $waitlist = array_values(array_filter($active, fn (Registration $r) => $r->isWaitlisted()));
        $view['participants'] = array_map($line, $registered);
        $view['waitlistMembers'] = array_map($line, $waitlist);

        // Moi : mon principal, mon inscription, ma place sur la liste d'attente.
        $main = $this->people->mains([$viewer->getId()])[$viewer->getId()] ?? null;
        $mine = $this->registrations->find($e, $viewer);
        $position = null;
        if ($mine?->isWaitlisted()) {
            foreach ($waitlist as $i => $r) {
                if ($r->getId() === $mine->getId()) {
                    $position = $i + 1;
                }
            }
        }
        $view['me'] = [
            'character' => $main !== null && !$main['archived'] ? EventPeople::person($viewer->getId(), $main) : null,
            'registration' => $mine?->isActive() ? [
                'status' => $mine->getStatus(),
                'prospection' => $mine->getProspection(),
                'registeredAt' => self::iso($mine->getRegisteredAt()),
                'waitlistPosition' => $position,
            ] : null,
            'canRegister' => !$e->isSkin() && !$e->isFreeTeams() && EventMoment::registrationOpen($e, $now) && !($mine?->isActive()),
            // Équipes libres (lot 12.1) : créer son équipe, tant qu'il reste une place d'équipe.
            'canCreateTeam' => $e->isFreeTeams() && EventMoment::registrationOpen($e, $now) && !($mine?->isActive()) && !$this->registrations->isFull($e),
        ];

        // Les équipes (lot 12.1) : la liste, mon équipe, mes invitations.
        $view = array_merge($view, $this->teamView->forDetail($e, $viewer, $canManage));

        // La cagnotte (montant saisi par l'animateur, décision du 16 décembre 2026).
        $history = $this->pot->history($e);
        $prizes = $this->pot->prizes($e);
        $shares = EventScoring::prizeShares($e->getPotKamas(), $prizes, array_combine(array_keys($prizes), array_keys($prizes)));
        $view['pot'] += [
            'updatedAt' => self::iso(($history[0] ?? null)?->getCreatedAt()),
            'prizes' => array_map(fn (int $place) => ['place' => $place, 'percent' => $prizes[$place], 'kamas' => $shares[$place]], array_keys($prizes)),
        ];

        // Le sondage de date.
        $view['poll'] = $e->getStatus() === V::POLL || ($canManage && $e->isDraft()) ? $this->poll($e, $viewer, $canManage) : null;

        // Les résultats, une fois publiés.
        $view['results'] = $e->isClosed() ? $this->resultLines($e, $this->results->results($e)) : null;

        // Le loto : la plage et les tirages.
        $view['loto'] = $e->isLoto() ? $this->draws($e) : null;

        // Le concours de skin : mon dépôt et mes votes (jamais les compteurs ici).
        if ($e->isSkin()) {
            $entry = $this->skins->mine($e, $viewer);
            $view['skin'] = [
                'entries' => count($this->skins->entries($e)),
                'votesPerMember' => $e->getSkinVotesPerMember(),
                'myVotes' => $this->skins->myVotes($e, $viewer),
                'voteOpen' => EventMoment::voteOpen($e, $now),
                'depositOpen' => EventMoment::registrationOpen($e, $now),
                'myEntry' => $entry ? $this->entry($entry->getId(), $entry->getTitle(), $entry->getMedia()->getHash()) : null,
            ];
        }

        return $view;
    }

    /** La galerie du concours : les compteurs (votes, pénalités, places) seulement après les résultats. */
    public function skins(CommunityEvent $e, User $viewer): array
    {
        $entries = $this->skins->entries($e);
        $mains = $this->people->mains(array_map(fn ($s) => $s->getUser()->getId(), $entries));
        $myVotes = array_flip($this->skins->myVotes($e, $viewer));
        $tally = $e->isClosed() ? array_column($this->skins->tally($e), null, 'entryId') : [];
        // Par équipes (lot 12.1) : l'équipe de chaque skin, « Ton coéquipier » sur ceux de mon équipe.
        $showTeams = $e->isTeam() && (!$e->isDrawTeams() || $e->getTeamsAnnouncedAt() !== null);
        $teamOf = $showTeams ? $this->skins->teamsByUser($e) : [];
        $teamNames = $showTeams ? $this->teamView->names($e) : [];
        $myTeam = $teamOf[$viewer->getId()] ?? null;
        $items = [];
        foreach ($entries as $s) {
            $item = $this->entry($s->getId(), $s->getTitle(), $s->getMedia()->getHash()) + [
                'author' => EventPeople::person($s->getUser()->getId(), $mains[$s->getUser()->getId()] ?? null),
                'mine' => $s->getUser()->getId() === $viewer->getId(),
                'myVote' => isset($myVotes[$s->getId()]),
                'disqualified' => $s->isDisqualified(),
                'width' => $s->getMedia()->getWidth(),
                'height' => $s->getMedia()->getHeight(),
            ];
            if ($showTeams) {
                $teamId = $teamOf[$s->getUser()->getId()] ?? null;
                $item['team'] = $teamId !== null ? ['id' => $teamId, 'name' => $teamNames[$teamId] ?? null] : null;
                $item['teammate'] = $teamId !== null && $teamId === $myTeam && !$item['mine'];
            }
            if ($e->isClosed()) {
                $t = $tally[$s->getId()];
                $item += ['votes' => $t['votes'], 'penalty' => $t['penalty'], 'penaltyReason' => $s->getPenaltyReason(), 'net' => $t['net'], 'place' => $t['place']];
            }
            $items[] = $item;
        }
        if ($e->isClosed()) {
            usort($items, fn ($a, $b) => [$a['place'] === null, $a['place'], $a['id']] <=> [$b['place'] === null, $b['place'], $b['id']]);
        }

        $teamTally = null;
        if ($e->isClosed() && $e->isTeam()) {
            $present = $this->results->presentTeams($e)['teams'];
            $teamTally = array_map(fn (array $row) => $row + ['name' => $teamNames[$row['teamId']] ?? null], $this->skins->teamTally($e, array_keys(array_filter($present, fn ($t) => $t['classable']))));
        }

        return [
            'items' => $items,
            'teamTally' => $teamTally,
            'teamsPending' => $e->isDrawTeams() && $e->getTeamsAnnouncedAt() === null,
            'votesPerMember' => $e->getSkinVotesPerMember(),
            'myVotes' => array_keys($myVotes),
            'voteOpen' => EventMoment::voteOpen($e, $this->clock->now()),
            'revealed' => $e->isClosed(),
        ];
    }

    /** Les tirages du loto, interrogés toutes les 3 s pendant la soirée. */
    public function draws(CommunityEvent $e): array
    {
        $draws = $this->loto->draws($e);
        $winnerIds = array_merge(...array_map(fn (Draw $d) => $d->getWinnerUserIds(), $draws ?: []));
        $registrations = [];
        foreach ($this->registrations->active($e) as $r) {
            $registrations[$r->getUser()->getId()] = $r->getCharacter()?->getId();
        }
        $characters = $this->people->characters(array_values(array_intersect_key($registrations, array_flip($winnerIds))));
        $range = $this->loto->range($e);

        return [
            'moment' => EventMoment::of($e, $this->clock->now()),
            'range' => $range,
            'won' => $this->loto->winningDraw($e) !== null,
            'draws' => array_map(fn (Draw $d) => [
                'id' => $d->getId(),
                'number' => $d->getNumber(),
                'rangeMin' => $d->getRangeMin(),
                'rangeMax' => $d->getRangeMax(),
                'drawnAt' => self::iso($d->getDrawnAt()),
                'winners' => array_map(fn (int $id) => EventPeople::person($id, $characters[$registrations[$id] ?? 0] ?? null), $d->getWinnerUserIds()),
                'winnerTeamIds' => $d->getWinnerTeamIds(),
            ], $draws),
        ];
    }

    // ── Le classement ───────────────────────────────────────────────────────────────────────────

    public function ranking(?int $season, User $viewer): array
    {
        $rows = $this->ranking->ranking($season);
        $db = $this->em->getConnection();
        $events = $db->fetchAllAssociative(
            'SELECT id, slug, type, title, starts_at, ends_at, status FROM community_event WHERE counts_for_season AND status IN (:st)' . ($season !== null ? ' AND season = :season' : '') . ' ORDER BY COALESCE(ends_at, starts_at), id',
            ['st' => [V::CLOSED, V::PUBLISHED]] + ($season !== null ? ['season' => $season] : []),
            ['st' => ArrayParameterType::STRING],
        );
        $closedIds = array_map(fn ($e) => (int) $e['id'], array_filter($events, fn ($e) => $e['status'] === V::CLOSED));
        $cells = [];
        if ($closedIds !== []) {
            foreach ($db->fetchAllAssociative(
                'SELECT event_id, user_id, place, points FROM community_event_result WHERE event_id IN (:ids) AND user_id IS NOT NULL',
                ['ids' => $closedIds], ['ids' => ArrayParameterType::INTEGER],
            ) as $row) {
                $cells[(int) $row['user_id']][(int) $row['event_id']] = ['place' => $row['place'] !== null ? (int) $row['place'] : null, 'points' => (int) $row['points']];
            }
        }
        $mains = $this->people->mains(array_column($rows, 'userId'));
        $lines = array_map(fn (array $r) => [
            'rank' => $r['rank'],
            'person' => EventPeople::person($r['userId'], $mains[$r['userId']] ?? null),
            'points' => $r['points'],
            'wins' => $r['wins'],
            'podiums' => $r['podiums'],
            'participations' => $r['participations'],
            'kamas' => $r['kamas'],
            'cells' => (object) ($cells[$r['userId']] ?? []),
            'me' => $r['userId'] === $viewer->getId(),
        ], $rows);
        $seasons = array_map('intval', $db->fetchFirstColumn('SELECT DISTINCT season FROM community_event WHERE season IS NOT NULL AND status IN (:st) ORDER BY season', ['st' => [V::CLOSED, V::PUBLISHED]], ['st' => ArrayParameterType::STRING]));
        $current = EventSeason::of($this->clock->now());
        if (!in_array($current, $seasons, true)) {
            $seasons[] = $current;
            sort($seasons);
        }
        $me = null;
        foreach ($lines as $line) {
            if ($line['me']) {
                $me = $line;
            }
        }

        return [
            'season' => $season,
            'seasons' => $seasons,
            'scale' => $this->scoring->scale(),
            'participation' => $this->scoring->participation(),
            'events' => array_map(fn ($e) => [
                'id' => (int) $e['id'],
                'slug' => $e['slug'],
                'type' => $e['type'],
                'title' => $e['title'],
                'startsAt' => self::iso($e['starts_at'] ? new \DateTimeImmutable($e['starts_at']) : null),
                'done' => $e['status'] === V::CLOSED,
            ], $events),
            'rows' => $lines,
            'me' => $me,
        ];
    }

    // ── L'accueil ───────────────────────────────────────────────────────────────────────────────

    /**
     * Le prochain événement et, au plus, deux actions qui attendent le membre, la plus pressée
     * d'abord (spec 12, § 9.6).
     *
     * @param array<string, list<CommunityEvent>> $groups
     */
    public function next(array $groups, User $viewer): array
    {
        $now = $this->clock->now();
        $candidates = array_values(array_filter(
            array_merge($groups[V::G_LIVE], $groups[V::G_UPCOMING]),
            fn (CommunityEvent $e) => !$e->isCancelled(),
        ));
        $actions = [];
        foreach ($candidates as $e) {
            $moment = EventMoment::of($e, $now);
            $registration = $this->registrations->find($e, $viewer);
            if (EventMoment::voteOpen($e, $now)) {
                $left = $e->getSkinVotesPerMember() - count($this->skins->myVotes($e, $viewer));
                $isEntrant = $this->skins->mine($e, $viewer) !== null;
                if ($left > 0 && count($this->skins->entries($e)) > ($isEntrant ? 1 : 0)) {
                    $actions[] = ['kind' => 'vote', 'slug' => $e->getSlug(), 'type' => $e->getType(), 'title' => $e->getTitle(), 'remaining' => $left, 'deadline' => self::iso($e->getSkinVoteEndsAt())];
                }
            } elseif ($moment === V::M_POLL && $this->polls->isOpen($e)) {
                $answered = array_filter($this->polls->tallies($this->events->slots($e), $viewer), fn (array $t) => $t['mine'] !== null);
                if ($answered === []) {
                    $actions[] = ['kind' => 'poll', 'slug' => $e->getSlug(), 'type' => $e->getType(), 'title' => $e->getTitle(), 'deadline' => self::iso($e->getPollClosesAt())];
                }
            } elseif ($moment === V::M_OPEN && !($registration?->isActive())) {
                $closes = $e->getRegistrationClosesAt();
                if ($closes !== null && $closes->getTimestamp() - $now->getTimestamp() <= 72 * 3600) {
                    $actions[] = ['kind' => $e->isSkin() ? 'skin' : 'register', 'slug' => $e->getSlug(), 'type' => $e->getType(), 'title' => $e->getTitle(), 'deadline' => self::iso($closes)];
                }
            }
        }
        usort($actions, fn ($a, $b) => [$a['deadline'] === null, $a['deadline']] <=> [$b['deadline'] === null, $b['deadline']]);

        // Le prochain événement : ce qui se joue maintenant, sinon le prochain à venir ; un
        // événement joué qui attend ses résultats ne passe qu'en dernier recours.
        $featured = null;
        foreach ([V::M_LIVE, null, V::M_RESULTS_PENDING] as $wanted) {
            foreach ($candidates as $e) {
                $moment = EventMoment::of($e, $now);
                if ($wanted === null ? EventMoment::group($moment) === V::G_UPCOMING : $moment === $wanted) {
                    $featured = $e;
                    break 2;
                }
            }
        }

        return [
            'event' => $featured !== null ? $this->cards([$featured], $viewer)[0] : null,
            'actions' => array_slice($actions, 0, 2),
        ];
    }

    public function typePoll(?TypePoll $poll, User $viewer): ?array
    {
        if ($poll === null) {
            return null;
        }
        $tally = $this->typePolls->tally($poll, $viewer);

        return [
            'id' => $poll->getId(),
            'question' => $poll->getQuestion(),
            'closesAt' => self::iso($poll->getClosesAt()),
            'open' => $poll->isOpen($this->clock->now()),
            'total' => $tally['total'],
            'mine' => $tally['mine'],
            'options' => array_map(fn ($o) => ['id' => $o->getId(), 'label' => $o->getLabel(), 'votes' => $tally['counts'][$o->getId()] ?? 0], $this->typePolls->options($poll)),
        ];
    }

    // ── La gestion ──────────────────────────────────────────────────────────────────────────────

    /** @param list<CommunityEvent> $events */
    public function adminList(array $events, User $viewer): array
    {
        $events = array_values($events);
        $cards = $this->cards($events, $viewer);
        foreach ($cards as $i => $card) {
            $cards[$i]['pending'] = [
                'results' => $card['moment'] === V::M_RESULTS_PENDING,
                'poll' => $card['moment'] === V::M_POLL,
                'teams' => $this->teams->needsSettling($events[$i]),
            ];
        }

        return $cards;
    }

    public function adminDetail(CommunityEvent $e, User $viewer): array
    {
        $view = $this->detail($e, $viewer, true);
        $view['raw'] = [
            'slug' => $e->getSlug(),
            'illustration' => $e->getIllustration(),
            'hostUserId' => $e->getHost()?->getId(),
            'capacity' => $e->getCapacity(),
            'potGoalKamas' => $e->getPotGoalKamas(),
            'skinVotesPerMember' => $e->getSkinVotesPerMember(),
            'lotoRangeMin' => $e->getLotoRangeMin(),
            'lotoRangeMax' => $e->getLotoRangeMax(),
            'announceDiscord' => $e->announcesOnDiscord(),
            'reminders' => $e->sendsReminders(),
            'publishedAt' => self::iso($e->getPublishedAt()),
            'closedAt' => self::iso($e->getClosedAt()),
            'createdAt' => self::iso($e->getCreatedAt()),
        ] + TeamView::settings($e);
        $view['poll'] = $this->poll($e, $viewer, true);

        $history = $this->pot->history($e);
        $authors = $this->people->mains(array_filter(array_map(fn ($u) => $u->getCreatedBy()?->getId(), $history)));
        $view['potHistory'] = array_map(fn ($u) => [
            'id' => $u->getId(),
            'previousKamas' => $u->getPreviousKamas(),
            'kamas' => $u->getKamas(),
            'previousItems' => $u->getPreviousItems(),
            'items' => $u->getItems(),
            'note' => $u->getNote(),
            'increase' => $u->isIncrease(),
            'announcedAt' => self::iso($u->getAnnouncedAt()),
            'createdAt' => self::iso($u->getCreatedAt()),
            'by' => $u->getCreatedBy() ? EventPeople::person($u->getCreatedBy()->getId(), $authors[$u->getCreatedBy()->getId()] ?? null) : null,
        ], $history);

        // Les résultats à saisir : la proposition (enregistrés, tirage ou votes), avec les gains.
        $proposal = in_array($e->getStatus(), [V::PUBLISHED, V::CLOSED], true) ? $this->results->proposal($e) : [];
        $presents = $this->results->presents($e);
        $characters = $this->people->characters(array_map(fn (Registration $r) => $r->getCharacter()?->getId(), $presents));
        $delivered = [];
        foreach ($this->results->results($e) as $r) {
            if ($r->getUser() !== null) {
                $delivered[$r->getUser()->getId()] = self::iso($r->getDeliveredAt());
            }
        }
        $person = fn (int $userId) => EventPeople::person($userId, $characters[$presents[$userId]->getCharacter()?->getId()] ?? null);
        if ($e->isTeam()) {
            // Une ligne par équipe (lot 12.1) : ses présents, chacun avec « remis ».
            $names = $this->teamView->names($e);
            $view['resultsDraft'] = array_map(fn (array $row) => $row + [
                'name' => $row['teamId'] !== null ? ($names[$row['teamId']] ?? null) : null,
                'people' => array_map(fn (int $id) => $person($id) + ['deliveredAt' => $delivered[$id] ?? null], $row['members']),
            ], $proposal);
        } else {
            $view['resultsDraft'] = array_map(fn (array $row) => $row + [
                'person' => $person($row['userId']),
                'deliveredAt' => $delivered[$row['userId']] ?? null,
            ], $proposal);
        }
        $absents = array_filter($this->registrations->active($e), fn (Registration $r) => $r->isRegistered() && $r->getPresent() === false);
        $absentCharacters = $this->people->characters(array_map(fn (Registration $r) => $r->getCharacter()?->getId(), $absents));
        $view['absents'] = array_values(array_map(fn (Registration $r) => EventPeople::person($r->getUser()->getId(), $absentCharacters[$r->getCharacter()?->getId()] ?? null), $absents));

        if ($e->isSkin()) {
            $view['skinsAdmin'] = $this->skinsAdmin($e);
        }

        return $view;
    }

    /** Pour juger « l'inédit » : chaque skin, son décompte provisoire et les skins déjà présentés par le même membre. */
    private function skinsAdmin(CommunityEvent $e): array
    {
        $tally = array_column($this->skins->tally($e), null, 'entryId');
        $entries = $this->skins->entries($e);
        $userIds = array_map(fn ($s) => $s->getUser()->getId(), $entries);
        $mains = $this->people->mains($userIds);
        $history = [];
        if ($userIds !== []) {
            foreach ($this->em->getConnection()->fetchAllAssociative(<<<'SQL'
                SELECT s.user_id, s.title, m.hash, e.title AS event_title, e.slug, e.starts_at
                FROM community_event_skin_entry s JOIN media m ON m.id = s.media_id JOIN community_event e ON e.id = s.event_id
                WHERE s.user_id IN (:u) AND s.event_id <> :e ORDER BY e.starts_at DESC
            SQL, ['u' => $userIds, 'e' => $e->getId()], ['u' => ArrayParameterType::INTEGER]) as $row) {
                $history[(int) $row['user_id']][] = ['title' => $row['title'], 'thumbUrl' => $this->media->thumb($row['hash']), 'event' => $row['event_title'], 'slug' => $row['slug']];
            }
        }

        return array_map(fn ($s) => $this->entry($s->getId(), $s->getTitle(), $s->getMedia()->getHash()) + [
            'author' => EventPeople::person($s->getUser()->getId(), $mains[$s->getUser()->getId()] ?? null),
            'votes' => $tally[$s->getId()]['votes'],
            'net' => $tally[$s->getId()]['net'],
            'place' => $tally[$s->getId()]['place'],
            'penalty' => $s->getPenaltyVotes(),
            'penaltyReason' => $s->getPenaltyReason(),
            'disqualified' => $s->isDisqualified(),
            'history' => $history[$s->getUser()->getId()] ?? [],
        ], $entries);
    }

    private function poll(CommunityEvent $e, User $viewer, bool $canManage): array
    {
        $slots = $this->events->slots($e);
        $tallies = $this->polls->tallies($slots, $viewer);
        $names = [];
        if ($canManage) {
            $ids = [];
            foreach ($tallies as $t) {
                foreach ($t['userIds'] as $list) {
                    array_push($ids, ...$list);
                }
            }
            $names = $this->people->mains($ids);
        }

        return [
            'open' => $this->polls->isOpen($e),
            'closesAt' => self::iso($e->getPollClosesAt()),
            'slots' => array_map(function ($slot) use ($tallies, $canManage, $names) {
                $t = $tallies[$slot->getId()];
                $row = ['id' => $slot->getId(), 'startsAt' => self::iso($slot->getStartsAt()), 'counts' => $t['counts'], 'mine' => $t['mine']];
                if ($canManage) {
                    $row['who'] = array_map(fn (array $ids) => array_map(fn (int $id) => EventPeople::person($id, $names[$id] ?? null), $ids), $t['userIds']);
                }

                return $row;
            }, $slots),
        ];
    }

    /** @param list<Result> $results */
    private function resultLines(CommunityEvent $e, array $results): array
    {
        $characters = $this->people->characters(array_map(fn (Result $r) => $r->getCharacter()?->getId(), $results));
        $names = $e->isTeam() ? $this->teamView->names($e) : [];

        return array_map(fn (Result $r) => ($e->isTeam() ? ['team' => $r->getTeam() ? ['id' => $r->getTeam()->getId(), 'name' => $names[$r->getTeam()->getId()] ?? null, 'kamasWon' => $r->getTeam()->getKamasWon()] : null] : []) + [
            'person' => EventPeople::person($r->getUser()?->getId(), $characters[$r->getCharacter()?->getId()] ?? null),
            'place' => $r->getPlace(),
            'points' => $r->getPoints(),
            'kamasWon' => $r->getKamasWon(),
            'itemsWon' => $r->getItemsWon(),
            'note' => $r->getNote(),
            'delivered' => $r->getDeliveredAt() !== null,
        ], $results);
    }

    private function entry(int $id, ?string $title, string $hash): array
    {
        return ['id' => $id, 'title' => $title, 'url' => $this->media->full($hash), 'thumbUrl' => $this->media->thumb($hash)];
    }

    public static function iso(?\DateTimeInterface $at): ?string
    {
        return $at?->format(DATE_ATOM);
    }
}
