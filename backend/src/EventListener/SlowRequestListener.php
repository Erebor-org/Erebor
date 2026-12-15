<?php

namespace App\EventListener;

use App\Perf\QueryTimer;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Journal des appels lents (audit des lenteurs, docs/audits/performance-etape0.md) : au-delà de
 * `app.perf.slow_ms`, une ligne JSON sur la sortie d'erreur du conteneur (canal `perf`, visible dans
 * les journaux du pod) avec la route, la durée, le nombre de requêtes SQL et le temps passé en base.
 * Ni paramètres ni corps de requête : seulement le chemin.
 */
final class SlowRequestListener
{
    public function __construct(
        private readonly QueryTimer $timer,
        #[Autowire(service: 'monolog.logger.perf')] private readonly LoggerInterface $logger,
        #[Autowire('%app.perf.slow_ms%')] private readonly int $slowMs,
    ) {
    }

    /** Avant tout le reste : la mesure SQL repart de zéro à chaque requête principale. */
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 4096)]
    public function onRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->timer->reset();
        }
    }

    #[AsEventListener(event: KernelEvents::TERMINATE, priority: 4096)]
    public function onTerminate(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $start = (float) $request->server->get('REQUEST_TIME_FLOAT', microtime(true));
        $ms = (int) round((microtime(true) - $start) * 1000);
        if ($ms < $this->slowMs) {
            return;
        }

        $this->logger->warning('Appel lent : {method} {path} en {ms} ms', [
            'method' => $request->getMethod(),
            'path' => $request->getPathInfo(),
            'route' => $request->attributes->get('_route'),
            'status' => $event->getResponse()->getStatusCode(),
            'ms' => $ms,
            'memoryMb' => (int) round(memory_get_peak_usage(true) / 1048576),
        ] + $this->timer->summary());
    }
}
