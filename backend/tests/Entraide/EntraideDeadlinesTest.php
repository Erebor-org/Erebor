<?php

namespace App\Tests\Entraide;

use App\Entity\Member\MemberProfile;
use App\Entity\User;
use App\Entraide\EntraideDeadlines;
use App\Notification\DiscordPublisher;
use App\Tests\Support\HttpRecorder;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `app:entraide:echeances` (spec 09, § 3 et § 9) avec l'horloge pilotable : expiration,
 * rappels au délai de chacun et une seule fois, message privé seulement aux membres reliés,
 * présents sur le serveur et qui l'ont gardé actif, purge des notifications.
 */
class EntraideDeadlinesTest extends EntraideTestCase
{
    private const AUTHOR_DISCORD = '412345678901234567';
    private const BOB_DISCORD = '498765432109876543';

    private EntraideDeadlines $deadlines;
    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        HttpRecorder::reset();
        $this->deadlines = static::getContainer()->get(EntraideDeadlines::class);
        $this->author = $this->member('Siisko')->setDiscordId(self::AUTHOR_DISCORD)->setDiscordInGuild(true);
        $this->em->flush();
    }

    private function runAt(string $utc): array
    {
        $this->moveClockTo($utc);

        return $this->deadlines->run();
    }

    private function moveClockTo(string $utc): void
    {
        static::mockTime($utc . ' UTC');
    }

    private function settings(User $user, bool $enabled, int $minutes): void
    {
        $profile = new MemberProfile($user);
        $profile->setDmReminders($enabled, $minutes);
        $this->em->persist($profile);
        $this->em->flush();
    }

    private function dms(): array
    {
        return HttpRecorder::sentTo('/webhook/entraide_dm');
    }

    public function testRequestsExpireAtTheirDeadlineWithoutNotifications(): void
    {
        $dated = $this->datedRequest($this->author, '2026-12-14 12:00', ['acceptance' => 'MANUELLE']); // 11 h UTC, échéance 15 h UTC
        $asap = $this->dungeonRequest($this->author);                                                 // échéance le 21 à 10 h UTC
        [$bob, $carol, $dave] = [$this->member('Bob'), $this->member('Carol'), $this->member('Dave')];
        $this->service->join($dated->getId(), $bob, []);
        $this->service->decide($dated->getId(), $this->author, $bob->getId(), 'accept');
        $this->service->join($dated->getId(), $carol, []);
        $this->service->invite($dated->getId(), $this->author, $dave->getId(), null);
        $notifications = count($this->notifications());

        $this->assertSame(0, $this->runAt('2026-12-14 14:59')['expired']);
        $report = $this->runAt('2026-12-14 15:00');
        $this->assertSame(1, $report['expired']);
        $this->assertSame(2, $report['withdrawn']);
        $this->assertSame('EXPIREE', $this->reload($dated)->getStatus());
        $this->assertNull($dated->getClosedBy());
        $this->assertSame('OUVERTE', $this->reload($asap)->getStatus());
        $this->assertEquals([
            $bob->getId() => 'ACCEPTE/-',
            $carol->getId() => 'RETIRE/CLOTURE',
            $dave->getId() => 'RETIRE/CLOTURE',
        ], $this->em->getConnection()->fetchAllKeyValue(
            "SELECT user_id, status || '/' || COALESCE(withdrawn_reason, '-') FROM help_request_member WHERE request_id = :r",
            ['r' => $dated->getId()],
        ));
        $this->assertSame($notifications, count($this->notifications()), 'Aucune notification à l\'expiration.');

        $this->assertSame(0, $this->runAt('2026-12-21 09:59')['expired']);
        $this->assertSame(1, $this->runAt('2026-12-21 10:00')['expired']);
        $this->assertSame('EXPIREE', $this->reload($asap)->getStatus());
        $this->assertSame(0, $this->runAt('2026-12-21 10:05')['expired'], 'Idempotent.');
    }

    public function testRemindersFollowEachMembersDelayOnce(): void
    {
        $bob = $this->member('Bob')->setDiscordId(self::BOB_DISCORD)->setDiscordInGuild(true);
        $carol = $this->member('Carol')->setDiscordId('400000000000000001')->setDiscordInGuild(true);
        $dave = $this->member('Dave');
        $eve = $this->member('Eve')->setDiscordId('400000000000000002')->setDiscordInGuild(false);
        $this->em->flush();
        $this->settings($bob, true, 60);
        $this->settings($carol, false, 15);
        $request = $this->datedRequest($this->author, '2026-12-14 21:00', ['slots' => 5]); // 20 h UTC
        foreach ([$bob, $carol, $dave, $eve] as $member) {
            $this->service->join($request->getId(), $member, []);
        }

        $this->assertSame(0, $this->runAt('2026-12-14 18:59')['reminders']);

        $this->assertSame(['reminders' => 1, 'messages' => 1], array_intersect_key($this->runAt('2026-12-14 19:00'), ['reminders' => 0, 'messages' => 0]));
        $this->assertSame([self::BOB_DISCORD], array_column($this->dms(), 'discordId'));
        $dm = $this->dms()[0];
        $this->assertSame('help_request_reminder', $dm['event']);
        $this->assertSame('⏰ Œil de Vortex, dans 1 heure', $dm['embeds'][0]['title']);
        $this->assertStringStartsWith('Lundi 14 déc. · 21 h · demande de Siisko', $dm['embeds'][0]['description']);
        $this->assertStringContainsString('[Voir la demande sur erebor-dofus.fr](https://erebor-dofus.fr/entraide/demandes/' . $request->getId() . ')', $dm['embeds'][0]['description']);
        $this->assertSame(['name' => 'Groupe', 'value' => "Siisko\nBob\nCarol\nDave\nEve", 'inline' => false], $dm['embeds'][0]['fields'][0]);
        $this->assertSame(DiscordPublisher::BLUE, $dm['embeds'][0]['color']);
        $this->assertSame(['url' => 'https://erebor-dofus.fr/img/donjons/3000.png'], $dm['embeds'][0]['thumbnail']);

        $this->assertSame(0, $this->runAt('2026-12-14 19:20')['reminders']);
        // 30 min avant : l'auteur (message privé), Dave (pas de Discord), Eve (hors du serveur).
        $report = $this->runAt('2026-12-14 19:32');
        $this->assertSame([3, 1], [$report['reminders'], $report['messages']]);
        $this->assertSame([self::BOB_DISCORD, self::AUTHOR_DISCORD], array_column($this->dms(), 'discordId'));
        $this->assertSame('⏰ Œil de Vortex, dans 28 minutes', $this->dms()[1]['embeds'][0]['title']);
        $this->assertStringStartsWith('Lundi 14 déc. · 21 h · ta demande', $this->dms()[1]['embeds'][0]['description']);

        // 15 min avant : Carol, cloche seulement (rappel privé désactivé).
        $this->assertSame([1, 0], array_values(array_intersect_key($this->runAt('2026-12-14 19:45'), ['reminders' => 0, 'messages' => 0])));
        $this->assertSame(0, $this->runAt('2026-12-14 19:50')['reminders'], 'Une seule fois.');
        $this->assertCount(2, $this->dms());

        foreach ([$this->author, $bob, $carol, $dave, $eve] as $user) {
            $this->assertSame(['Rappel : « Œil de Vortex » à 21 h'], array_column(array_filter($this->notifications($user), fn ($n) => $n['type'] === 'REMINDER'), 'text'), $user->getUsername());
        }
        $this->assertCount(1, HttpRecorder::sentTo('/webhook/entraide'), 'Le salon ne reçoit que l\'annonce de création.');
        $this->assertSame(0, $this->runAt('2026-12-14 20:00')['reminders'], 'Rien à l\'heure prévue ni après.');
    }

    public function testMovingTheRequestRemindsAgain(): void
    {
        $request = $this->datedRequest($this->author, '2026-12-14 21:00');
        $this->assertSame(1, $this->runAt('2026-12-14 19:30')['reminders']);

        $this->service->update($request->getId(), $this->author, ['when' => 'DATE', 'startsAt' => '2026-12-14 22:00']);
        $this->assertNull($this->reload($request)->getAuthorRemindedAt());
        $this->assertSame(0, $this->runAt('2026-12-14 20:25')['reminders']);
        $this->assertSame(1, $this->runAt('2026-12-14 20:30')['reminders']);
        $this->assertCount(2, $this->dms());
    }

    public function testOldNotificationsArePurged(): void
    {
        $db = $this->em->getConnection();
        foreach (['2026-11-13 09:59:00+00', '2026-11-14 10:00:00+00'] as $createdAt) {
            $db->insert('member_notification', ['user_id' => $this->author->getId(), 'type' => 'JOIN', 'payload' => '{"text":"x"}', 'link' => '/entraide', 'created_at' => $createdAt]);
        }

        $this->assertSame(1, $this->runAt('2026-12-14 10:00')['purged']);
        $this->assertSame(['2026-11-14 10:00:00+00'], $db->fetchFirstColumn('SELECT created_at FROM member_notification'));
        $this->assertSame(0, $this->runAt('2026-12-14 09:59')['purged'], 'Idempotent.');
    }

    public function testTheCommandReportsWhatItDid(): void
    {
        $this->datedRequest($this->author, '2026-12-14 12:00');
        $this->moveClockTo('2026-12-14 15:00');

        $tester = new CommandTester((new Application(static::$kernel))->find('app:entraide:echeances'));
        $this->assertSame(0, $tester->execute([]));
        $this->assertStringContainsString('Demandes expirées : 1', $tester->getDisplay());
        $tester->execute([]);
        $this->assertStringContainsString('Demandes expirées : 0', $tester->getDisplay());
    }
}
