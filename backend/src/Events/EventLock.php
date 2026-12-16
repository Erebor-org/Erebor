<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Le verrou d'un événement (spec 12 ; comme l'entraide) : inscription, désistement, vote et tirage
 * verrouillent la ligne de l'événement (SELECT … FOR UPDATE) dans une transaction, pour que deux
 * clics simultanés ne dépassent ni les places ni le plafond de votes.
 */
final class EventLock
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @template T
     * @param callable(CommunityEvent): T $work
     * @return T
     */
    public function run(CommunityEvent $event, callable $work): mixed
    {
        // Pas de wrapInTransaction : il ferme l'EntityManager à la moindre exception, et un refus
        // (EventError) est un cas normal ici.
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $locked = $this->em->find(CommunityEvent::class, $event->getId());
            if ($locked === null) {
                throw EventError::notFound();
            }
            // refresh et non find(…, lock) : relit la ligne verrouillée, même déjà chargée.
            $this->em->refresh($locked, LockMode::PESSIMISTIC_WRITE);
            $result = $work($locked);
            $this->em->flush();
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }
}
