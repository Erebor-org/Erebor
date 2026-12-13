<?php

namespace App\Repository\Member;

use App\Entity\Member\PlayedCharacterProfile;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PlayedCharacterProfile>
 */
class PlayedCharacterProfileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PlayedCharacterProfile::class);
    }
}
