<?php

namespace App\Entity\Member;

use App\Entity\Referential\DofusAchievement;
use App\Entity\User;
use App\Repository\Member\MemberAchievementTargetRepository;
use Doctrine\ORM\Mapping as ORM;

/** Un succès de donjon que le membre vise. N'exige aucun état sur son donjon. */
#[ORM\Entity(repositoryClass: MemberAchievementTargetRepository::class)]
#[ORM\Table(name: 'member_achievement_target')]
#[ORM\Index(name: 'idx_member_achievement_target_achievement', columns: ['achievement_id'])]
class MemberAchievementTarget
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: DofusAchievement::class)]
    #[ORM\JoinColumn(name: 'achievement_id', referencedColumnName: 'id')]
    private DofusAchievement $achievement;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, DofusAchievement $achievement)
    {
        $this->user = $user;
        $this->achievement = $achievement;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getUser(): User { return $this->user; }
    public function getAchievement(): DofusAchievement { return $this->achievement; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
