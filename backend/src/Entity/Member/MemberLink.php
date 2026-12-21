<?php

namespace App\Entity\Member;

use App\Entity\User;
use App\Repository\Member\MemberLinkRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un lien de « Ma bibliothèque » (lot 08.1, spec 08.1 § 1) : vers Dofusbook, DofusCollection,
 * Barbofus, DofusDB ou un autre site. Rattaché au compte, pas à un personnage (décision du
 * 21 décembre 2026) : un compte sans personnage relié peut aussi en avoir. Au plus 6 par compte.
 *
 * `site` est déduit du lien par le serveur (LinkSites), jamais saisi. CHECK en base sur SITES.
 */
#[ORM\Entity(repositoryClass: MemberLinkRepository::class)]
#[ORM\Table(name: 'member_link')]
#[ORM\Index(name: 'idx_member_link_user', columns: ['user_id'])]
class MemberLink
{
    public const SITE_DOFUSBOOK = 'DOFUSBOOK';
    public const SITE_DOFUSCOLLECTION = 'DOFUSCOLLECTION';
    public const SITE_BARBOFUS = 'BARBOFUS';
    public const SITE_DOFUSDB = 'DOFUSDB';
    public const SITE_AUTRE = 'AUTRE';
    public const SITES = [self::SITE_DOFUSBOOK, self::SITE_DOFUSCOLLECTION, self::SITE_BARBOFUS, self::SITE_DOFUSDB, self::SITE_AUTRE];

    public const MAX_PER_ACCOUNT = 6;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'string', length: 16)]
    private string $site;

    #[ORM\Column(type: 'string', length: 60)]
    private string $label;

    #[ORM\Column(type: 'string', length: 255)]
    private string $url;

    #[ORM\Column(type: 'smallint')]
    private int $position = 0;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, string $site, string $label, string $url, int $position)
    {
        $this->user = $user;
        $this->site = $site;
        $this->label = $label;
        $this->url = $url;
        $this->position = $position;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getSite(): string { return $this->site; }
    public function getLabel(): string { return $this->label; }
    public function getUrl(): string { return $this->url; }
    public function getPosition(): int { return $this->position; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    /** Même lien, nouvelle place ou nouveau nom : la ligne est gardée (sa date de création aussi). */
    public function update(string $site, string $label, string $url, int $position): self
    {
        $this->site = $site;
        $this->label = $label;
        $this->url = $url;
        $this->position = $position;

        return $this;
    }
}
