<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\PotUpdate;
use App\Entity\Events\Registration;
use App\Entity\Events\TypePoll;
use App\Entity\User;
use App\Entraide\ParisTime;
use App\Events\EventVocabulary as V;
use App\Notification\CommunityEventNotifier;
use App\Taverne\Reward\RewardAnnouncer;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Les échéances des événements (spec 12, § 12), lancées toutes les 5 minutes par
 * `app:events:echeances`. Idempotent : chaque envoi est marqué (colonnes `*_at`), relu sous le
 * verrou de l'événement ; un second passage ne refait rien. Discord part après le commit.
 *
 * 1. La veille de la clôture : « les inscriptions ferment demain » (sauf si l'événement vient
 *    d'être publié : l'annonce le dit déjà) ; en équipes libres, la cloche des capitaines d'une
 *    équipe sous le minimum (lot 12.1).
 * 2. La clôture des inscriptions (et des dons) : le message final de la cagnotte, qui reprend les
 *    hausses pas encore annoncées. La liste d'attente se fige d'elle-même (plus de promotion après
 *    la clôture, RegistrationService). En équipes, les invitations sans réponse tombent ; les
 *    équipes sous le minimum sont « à régler » (calculé, TeamService::needsSettling).
 * 3. La cagnotte : les hausses regroupées, annoncées 15 minutes après la première.
 * 4. 1 h avant le début : le salon, la cloche et le message privé des inscrits (Discord relié, sur
 *    le serveur, `dm_reminders` gardé).
 * 5. Le vote du skin ouvert : la cloche des participants et le salon.
 * 6. La fin de l'événement (pour un skin, du vote) : la cloche de l'animateur, « à clôturer ».
 * 7. Les sondages du prochain type arrivés à échéance : fermés.
 * 8. La saison écoulée : ses récompenses (EventSeasonRewards), si tous ses événements sont clos.
 * 9. Les images envoyées qui ne servent plus (skin remplacé, illustration changée) depuis 1 jour.
 *
 * L'heure vient de l'horloge Symfony (pilotable en test).
 */
final class EventDeadlines
{
    public const POT_GROUP_MINUTES = 15;
    public const CLOSING_SOON_HOURS = 24;
    public const START_REMINDER_MINUTES = 60;
    public const MEDIA_GRACE_HOURS = 24;

