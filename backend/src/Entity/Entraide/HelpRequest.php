<?php

namespace App\Entity\Entraide;

use App\Entity\Characters;
use App\Entity\Mule;
use App\Entity\Referential\DofusAchievement;
use App\Entity\Referential\DofusDungeon;
use App\Entity\Referential\DofusJob;
use App\Entity\User;
use App\Entraide\EntraideVocabulary as V;
use App\Repository\Entraide\HelpRequestRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une demande d'entraide (spec 09, § 2) : un objectif (donjon, métier, quête, autre activité),
 * un moment (date ou « dès que possible ») et des places à pourvoir sans compter l'auteur.
 *
 * Le personnage de l'auteur est son principal ou une de ses mules (au plus un des deux, CHECK
 * en base). Les règles vivent dans App\Entraide\HelpRequestService : l'entité ne fait que garder
 * l'état. Dates en timestamptz (UTC en base, heure de Paris à l'affichage).
 */
#[ORM\Entity(repositoryClass: HelpRequestRepository::class)]
#[ORM\Table(name: 'help_request')]
#[ORM\Index(name: 'idx_help_request_status_starts', columns: ['status', 'starts_at'])]
#[ORM\Index(name: 'idx_help_request_status_expires', columns: ['status', 'expires_at'])]
#[ORM\Index(name: 'idx_help_request_type_dungeon', columns: ['type', 'dungeon_id'])]
#[ORM\Index(name: 'idx_help_request_type_job', columns: ['type', 'job_id'])]
#[ORM\Index(name: 'idx_help_request_author', columns: ['author_id'])]
class HelpRequest
{
    public const DESCRIPTION_MAX = 300;
    public const OBJECTIVE_MAX = 80;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'author_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $author;

    #[ORM\ManyToOne(targetEntity: Characters::class)]
    #[ORM\JoinColumn(name: 'author_character_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Characters $authorCharacter = null;

    #[ORM\ManyToOne(targetEntity: Mule::class)]
    #[ORM\JoinColumn(name: 'author_mule_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Mule $authorMule = null;

    #[ORM\Column(type: 'string', length: 10)]
    private string $type;

    #[ORM\ManyToOne(targetEntity: DofusDungeon::class)]
    #[ORM\JoinColumn(name: 'dungeon_id', referencedColumnName: 'id', nullable: true)]
    private ?DofusDungeon $dungeon = null;

    #[ORM\ManyToOne(targetEntity: DofusJob::class)]
    #[ORM\JoinColumn(name: 'job_id', referencedColumnName: 'id', nullable: true)]
    private ?DofusJob $job = null;

    /** 0 = peu importe, sinon 1 à 200. */
    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $jobMinLevel = null;

    #[ORM\Column(type: 'string', length: 12, nullable: true)]
    private ?string $activity = null;

    #[ORM\Column(type: 'string', length: self::OBJECTIVE_MAX, nullable: true)]
    private ?string $objective = null;

    /** Places à pourvoir sans l'auteur : 1 à 7 (un groupe compte 8 personnages). */
    #[ORM\Column(type: 'smallint')]
    private int $slots;

    /** 0 = aucun. */
    #[ORM\Column(type: 'smallint')]
    private int $minLevel = 0;

    #[ORM\Column(type: 'string', length: 8)]
    private string $acceptance;

