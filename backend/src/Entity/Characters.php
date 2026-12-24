<?php

namespace App\Entity;

use App\Repository\CharactersRepository;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;


#[ORM\Entity(repositoryClass: CharactersRepository::class)]
// Lot 16 : la table porte aussi les personnages des amis et des voyageurs. `characters` est la vue
// limitée à la guilde (App\Doctrine\GuildSchema), et le filtre App\Doctrine\GuildFilter fait de même
// ici : hors de App\Member\AllCharacters, on ne lit que la guilde.
#[ORM\Table(name: "all_characters")]
#[ORM\Index(name: "idx_characters_recruited_at", columns: ["recruited_at"])]
#[ORM\Index(name: "idx_characters_archived_at", columns: ["archived_at"])]
class Characters
{
    public const CIRCLE_GUILD = 'GUILDE';
    public const CIRCLE_OUTSIDE = 'EXTERIEUR';

    /** Erebor joue sur Tylezia. */
    public const SERVER_TYLEZIA = 'TYLEZIA';
    public const SERVER_OTHER = 'AUTRE';

    /** Classes jouables (clés utilisées par le front, en minuscules). */
    public const CLASSES = [
        'iop', 'cra', 'eniripsa', 'sram', 'xelor', 'ecaflip', 'enutrof', 'sadida', 'osamodas', 'feca',
        'sacrieur', 'pandawa', 'roublard', 'zobal', 'steamer', 'eliotrope', 'huppermage', 'ouginak', 'forgelance',
        'bellaphone',
    ];

    /** L'id de chaque classe dans le jeu (breed dofusdb) : clé des images du pack (lot 10). */
    public const BREEDS = [
        'feca' => 1, 'osamodas' => 2, 'enutrof' => 3, 'sram' => 4, 'xelor' => 5, 'ecaflip' => 6, 'eniripsa' => 7,
        'iop' => 8, 'cra' => 9, 'sadida' => 10, 'sacrieur' => 11, 'pandawa' => 12, 'roublard' => 13, 'zobal' => 14,
        'steamer' => 15, 'eliotrope' => 16, 'huppermage' => 17, 'ouginak' => 18, 'forgelance' => 20, 'bellaphone' => 21,
    ];

    /** Le sexe affiché d'un personnage (choisi, sinon stable d'après l'id : impair homme, pair femme). */
    public static function displaySexOf(?int $sex, int $id): int
    {
        return $sex ?? ($id % 2 === 1 ? 0 : 1);
    }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $userId = null;

    #[ORM\Column(type: 'string', length: 255)]
    private string $pseudo;

    /** Facultatif pour un extérieur ; toujours présent pour un membre (contrainte en base). */
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $ankamaPseudo = null;

    #[ORM\Column(type: 'string', length: 16, options: ['default' => self::CIRCLE_GUILD])]
    private string $circle = self::CIRCLE_GUILD;

    #[ORM\Column(type: 'string', length: 16, nullable: true)]
    private ?string $server = self::SERVER_TYLEZIA;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $seeksGuild = false;

    /** L'instant du recrutement d'un voyageur : la Renommée d'avant ne compte pas pour la guilde. */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $joinedGuildAt = null;

    #[ORM\Column(type: 'string', length: 255)]
    private string $class;

    /** Sexe du personnage dans le jeu : 0 homme, 1 femme, nul tant que le membre n'a pas choisi. */
    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $sex = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isArchived = false;

    #[ORM\OneToMany(mappedBy: 'mainCharacter', targetEntity: Mule::class, cascade: ['persist', 'remove'])]
    private $mules;

    public function __construct()
    {
        $this->mules = new ArrayCollection();
    }

    /** Le personnage d'un ami ou d'un voyageur : ni rang, ni enrôleur, ni date de recrutement. */
    public static function outsider(string $pseudo, string $class, string $server = self::SERVER_TYLEZIA): self
    {
        if (!in_array($server, [self::SERVER_TYLEZIA, self::SERVER_OTHER], true)) {
            throw new \InvalidArgumentException(sprintf('Serveur inconnu : %s.', $server));
        }
        $character = new self();
        $character->circle = self::CIRCLE_OUTSIDE;
        $character->server = $server;

        return $character->setPseudo($pseudo)->setClass($class);
    }

    /** Recruter : la même ligne entre dans la guilde. Il n'y a pas de chemin inverse (on archive). */
    public function joinGuild(Ranks $rank, \DateTimeInterface $recruitedAt, string $ankamaPseudo, ?self $recruiter): self
    {
        if ($this->isInGuild()) {
            throw new \LogicException('Ce personnage est déjà dans la guilde.');
        }
        $this->circle = self::CIRCLE_GUILD;
        $this->server = self::SERVER_TYLEZIA;
        $this->seeksGuild = false;
        $this->joinedGuildAt = new \DateTimeImmutable();

        return $this->setRank($rank)->setRecruitedAt($recruitedAt)->setAnkamaPseudo($ankamaPseudo)->setRecruiter($recruiter);
    }

    /** Changement de principal : le nouveau reprend l'entrée en guilde de l'ancien. */
    public function takeArrivalFrom(self $previous): self
    {
        $this->joinedGuildAt = $previous->joinedGuildAt;

        return $this;
    }