    /** @var list<callable> Discord, après le commit */
    private array $outbox = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EventLock $lock,
        private readonly EventSiteNotifications $bell,
        private readonly CommunityEventNotifier $discord,
        private readonly EventSeasonRewards $seasonRewards,
        private readonly RewardAnnouncer $rewardAnnouncer,
        private readonly ClockInterface $clock,
        private readonly TeamRoster $roster,
        private readonly TeamNotifications $teamBell,
    ) {
    }

    /** @return array<string, int> ce qui a été fait, par échéance */
    public function run(): array
    {
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
        $this->outbox = [];
        $captains = 0;
        $lapsed = 0;
        $report = [
            'closingSoon' => $this->closingSoon($now, $captains),
            'registrationClosed' => $this->registrationClosed($now, $lapsed),
            'potAnnounced' => $this->potIncreases($now),
        ];
        $report['teamsShort'] = $captains;
        $report['invitesLapsed'] = $lapsed;
        [$report['startingSoon'], $report['reminders'], $report['messages']] = $this->startingSoon($now);
        $report['voteOpened'] = $this->voteOpened($now);
        $report['toClose'] = $this->toClose($now);
        $report['typePollsClosed'] = $this->closeTypePolls($now);
        $report['seasonRewards'] = $this->seasonRewards();
        $report['mediaPurged'] = $this->purgeMedia($now);

        foreach ($this->outbox as $send) {
            $send();
        }
        $this->outbox = [];
        $this->rewardAnnouncer->flush();

        return $report;
    }

    private function closingSoon(\DateTimeImmutable $now, int &$captains): int
    {
        return $this->each(
            'status = :published AND reminded_close_at IS NULL AND registration_closes_at > :now AND registration_closes_at <= :until',
            ['until' => self::sql($now->modify(sprintf('+%d hours', self::CLOSING_SOON_HOURS)))],
            $now,
            function (CommunityEvent $e) use ($now, &$captains) {
                $closes = $e->getRegistrationClosesAt();
                if ($e->getRemindedCloseAt() !== null || $closes === null || $closes <= $now) {
                    return false;
                }
                $e->setRemindedCloseAt($now);
                if ($e->isFreeTeams()) {
                    foreach ($this->roster->teams($e) as $team) {
                        $missing = $e->getTeamMin() - $this->roster->size($team);
                        if ($missing > 0) {
                            $this->teamBell->short($team, $missing);
                            ++$captains;
                        }
                    }
                }
                $justPublished = $e->getPublishedAt() !== null && $e->getPublishedAt() > $closes->modify(sprintf('-%d hours', self::CLOSING_SOON_HOURS));
                if (!$justPublished) {
                    $this->outbox[] = fn () => $this->discord->closingSoon($e, $now);
                }

                return !$justPublished;
            },
        );
    }

    private function registrationClosed(\DateTimeImmutable $now, int &$lapsed): int
    {
        return $this->each(
            'status = :published AND closed_announced_at IS NULL AND registration_closes_at <= :now',
            [],
            $now,
            function (CommunityEvent $e) use ($now, &$lapsed) {
                if ($e->getClosedAnnouncedAt() !== null || $e->getRegistrationClosesAt() === null || $e->getRegistrationClosesAt() > $now) {
                    return false;
                }
                $e->setClosedAnnouncedAt($now);
                if ($e->isTeam()) {
                    foreach ($this->roster->teams($e) as $team) {
                        foreach ($this->roster->pendingInvites($team) as $invite) {
                            $invite->lapse($now);
                            ++$lapsed;
                        }
                    }
                }
                foreach ($this->unannouncedPot($e) as $update) {
                    $update->setAnnouncedAt($now); // reprises dans le message final
                }
                $count = $e->isSkin() ? $this->skinCount($e) : $this->registeredCount($e);
                $this->outbox[] = fn () => $this->discord->potFinal($e, $count);

                return true;
            },
        );
    }

    private function potIncreases(\DateTimeImmutable $now): int
    {
        $ids = $this->em->getConnection()->fetchFirstColumn(
            'SELECT event_id FROM community_event_pot_update WHERE announced_at IS NULL GROUP BY event_id HAVING min(created_at) <= :limit ORDER BY event_id',
            ['limit' => self::sql($now->modify(sprintf('-%d minutes', self::POT_GROUP_MINUTES)))],
        );
        $done = 0;
        foreach ($ids as $id) {
            $done += $this->locked((int) $id, function (CommunityEvent $e) use ($now) {
                $updates = $this->unannouncedPot($e);
                if ($updates === []) {
                    return false;
                }
                foreach ($updates as $update) {
                    $update->setAnnouncedAt($now);
                }
                // Annulé, clos ou inscriptions closes : marqué sans message (le message final l'a dit).
                if ($e->getStatus() !== V::PUBLISHED || $e->getClosedAnnouncedAt() !== null) {
                    return false;
                }
                $increases = array_values(array_filter($updates, fn (PotUpdate $u) => $u->isIncrease()));
                if ($increases === []) {
                    return false;
                }
                $this->outbox[] = fn () => $this->discord->potIncreased($e, $increases);

                return true;
            });
        }

        return $done;
    }

    /** @return array{int, int, int} événements, rappels dans la cloche, messages privés */
    private function startingSoon(\DateTimeImmutable $now): array
    {
        $reminders = 0;
        $messages = 0;
        $events = $this->each(
            'status = :published AND type <> :skin AND reminded_start_at IS NULL AND starts_at > :now AND starts_at <= :until',
            ['skin' => V::SKIN, 'until' => self::sql($now->modify(sprintf('+%d minutes', self::START_REMINDER_MINUTES)))],
            $now,
            function (CommunityEvent $e) use ($now, &$reminders, &$messages) {
                if ($e->getRemindedStartAt() !== null || $e->getStartsAt() === null || $e->getStartsAt() <= $now) {
                    return false;
                }
                $e->setRemindedStartAt($now);
                if (!$e->sendsReminders()) {
                    return false;
                }
                $this->outbox[] = fn () => $this->discord->startingSoon($e);

                $registrations = $this->em->getRepository(Registration::class)->findBy(['event' => $e, 'status' => V::REGISTERED, 'dmRemindedAt' => null]);
                $settings = $this->dmSettings(array_map(fn (Registration $r) => $r->getUser()->getId(), $registrations));
                foreach ($registrations as $registration) {
                    $user = $registration->getUser();
                    $registration->setDmRemindedAt($now);
                    $this->bell->send($user, EventSiteNotifications::REMINDER, $e, sprintf('« %s » commence dans 1 heure', $e->getTitle()));
                    ++$reminders;
                    if (($settings[$user->getId()] ?? true) && $user->getDiscordId() !== null && $user->isDiscordInGuild() === true) {
                        $this->outbox[] = fn () => $this->discord->remind($e, $user);
                        ++$messages;
                    }
                }

                return true;
            },
        );

        return [$events, $reminders, $messages];
    }

    private function voteOpened(\DateTimeImmutable $now): int
    {
        return $this->each(
            'status = :published AND type = :skin AND vote_announced_at IS NULL AND skin_vote_starts_at <= :now AND skin_vote_ends_at > :now',
            ['skin' => V::SKIN],
            $now,
            function (CommunityEvent $e) use ($now) {
                if ($e->getVoteAnnouncedAt() !== null || !EventMoment::voteOpen($e, $now)) {
                    return false;
                }
                $e->setVoteAnnouncedAt($now);
                $entrants = $this->em->getConnection()->fetchFirstColumn(
                    'SELECT user_id FROM community_event_skin_entry WHERE event_id = :id AND NOT disqualified ORDER BY user_id',
                    ['id' => $e->getId()],
                );
                $text = sprintf('Le vote de « %s » est ouvert : va voir les skins', $e->getTitle());
                foreach ($entrants as $userId) {
                    $this->bell->send($this->em->getReference(User::class, (int) $userId), EventSiteNotifications::VOTE_OPEN, $e, $text);
                }
                $count = count($entrants);
                $this->outbox[] = fn () => $this->discord->voteOpened($e, $count);

                return true;
            },
        );
    }

    /** La fin de l'événement (du vote pour un skin) : l'animateur est prévenu qu'il reste à clôturer. */
    private function toClose(\DateTimeImmutable $now): int
    {
        return $this->each(
            'status = :published AND vote_closed_noticed_at IS NULL AND ends_at <= :now',
            [],
            $now,
            function (CommunityEvent $e) use ($now) {
                if ($e->getVoteClosedNoticedAt() !== null || $e->getEndsAt() === null || $e->getEndsAt() > $now) {
                    return false;
                }
                $e->setVoteClosedNoticedAt($now);
                $host = $e->getHost() ?? $e->getCreatedBy();
                if ($host === null) {
                    return false;
                }
                $this->bell->send($host, EventSiteNotifications::TO_CLOSE, $e, $e->isSkin()
                    ? sprintf('Le vote de « %s » est terminé : vérifie le classement et publie les résultats', $e->getTitle())
                    : sprintf('« %s » est terminé : saisis et publie les résultats', $e->getTitle()), ['manage' => true]);

                return true;
            },
        );
    }

    private function closeTypePolls(\DateTimeImmutable $now): int
    {
        $closed = 0;
        foreach ($this->em->getRepository(TypePoll::class)->findBy(['closedAt' => null]) as $poll) {
            if ($poll->getClosesAt() <= $now) {
                $poll->close($now);
                ++$closed;
            }
        }
        $this->em->flush();

        return $closed;
    }

    /** La saison écoulée, une fois (le 1ᵉʳ janvier si tout est clos ; sinon à la clôture du dernier). */
    private function seasonRewards(): int
    {
        $season = (int) ParisTime::local($this->clock->now())->format('Y') - 1;
        if ($this->seasonRewards->settled($season)) {
            return 0;
        }

        return $this->seasonRewards->settle($season)['granted'] ?? 0;
    }

    private function purgeMedia(\DateTimeImmutable $now): int
    {
        return (int) $this->em->getConnection()->executeStatement(<<<'SQL'
            DELETE FROM media m
            WHERE m.created_at < :limit
              AND NOT EXISTS (SELECT 1 FROM community_event_skin_entry s WHERE s.media_id = m.id)
              AND NOT EXISTS (SELECT 1 FROM community_event e WHERE e.illustration = 'media:' || m.hash)
            SQL, ['limit' => self::sql($now->modify(sprintf('-%d hours', self::MEDIA_GRACE_HOURS)))]);
    }

    /**
     * Chaque événement trouvé par $where, relu sous verrou dans sa transaction.
     *
     * @param callable(CommunityEvent): bool $work vrai si quelque chose a été annoncé
     */
    private function each(string $where, array $params, \DateTimeImmutable $now, callable $work): int
    {
        $ids = $this->em->getConnection()->fetchFirstColumn(
            'SELECT id FROM community_event WHERE ' . $where . ' ORDER BY id',
            $params + ['published' => V::PUBLISHED, 'now' => self::sql($now)],
        );
        $done = 0;
        foreach ($ids as $id) {
            $done += $this->locked((int) $id, $work);
        }

        return $done;
    }

    private function locked(int $id, callable $work): int
    {
        $event = $this->em->find(CommunityEvent::class, $id);
        if ($event === null) {
            return 0;
        }
        $outbox = $this->outbox;
        try {
            return $this->lock->run($event, $work) ? 1 : 0;
        } catch (\Throwable $e) {
            $this->outbox = $outbox; // rien n'est parti : les envois préparés sont abandonnés avec la transaction
            throw $e;
        }
    }

    /** @return list<PotUpdate> */
    private function unannouncedPot(CommunityEvent $e): array
    {
        return $this->em->getRepository(PotUpdate::class)->findBy(['event' => $e, 'announcedAt' => null], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    private function registeredCount(CommunityEvent $e): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT count(*) FROM community_event_registration WHERE event_id = ? AND status = ?', [$e->getId(), V::REGISTERED]);
    }

    private function skinCount(CommunityEvent $e): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT count(*) FROM community_event_skin_entry WHERE event_id = ? AND NOT disqualified', [$e->getId()]);
    }

    /** @return array<int, bool> le réglage `dm_reminders` par compte (actif sans profil) */
    private function dmSettings(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->em->getConnection()->fetchAllAssociative(
            'SELECT user_id, dm_reminders FROM member_profile WHERE user_id IN (:ids)',
            ['ids' => $userIds], ['ids' => ArrayParameterType::INTEGER],
        ) as $row) {
            $out[(int) $row['user_id']] = (bool) $row['dm_reminders'];
        }

        return $out;
    }

    private static function sql(\DateTimeImmutable $at): string
    {
        return $at->format('Y-m-d H:i:sP');
    }
}
