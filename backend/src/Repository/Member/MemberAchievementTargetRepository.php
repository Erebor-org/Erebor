<?php

namespace App\Repository\Member;

use App\Entity\Member\MemberAchievementTarget;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MemberAchievementTarget>
 */
class MemberAchievementTargetRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MemberAchievementTarget::class);
    }
}