    public function isInGuild(): bool { return $this->circle === self::CIRCLE_GUILD; }
    public function getCircle(): string { return $this->circle; }
    public function getServer(): ?string { return $this->server; }
    public function getJoinedGuildAt(): ?\DateTimeImmutable { return $this->joinedGuildAt; }
    public function isSeekingGuild(): bool { return $this->seeksGuild; }

    public function moveToServer(string $server): self
    {
        if ($this->isInGuild() || !in_array($server, [self::SERVER_TYLEZIA, self::SERVER_OTHER], true)) {
            throw new \LogicException('Seul un extérieur change de serveur.');
        }
        $this->server = $server;

        return $this;
    }

    public function setSeeksGuild(bool $seeksGuild): self
    {
        if ($seeksGuild && ($this->isInGuild() || $this->server !== self::SERVER_TYLEZIA)) {
            throw new \LogicException('Seul un extérieur de Tylezia peut chercher une guilde.');
        }
        $this->seeksGuild = $seeksGuild;

        return $this;
    }

    // Getter and Setter for mules

    public function getMules(): Collection
    {
        return $this->mules;
    }

    public function addMule(Mule $mule): self
    {
        if (!$this->mules->contains($mule)) {
            $this->mules[] = $mule;
            $mule->setMainCharacter($this);
        }

        return $this;
    }

    public function removeMule(Mule $mule): self
    {
        if ($this->mules->removeElement($mule)) {
            // Set the owning side to null (unless already changed)
            if ($mule->getMainCharacter() === $this) {
                $mule->setMainCharacter(null);
            }
        }

        return $this;
    }

    // Getters

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function getPseudo(): string
    {
        return $this->pseudo;
    }

    public function getAnkamaPseudo(): ?string
    {
        return $this->ankamaPseudo;
    }

    public function getClass(): string
    {
        return $this->class;
    }

    public function getSex(): ?int
    {
        return $this->sex;
    }

    /** Sexe affiché : celui choisi, sinon déduit de l'id (impair : homme, pair : femme) pour un portrait stable partout. */
    public function getDisplaySex(): int
    {
        return self::displaySexOf($this->sex, $this->id ?? 1);
    }

    public function setSex(?int $sex): self
    {
        $this->sex = $sex === null ? null : ($sex === 1 ? 1 : 0);
        return $this;
    }


    public function isArchived(): bool
    {
        return $this->isArchived;
    }

    // Setters

    public function setUserId(?int $userId): self
    {
        $this->userId = $userId;
        return $this;
    }

    public function setPseudo(string $pseudo): self
    {
        $this->pseudo = $pseudo;
        return $this;
    }

    public function setAnkamaPseudo(?string $ankamaPseudo): self
    {
        if ($ankamaPseudo === null && $this->isInGuild()) {
            throw new \LogicException('Un membre a un pseudo Ankama.');
        }
        $this->ankamaPseudo = $ankamaPseudo;
        return $this;
    }

    public function setClass(string $class): self
    {
        $this->class = $class;
        return $this;
    }

    /**
     * Garde archivedAt cohérent avec le booléen : horodaté au passage actif → archivé, vidé à la
     * réintégration, inchangé si l'état ne change pas (ré-archiver ne décale pas la date de départ).
     */
    public function setIsArchived(bool $isArchived): self
    {
        if ($isArchived && !$this->isArchived) {
            $this->archivedAt = new \DateTime();
        } elseif (!$isArchived) {
            $this->archivedAt = null;
        }
        $this->isArchived = $isArchived;
        return $this;
    }

    /** Date de départ ; NULL si actif ou si archivé avant la mise en place du suivi. */
    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $archivedAt = null;

    public function getArchivedAt(): ?\DateTimeInterface
    {
        return $this->archivedAt;
    }

    /** Réservé aux transferts d'historique (changement de main) : n'altère pas isArchived. */
    public function setArchivedAt(?\DateTimeInterface $archivedAt): self
    {
        $this->archivedAt = $archivedAt;
        return $this;
    }


    /** Nulle pour un extérieur seulement (contrainte en base). */
    #[ORM\Column(type: 'datetime', nullable: true)]
    #[Assert\LessThanOrEqual('today', message: 'The creation date cannot be in the future.')]
    private ?\DateTimeInterface $recruitedAt = null;

    public function getRecruitedAt(): ?\DateTimeInterface
    {
        return $this->recruitedAt;
    }

    public function setRecruitedAt(\DateTimeInterface $recruitedAt): self
    {
        $this->recruitedAt = $recruitedAt;
        return $this;
    }



    #[ORM\ManyToOne(targetEntity: Ranks::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Ranks $rank = null;

    // Getters and Setters
    public function getRank(): ?Ranks
    {
        return $this->rank;
    }

    public function setRank(Ranks $rank): self
    {
        $this->rank = $rank;
        return $this;
    }
    
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: "recruiter_id", referencedColumnName: "id", nullable: true, onDelete: "SET NULL")]
    private ?Characters $recruiter = null;

    public function getRecruiter(): ?Characters
    {
        return $this->recruiter;
    }

    public function setRecruiter(?Characters $recruiter): self
    {
        $this->recruiter = $recruiter;
        return $this;
    }

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): self
    {
        $this->notes = $notes;
        return $this;
    }
}
