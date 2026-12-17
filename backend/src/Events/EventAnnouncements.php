<?php

namespace App\Events;

use App\Entity\Characters;
use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Result;
use App\Entity\GuildEvent;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use App\Notification\CommunityEventNotifier;
use App\Notification\DisplayNames;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Ce que les actions de l'animateur annoncent (spec 12, § 10) : la cloche, le journal de la guilde
 * (`event.published`, `event.closed`, `event.cancelled`) et le salon Discord. Appelé après l'action
 * réussie ; la cloche et le journal sont écrits ensemble, Discord part à la fin de la réponse.
 *
 * Les échéances (rappels, cagnotte, vote du skin) sont dans EventDeadlines.
 */
final class EventAnnouncements
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EventSiteNotifications $bell,
        private readonly CommunityEventNotifier $discord,
        private readonly EventSeasonRewards $seasonRewards,
        private readonly LotoService $loto,
        private readonly DisplayNames $names,
        private readonly ClockInterface $clock,
        private readonly TeamRoster $roster,
        private readonly TeamNotifications $teamBell,
    ) {
    }

    /**
     * « Annoncer les équipes » (lot 12.1) : la cloche est partie avec l'annonce (TeamService) ;
     * Discord publie les équipes et leurs capitaines.
     */
    public function teams(CommunityEvent $e): CommunityEvent
    {
        $teams = [];
        foreach ($this->roster->teams($e) as $team) {
            $members = array_map(fn ($r) => $r->getCharacter()?->getPseudo() ?? $this->names->of($r->getUser()), $this->roster->members($team));
            $teams[] = [
                'name' => $this->teamBell->name($team),
                'captain' => $team->getCaptain() !== null ? $this->names->of($team->getCaptain()) : null,
                'members' => $members,
            ];
        }
        $this->discord->teams($e, $teams);

        return $e;
    }

    /** Publié, directement ou en choisissant le créneau du sondage ($fromPoll). */
    public function published(CommunityEvent $e, User $by, bool $fromPoll = false): CommunityEvent
    {
        if ($fromPoll && $e->getStartsAt() !== null) {
            $text = sprintf('« %s » aura lieu %s', $e->getTitle(), EventFormat::date($e->getStartsAt()));
            foreach ($this->pollAnswerers($e) as $user) {
                $this->bell->send($user, EventSiteNotifications::DATE_CHOSEN, $e, $text);
            }
        }
        $this->journal($e, GuildEvent::EVENT_PUBLISHED, $this->hostCharacter($e), $by);
        $this->em->flush();
        $this->discord->published($e);

        return $e;
    }

    public function pollOpened(CommunityEvent $e): CommunityEvent
    {
        $this->discord->pollOpened($e, $this->slotDates($e), false);

        return $e;
    }

    /** « Relancer sur Discord » (POST /admin/events/{id}/poll/remind). */
    public function pollReminder(CommunityEvent $e): CommunityEvent
    {
        if ($e->getStatus() !== V::POLL) {
            throw EventError::refused('not_poll', 'Aucun sondage de date n\'est ouvert.');
        }
        if (!$e->announcesOnDiscord()) {
            throw EventError::refused('no_discord', 'Cet événement n\'est pas annoncé sur Discord.');
        }
        $this->discord->pollOpened($e, $this->slotDates($e), true);

        return $e;
    }

    public function cancelled(CommunityEvent $e, User $by): CommunityEvent
    {
        $text = sprintf('« %s » est annulé : %s', $e->getTitle(), $e->getCancelReason() ?? '');
        foreach ($this->concerned($e) as $user) {
            $this->bell->send($user, EventSiteNotifications::CANCELLED, $e, $text);
        }
        $this->journal($e, GuildEvent::EVENT_CANCELLED, $this->hostCharacter($e), $by, ['reason' => $e->getCancelReason()]);
        $this->em->flush();
        $this->discord->cancelled($e);

        return $e;
    }

    /**
     * Les résultats publiés (ou republiés après correction) : la cloche de chaque participant avec
     * sa place, le journal du gagnant, Discord, puis les récompenses de saison si elle est réglée.
     *
     * @param list<Result> $results
     */
    public function closed(CommunityEvent $e, array $results, User $by): CommunityEvent
    {
        $corrected = $e->getResultsAnnouncedAt() !== null;
        $rows = [];
        $winners = [];
        foreach ($results as $r) {
            if ($r->getUser() === null) {
                continue;
            }
            $pseudo = $r->getCharacter()?->getPseudo() ?? $this->names->of($r->getUser());
            $rows[] = ['pseudo' => $pseudo, 'place' => $r->getPlace(), 'points' => $r->getPoints()];
            if ($r->getPlace() === 1) {
                $winners[] = $r;
            }
            $this->bell->send($r->getUser(), EventSiteNotifications::RESULTS, $e, $this->resultText($e, $r, $corrected), ['place' => $r->getPlace(), 'points' => $r->getPoints()] + ($r->getTeam() !== null ? ['teamId' => $r->getTeam()->getId(), 'kamasWon' => $r->getKamasWon()] : []));
        }

        $winnerCharacter = ($winners[0] ?? null)?->getCharacter();
        $payload = ['winners' => array_map(fn (Result $r) => $r->getCharacter()?->getPseudo() ?? $this->names->of($r->getUser()), $winners), 'participants' => count($rows), 'corrected' => $corrected];
        $this->journal($e, GuildEvent::EVENT_CLOSED, $winnerCharacter ?? $this->hostCharacter($e), $by, $payload + ['won' => $winnerCharacter !== null]);
        $e->setResultsAnnouncedAt($this->clock->now());
        $this->em->flush();

        $draw = $e->isLoto() ? $this->loto->winningDraw($e) : null;
        if ($e->isTeam()) {
            $this->discord->teamResults($e, $this->teamRows($results), $draw, count($rows), $corrected);
        } else {
            $this->discord->results($e, $rows, $draw, $corrected);
        }
        if ($e->countsForSeason() && $e->getSeason() !== null) {
            $this->seasonRewards->settle($e->getSeason());
        }

        return $e;
    }

    /**
     * Les équipes classées, dans l'ordre des places (les non classées ensuite).
     *
     * @param list<Result> $results
     * @return list<array{name: string, place: ?int, points: int, members: list<string>, kamasWon: ?int}>
     */
    private function teamRows(array $results): array
    {
        $teams = [];
        foreach ($results as $r) {
            $team = $r->getTeam();
            if ($team === null || $r->getUser() === null) {
                continue;
            }
            $teams[$team->getId()] ??= ['name' => $this->teamBell->name($team), 'place' => $r->getPlace(), 'points' => $r->getPoints(), 'members' => [], 'kamasWon' => $team->getKamasWon()];
            $teams[$team->getId()]['members'][] = $r->getCharacter()?->getPseudo() ?? $this->names->of($r->getUser());
        }
        $rows = array_values($teams);
        usort($rows, fn ($a, $b) => [$a['place'] === null, $a['place']] <=> [$b['place'] === null, $b['place']]);

        return $rows;
    }

    private function resultText(CommunityEvent $e, Result $r, bool $corrected): string
    {
        $what = sprintf('%s de « %s »', $corrected ? 'Résultats corrigés' : 'Résultats', $e->getTitle());
        $points = $e->countsForSeason() ? sprintf(' (%d pts)', $r->getPoints()) : '';
        if ($r->getTeam() !== null) {
            // Par équipes : la place de l'équipe, ta part des gains, tes points.
            $team = $this->teamBell->name($r->getTeam());
            $share = $r->getKamasWon() ? sprintf(', ta part : %s', EventFormat::kamas($r->getKamasWon())) : '';

            return $r->getPlace() !== null
                ? sprintf('%s : « %s » est %s%s%s', $what, $team, EventFormat::place($r->getPlace(), true), $share, $points)
                : sprintf('%s : merci à « %s »%s', $what, $team, $points);
        }

        return $r->getPlace() !== null
            ? sprintf('%s : tu es %s%s', $what, EventFormat::place($r->getPlace()), $points)
            : sprintf('%s : merci de ta participation%s', $what, $points);
    }

    /** Le personnage principal de l'animateur affiché (sinon du créateur), pour le journal. */
    private function hostCharacter(CommunityEvent $e): ?Characters
    {
        $user = $e->getHost() ?? $e->getCreatedBy();

        return $user?->getCharacterId() !== null ? $this->em->find(Characters::class, $user->getCharacterId()) : null;
    }

    private function journal(CommunityEvent $e, string $type, ?Characters $character, User $by, array $extra = []): void
    {
        if ($character === null) {
            return; // le journal est rattaché à un personnage : sans lui, rien à écrire
        }
        $this->em->persist((new GuildEvent($type, $character, \DateTime::createFromInterface($this->clock->now())))
            ->setActor($by)
            ->setPayload(['eventId' => $e->getId(), 'slug' => $e->getSlug(), 'title' => $e->getTitle(), 'type' => $e->getType()] + $extra));
    }

    /** @return list<User> les inscrits (et la liste d'attente) et les auteurs d'un skin */
    private function concerned(CommunityEvent $e): array
    {
        $ids = $this->em->getConnection()->fetchFirstColumn(
            'SELECT user_id FROM community_event_registration WHERE event_id = :id AND status IN (:active)
             UNION SELECT user_id FROM community_event_skin_entry WHERE event_id = :id',
            ['id' => $e->getId(), 'active' => [V::REGISTERED, V::WAITLIST]],
            ['active' => ArrayParameterType::STRING],
        );

        return $this->users($ids);
    }

    /** @return list<User> */
    private function pollAnswerers(CommunityEvent $e): array
    {
        return $this->users($this->em->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT a.user_id FROM community_event_poll_answer a JOIN community_event_poll_slot s ON s.id = a.slot_id WHERE s.event_id = :id',
            ['id' => $e->getId()],
        ));
    }

    /** @return list<\DateTimeImmutable> */
    private function slotDates(CommunityEvent $e): array
    {
        return array_map(fn (string $at) => new \DateTimeImmutable($at), $this->em->getConnection()->fetchFirstColumn(
            'SELECT starts_at FROM community_event_poll_slot WHERE event_id = :id ORDER BY starts_at',
            ['id' => $e->getId()],
        ));
    }

    /** @return list<User> */
    private function users(array $ids): array
    {
        sort($ids);

        return array_map(fn ($id) => $this->em->getReference(User::class, (int) $id), array_values(array_unique($ids)));
    }
}