    #[ORM\Column(type: 'string', length: 4)]
    private string $whenMode;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $startsAt = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(type: 'boolean')]
    private bool $voice = false;

    #[ORM\Column(type: 'string', length: self::DESCRIPTION_MAX, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'string', length: 8)]
    private string $status = V::STATUS_OPEN;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'closed_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $closedBy = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $discordPostedAt = null;

    /** Rappel envoyé à l'auteur (ceux des inscrits sont sur HelpRequestMember). */
    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $authorRemindedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, DofusAchievement> */
    #[ORM\ManyToMany(targetEntity: DofusAchievement::class)]
    #[ORM\JoinTable(name: 'help_request_achievement')]
    #[ORM\JoinColumn(name: 'request_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'achievement_id', referencedColumnName: 'id')]
    private Collection $achievements;

    /** @var Collection<int, HelpRequestTag> */
    #[ORM\OneToMany(mappedBy: 'request', targetEntity: HelpRequestTag::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $tags;

    public function __construct(User $author, string $type, \DateTimeImmutable $now)
    {
        $this->author = $author;
        $this->type = $type;
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->expiresAt = $now;
        $this->achievements = new ArrayCollection();
        $this->tags = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getAuthor(): User { return $this->author; }
    public function isAuthor(User $user): bool { return $this->author->getId() === $user->getId(); }

    public function getAuthorCharacter(): ?Characters { return $this->authorCharacter; }
    public function getAuthorMule(): ?Mule { return $this->authorMule; }
    public function setAuthorPlayed(Characters|Mule|null $played): self
    {
        $this->authorCharacter = $played instanceof Characters ? $played : null;
        $this->authorMule = $played instanceof Mule ? $played : null;

        return $this;
    }

    public function getType(): string { return $this->type; }

    public function getDungeon(): ?DofusDungeon { return $this->dungeon; }
    public function setDungeon(?DofusDungeon $dungeon): self { $this->dungeon = $dungeon; return $this; }

    public function getJob(): ?DofusJob { return $this->job; }
    public function setJob(?DofusJob $job): self { $this->job = $job; return $this; }

    public function getJobMinLevel(): ?int { return $this->jobMinLevel; }
    public function setJobMinLevel(?int $level): self { $this->jobMinLevel = $level; return $this; }

    public function getActivity(): ?string { return $this->activity; }
    public function setActivity(?string $activity): self { $this->activity = $activity; return $this; }

    public function getObjective(): ?string { return $this->objective; }
    public function setObjective(?string $objective): self { $this->objective = $objective; return $this; }

    public function getSlots(): int { return $this->slots; }
    public function setSlots(int $slots): self { $this->slots = $slots; return $this; }

    public function getMinLevel(): int { return $this->minLevel; }
    public function setMinLevel(int $level): self { $this->minLevel = $level; return $this; }

    public function getAcceptance(): string { return $this->acceptance; }
    public function setAcceptance(string $acceptance): self { $this->acceptance = $acceptance; return $this; }
    public function isAutoAcceptance(): bool { return $this->acceptance === V::ACCEPTANCE_AUTO; }

    public function getWhenMode(): string { return $this->whenMode; }
    public function isDated(): bool { return $this->whenMode === V::WHEN_DATE; }
    public function getStartsAt(): ?\DateTimeImmutable { return $this->startsAt; }

    /**
     * Le moment et l'échéance qui en découle : 4 h après l'heure prévue, ou 7 jours après la
     * création pour « dès que possible » (spec § 0).
     */
    public function schedule(string $whenMode, ?\DateTimeImmutable $startsAt): self
    {
        $this->whenMode = $whenMode;
        $this->startsAt = $whenMode === V::WHEN_DATE ? $startsAt : null;
        $this->expiresAt = $this->startsAt !== null
            ? $this->startsAt->modify(sprintf('+%d hours', V::DATED_EXPIRY_HOURS))
            : $this->createdAt->modify(sprintf('+%d days', V::ASAP_EXPIRY_DAYS));

        return $this;
    }

    public function getExpiresAt(): \DateTimeImmutable { return $this->expiresAt; }

    public function hasVoice(): bool { return $this->voice; }
    public function setVoice(bool $voice): self { $this->voice = $voice; return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): self { $this->description = $description; return $this; }

    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
    /** Ouverte ou complète : la demande vit encore. */
    public function isActive(): bool { return in_array($this->status, V::ACTIVE_STATUSES, true); }

    public function getClosedBy(): ?User { return $this->closedBy; }
    public function getClosedAt(): ?\DateTimeImmutable { return $this->closedAt; }
    public function close(?User $by, string $status, \DateTimeImmutable $at): self
    {
        $this->status = $status;
        $this->closedBy = $by;
        $this->closedAt = $at;

        return $this;
    }

    public function getDiscordPostedAt(): ?\DateTimeImmutable { return $this->discordPostedAt; }
    public function setDiscordPostedAt(?\DateTimeImmutable $at): self { $this->discordPostedAt = $at; return $this; }

    public function getAuthorRemindedAt(): ?\DateTimeImmutable { return $this->authorRemindedAt; }
    public function setAuthorRemindedAt(?\DateTimeImmutable $at): self { $this->authorRemindedAt = $at; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
    public function touch(\DateTimeImmutable $at): self { $this->updatedAt = $at; return $this; }

    /** @return Collection<int, DofusAchievement> */
    public function getAchievements(): Collection { return $this->achievements; }
    public function addAchievement(DofusAchievement $achievement): self
    {
        if (!$this->achievements->contains($achievement)) {
            $this->achievements->add($achievement);
        }

        return $this;
    }

    /** @return string[] */
    public function getTagCodes(): array
    {
        return array_values(array_map(fn (HelpRequestTag $t) => $t->getCode(), $this->tags->toArray()));
    }

    /** @param string[] $codes */
    public function replaceTags(array $codes): self
    {
        foreach ($this->tags->toArray() as $tag) {
            if (!in_array($tag->getCode(), $codes, true)) {
                $this->tags->removeElement($tag);
            }
        }
        $current = $this->getTagCodes();
        foreach ($codes as $code) {
            if (!in_array($code, $current, true)) {
                $this->tags->add(new HelpRequestTag($this, $code));
            }
        }

        return $this;
    }
}
