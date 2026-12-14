<?php

namespace App\EventListener;

use App\Taverne\Reward\RewardAnnouncer;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Annonce les récompenses rares d'une requête (fin de partie, course libre…) une fois la réponse
 * partie : le joueur n'attend ni la cloche ni Discord (RewardAnnouncer).
 */
#[AsEventListener(event: KernelEvents::TERMINATE)]
final class TaverneRewardsListener
{
    public function __construct(private readonly RewardAnnouncer $announcer)
    {
    }

    public function __invoke(TerminateEvent $event): void
    {
        $this->announcer->flush();
    }
}
