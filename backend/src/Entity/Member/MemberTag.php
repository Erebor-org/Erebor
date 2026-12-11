<?php

namespace App\Entity\Member;

use App\Entity\User;
use App\Repository\Member\MemberTagRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une puce du profil : envie (INTEREST), rôle en groupe (GROUP_ROLE), langue (LANGUAGE),
 * « je peux aider pour » (HELP_OFFER) ou « j'ai besoin d'aide pour » (HELP_NEED).
 * Les codes et leurs libellés sont dans HelpVocabulary ; le serveur refuse un code inconnu.
 */
#[ORM\Entity(repositoryClass: MemberTagRepository::class)]
#[ORM\Table(name: 'member_tag')]
#[ORM\Index(name: 'idx_member_tag_kind_code', columns: ['kind', 'code'])]
class MemberTag
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 16)]
    private string $kind;

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 16)]
    private string $code;

    public function __construct(User $user, string $kind, string $code)
    {
        $this->user = $user;
        $this->kind = $kind;
        $this->code = $code;
    }

    public function getUser(): User { return $this->user; }
    public function getKind(): string { return $this->kind; }
    public function getCode(): string { return $this->code; }
}
