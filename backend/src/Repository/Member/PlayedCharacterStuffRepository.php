<?php

namespace App\Repository\Member;

use App\Entity\Member\PlayedCharacterStuff;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PlayedCharacterStuff>
 */
class PlayedCharacterStuffRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PlayedCharacterStuff::class);
    }
}
