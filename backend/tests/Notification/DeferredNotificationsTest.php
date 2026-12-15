<?php

namespace App\Tests\Notification;

use App\Service\NotificationService;
use App\Tests\Support\HttpRecorder;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Les webhooks partent après la réponse pendant un appel HTTP, tout de suite ailleurs (audit des
 * lenteurs, docs/audits/performance-etape0.md).
 */
final class DeferredNotificationsTest extends KernelTestCase
{
    private NotificationService $notifications;
    private RequestStack $requests;

    protected function setUp(): void
    {
        self::bootKernel();
        HttpRecorder::reset();
        $this->notifications = static::getContainer()->get(NotificationService::class);
        $this->requests = static::getContainer()->get(RequestStack::class);
    }

    private function message(string $title): array
    {
        return ['event' => 'test', 'embeds' => [['title' => $title]]];
    }

    public function testOutsideARequestTheMessageLeavesAtOnce(): void
    {
        $this->notifications->notify('site_web', $this->message('commande'));

        self::assertCount(1, HttpRecorder::sentTo('/site_web'));
    }

    public function testDuringARequestMessagesWaitForTheEndOfTheResponse(): void
    {
        $this->requests->push(Request::create('/help-requests', 'POST'));
        $this->notifications->notify('entraide', $this->message('une'));
        $this->notifications->notify('site_web', $this->message('deux'));

        self::assertSame([], HttpRecorder::$requests);

        $this->requests->pop();
        $this->notifications->flush();

        self::assertSame('une', HttpRecorder::sentTo('/entraide')[0]['embeds'][0]['title']);
        self::assertSame('deux', HttpRecorder::sentTo('/site_web')[0]['embeds'][0]['title']);

        $this->notifications->flush();
        self::assertCount(2, HttpRecorder::$requests, 'Un message ne part qu\'une fois.');
    }

    public function testAFailingWebhookDoesNotStopTheOthers(): void
    {
        HttpRecorder::$status = 500;
        $this->requests->push(Request::create('/'));
        $this->notifications->notify('entraide', $this->message('une'));
        $this->notifications->notify('taverne', $this->message('deux'));
        $this->requests->pop();

        $this->notifications->flush();

        self::assertCount(2, HttpRecorder::$requests);
    }
}
