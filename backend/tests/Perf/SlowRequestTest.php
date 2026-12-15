<?php

namespace App\Tests\Perf;

use App\EventListener\SlowRequestListener;
use App\Perf\QueryTimer;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;

/** Le journal des appels lents (audit des lenteurs, docs/audits/performance-etape0.md). */
final class SlowRequestTest extends DatabaseTestCase
{
    public function testTheMiddlewareCountsQueriesAndTheirTime(): void
    {
        $timer = static::getContainer()->get(QueryTimer::class);
        $db = static::getContainer()->get(Connection::class);
        $timer->reset();

        $db->fetchOne('SELECT 1');
        $db->fetchOne('SELECT ?', [2]);
        $db->executeStatement('SELECT 3');

        $summary = $timer->summary();
        self::assertSame(3, $summary['sqlQueries']);
        self::assertGreaterThanOrEqual(0, $summary['sqlMs']);
    }

    public function testASlowCallIsLoggedWithItsRouteAndQueries(): void
    {
        $handler = new TestHandler();
        $timer = new QueryTimer();
        $timer->query(fn () => null);
        $listener = new SlowRequestListener($timer, new Logger('perf', [$handler]), 1000);

        $request = Request::create('/taverne/today?secret=1', 'GET', server: ['REQUEST_TIME_FLOAT' => microtime(true) - 1.5]);
        $request->attributes->set('_route', 'taverne_today');
        $listener->onTerminate(new TerminateEvent(static::$kernel, $request, new Response('', 200)));

        self::assertCount(1, $handler->getRecords());
        $context = $handler->getRecords()[0]->context;
        self::assertSame('/taverne/today', $context['path']);
        self::assertSame('taverne_today', $context['route']);
        self::assertSame(1, $context['sqlQueries']);
        self::assertGreaterThanOrEqual(1500, $context['ms']);
        self::assertStringNotContainsString('secret', json_encode($context));
    }

    public function testAFastCallIsNotLogged(): void
    {
        $handler = new TestHandler();
        $listener = new SlowRequestListener(new QueryTimer(), new Logger('perf', [$handler]), 1000);

        $request = Request::create('/notifications', server: ['REQUEST_TIME_FLOAT' => microtime(true)]);
        $listener->onTerminate(new TerminateEvent(static::$kernel, $request, new Response()));

        self::assertCount(0, $handler->getRecords());
    }
}
