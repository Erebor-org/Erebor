<?php

namespace App\Entraide;

use App\Entity\Entraide\HelpRequest;
use App\Entity\User;
use App\Entraide\EntraideVocabulary as V;
use App\Notification\DisplayNames;
use App\Notification\EntraideNotifier;
use App\Repository\Entraide\HelpRequestMemberRepository;
use App\Repository\Entraide\HelpRequestRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Les échéances de l'entraide (spec 09, § 3), lancées toutes les 5 minutes par
 * `app:entraide:echeances`. Idempotent : chaque étape note ce qu'elle a fait (statut,
 * reminded_at), un second passage ne refait rien.
 *
 * 1. Clôture : demande active dont l'échéance est passée → EXPIREE ; acceptés gardés ; invités
 *    et inscrits en attente retirés (motif CLOTURE), sans notification.
 * 2. Rappels : l'auteur et chaque accepté, au délai choisi avant l'heure prévue. La cloche
 *    toujours ; le message privé seulement avec Discord relié, sur le serveur, rappel actif.
 * 3. Purge : notifications de plus de 30 jours.
 *
 * L'heure vient de l'horloge Symfony (pilotable en test).
 */
final class EntraideDeadlines
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HelpRequestRepository $requests,
        private readonly HelpRequestMemberRepository $members,
        private readonly SiteNotifications $notify,
        private readonly EntraideNotifier $discord,
        private readonly DisplayNames $names,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array{expired: int, withdrawn: int, reminders: int, messages: int, purged: int} */
    public function run(): array
    {
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
        [$expired, $withdrawn] = $this->expire($now);
        [$reminders, $messages] = $this->remind($now);

        return ['expired' => $expired, 'withdrawn' => $withdrawn, 'reminders' => $reminders, 'messages' => $messages, 'purged' => $this->purge($now)];
    }

    /** @return array{int, int} demandes expirées, participations retirées */
    private function expire(\DateTimeImmutable $now): array
    {
        $ids = $this->em->getConnection()->fetchFirstColumn(
            'SELECT id FROM help_request WHERE status IN (:active) AND expires_at <= :now ORDER BY id',
            ['active' => V::ACTIVE_STATUSES, 'now' => $now->format('Y-m-d H:i:sP')],
            ['active' => ArrayParameterType::STRING],
        );
        $expired = 0;
        $withdrawn = 0;
        foreach ($ids as $id) {
            $this->em->wrapInTransaction(function () use ($id, $now, &$expired, &$withdrawn) {
                $request = $this->requests->lock([(int) $id])[(int) $id] ?? null;
                // Relu sous verrou : l'auteur a pu clore ou repousser la demande entre-temps.
                if ($request === null || !$request->isActive() || $request->getExpiresAt() > $now) {
                    return;
                }
                $request->close(null, V::STATUS_EXPIRED, $now);
                foreach ($this->members->findByRequest($request, [V::MEMBER_INVITED, V::MEMBER_PENDING]) as $participation) {
                    $participation->moveTo(V::MEMBER_WITHDRAWN, $now, V::WITHDRAWN_CLOSURE);
                    ++$withdrawn;
                }
                ++$expired;
            });
        }

        return [$expired, $withdrawn];
    }

    /** @return array{int, int} rappels de la cloche, messages privés envoyés */
    private function remind(\DateTimeImmutable $now): array
    {
        $maxDelay = max(V::REMINDER_MINUTES);
        $ids = $this->em->getConnection()->fetchFirstColumn(
            'SELECT id FROM help_request WHERE status IN (:active) AND when_mode = :dated AND starts_at > :now AND starts_at <= :until ORDER BY starts_at, id',
            [
                'active' => V::ACTIVE_STATUSES,
                'dated' => V::WHEN_DATE,
                'now' => $now->format('Y-m-d H:i:sP'),
                'until' => $now->modify(sprintf('+%d minutes', $maxDelay))->format('Y-m-d H:i:sP'),
            ],
            ['active' => ArrayParameterType::STRING],
        );
        $reminders = 0;
        $outbox = [];
        foreach ($ids as $id) {
            $this->em->wrapInTransaction(function () use ($id, $now, &$reminders, &$outbox) {
                $request = $this->requests->lock([(int) $id])[(int) $id] ?? null;
                if ($request === null || !$request->isActive() || $request->getStartsAt() === null || $request->getStartsAt() <= $now) {
                    return;
                }
                $accepted = $this->members->findByRequest($request, [V::MEMBER_ACCEPTED]);
                $recipients = [];
                if ($request->getAuthorRemindedAt() === null) {
                    $recipients[] = [$request->getAuthor(), fn () => $request->setAuthorRemindedAt($now)];
                }
                foreach ($accepted as $participation) {
                    if ($participation->getRemindedAt() === null) {
                        $recipients[] = [$participation->getUser(), fn () => $participation->setRemindedAt($now)];
                    }
                }
                $settings = $this->settings(array_map(fn (array $r) => $r[0]->getId(), $recipients));
                $group = null;
                foreach ($recipients as [$user, $markReminded]) {
                    [$enabled, $minutes] = $settings[$user->getId()] ?? [true, V::REMINDER_DEFAULT];
                    if ($request->getStartsAt()->modify(sprintf('-%d minutes', $minutes)) > $now) {
                        continue; // pas encore l'heure pour lui
                    }
                    $markReminded();
                    $this->notify->reminder($request, $user);
                    ++$reminders;
                    if ($enabled && $user->getDiscordId() !== null && $user->isDiscordInGuild() === true) {
                        $group ??= $this->group($request, $accepted);
                        $outbox[] = [$request, $user, $group];
                    }
                }
            });
        }
        // Après le commit : un message privé raté (n8n, Discord) ne relance rien, la cloche suffit.
        foreach ($outbox as [$request, $user, $group]) {
            $this->discord->remind($request, $user, $now, $group);
        }

        return [$reminders, count($outbox)];
    }

    private function purge(\DateTimeImmutable $now): int
    {
        return (int) $this->em->getConnection()->executeStatement(
            'DELETE FROM member_notification WHERE created_at < :limit',
            ['limit' => $now->modify(sprintf('-%d days', V::NOTIFICATION_RETENTION_DAYS))->format('Y-m-d H:i:sP')],
        );
    }

    /** @return array<int, array{bool, int}> réglage du rappel par compte (défaut : actif, 30 min) */
    private function settings(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $result = [];
        foreach ($this->em->getConnection()->fetchAllAssociative(
            'SELECT user_id, dm_reminders, dm_reminder_minutes FROM member_profile WHERE user_id IN (:ids)',
            ['ids' => $userIds], ['ids' => ArrayParameterType::INTEGER],
        ) as $row) {
            $result[(int) $row['user_id']] = [(bool) $row['dm_reminders'], (int) $row['dm_reminder_minutes']];
        }

        return $result;
    }

    /** @return list<string> l'auteur puis les acceptés */
    private function group(HelpRequest $request, array $accepted): array
    {
        return [
            $this->names->of($request->getAuthor()),
            ...array_map(fn ($p) => $this->names->of($p->getUser()), $accepted),
        ];
    }
}
