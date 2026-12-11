<?php

namespace App\Repository;

use App\Entity\DiscordAuthTicket;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DiscordAuthTicket>
 */
class DiscordAuthTicketRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DiscordAuthTicket::class);
    }

    public function purgeExpired(\DateTimeImmutable $now): int
    {
        return $this->getEntityManager()->getConnection()->executeStatement(
            'DELETE FROM discord_auth_ticket WHERE expires_at <= :now',
            ['now' => $now->format('Y-m-d H:i:s')]
        );
    }
}
