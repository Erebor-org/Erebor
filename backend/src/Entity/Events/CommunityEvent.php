<?php

namespace App\Entity\Events;

use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un événement de guilde (spec 12, § 4) : quiz, concours de skin, tournoi, Loto Skeunk,
 * course d'orientation… Préfixe `community_event` pour ne pas confondre avec le journal `guild_event`.
 *
 * Le statut est enregistré (DRAFT, POLL, PUBLISHED, CLOSED, CANCELLED) ; le moment affiché se
 * calcule (EventMoment). Toutes les dates sont en UTC ; la saison est l'année de `starts_at` à
 * l'heure de Paris. Les dates restent vides tant qu'un sondage de date n'a pas tranché.
 *
 * La cagnotte (décision du 16 décembre 2026) : un montant saisi par l'animateur, pas de liste de
 * donateurs. `pot_kamas` et `pot_items` portent l'état courant ; l'historique est dans
 * `community_event_pot_update`.
 */
#[ORM\Entity]
#[ORM\Table(name: 'community_event')]
#[ORM\UniqueConstraint(name: 'uniq_community_event_slug', columns: ['slug'])]
#[ORM\Index(name: 'idx_community_event_status_starts', columns: ['status', 'starts_at'])]
#[ORM\Index(name: 'idx_community_event_season', columns: ['season'])]
class CommunityEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 80)]
    private string $slug;

    #[ORM\Column(type: 'string', length: 16)]
    private string $type;

    #[ORM\Column(type: 'string', length: 10)]
    private string $status = V::DRAFT;

    #[ORM\Column(type: 'string', length: V::TITLE_MAX)]
    private string $title;

    #[ORM\Column(type: 'string', length: V::THEME_MAX, nullable: true)]
    private ?string $theme = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /** Un chemin du pack (« images/illustrations/12.webp ») ou un média envoyé (« media:<sha256> »). */
    #[ORM\Column(type: 'string', length: 160, nullable: true)]
    private ?string $illustration = null;

    #[ORM\Column(type: 'string', length: V::LOCATION_MAX, nullable: true)]
    private ?string $location = null;

    /** L'animateur affiché (« Animé par … »), par défaut le créateur. */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'host_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $host = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $startsAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $endsAt = null;

    /** La clôture des inscriptions et des dons ; pour un skin, la fin du dépôt. */
    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $registrationClosesAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $resultsExpectedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $pollClosesAt = null;

    /** Null : sans limite. */
    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $capacity = null;

    #[ORM\Column(type: 'boolean')]
    private bool $countsForSeason = true;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $season = null;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?string $potGoalKamas = null;

    #[ORM\Column(type: 'bigint', options: ['default' => 0])]
    private string $potKamas = '0';

    #[ORM\Column(type: 'string', length: V::POT_ITEMS_MAX, nullable: true)]
    private ?string $potItems = null;

    /** Les objets choisis dans le sélecteur (PotItems) ; null pour une cagnotte saisie en texte libre. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $potItemList = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $skinVoteStartsAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $skinVoteEndsAt = null;

    #[ORM\Column(type: 'smallint', options: ['default' => 3])]
    private int $skinVotesPerMember = 3;

    /** Les bornes de la roue du loto ; null : de la plus petite à la plus grande prospection. */
    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $lotoRangeMin = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $lotoRangeMax = null;

    // La participation (lot 12.1, spec 12.1 § 2) : INDIVIDUAL (défaut, comme au lot 12) ou TEAM ;
    // par équipes, la formation (FREE : équipes libres ; DRAW : tirage au sort) et la taille.
    #[ORM\Column(type: 'string', length: 12, options: ['default' => 'INDIVIDUAL'])]
    private string $participation = V::INDIVIDUAL;

    #[ORM\Column(type: 'string', length: 8, nullable: true)]
    private ?string $teamFormation = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $teamMin = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $teamMax = null;

    /** « Annoncer les équipes » (tirage) : une fois ; ensuite, seuls les membres concernés sont prévenus. */
    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $teamsAnnouncedAt = null;

    // La course d'orientation (lot 12.2, spec 12.2 § 2) : utilisées pour le type ORIENTATION seulement.
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $courseShiftedStarts = false;

    #[ORM\Column(type: 'smallint', options: ['default' => V::COURSE_BACKUP_DEFAULT])]
    private int $courseBackupAfterMin = V::COURSE_BACKUP_DEFAULT;

    #[ORM\Column(type: 'smallint', options: ['default' => V::COURSE_ZONE_DEFAULT])]
    private int $courseZoneAfterMin = V::COURSE_ZONE_DEFAULT;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private bool $courseShowNames = true;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private bool $courseLivePublic = true;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $courseStartedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $courseFinishedAt = null;

    /** Incrémenté à chaque écriture de la course : l'ETag du direct (audit 12.2, § 4). */
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $courseVersion = 0;

    #[ORM\Column(type: 'string', length: V::COURSE_MESSAGE_MAX, nullable: true)]
    private ?string $courseMessage = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $courseMessageAt = null;

    /** Le message de fin modifié par l'animateur ; null = celui que le serveur prépare. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $courseEndMessage = null;

    /** « Dévoiler le parcours » : effectif seulement une fois les résultats publiés (CLOSED). */
    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private bool $courseRevealed = true;

    #[ORM\Column(type: 'boolean')]
    private bool $announceDiscord = true;

    #[ORM\Column(type: 'boolean')]
    private bool $reminders = true;

    // Les envois déjà faits (échéances, une seule fois chacun) :
    // - remindedCloseAt : « les inscriptions ferment demain » ;
    // - closedAnnouncedAt : le message final de la cagnotte, à la clôture des inscriptions et des dons ;
    // - remindedStartAt : « commence dans 1 heure » (salon et messages privés) ;
    // - voteAnnouncedAt : l'ouverture du vote du skin ;
    // - voteClosedNoticedAt : la fin de l'événement (ou du vote) signalée à l'animateur, « à clôturer » ;
    // - resultsAnnouncedAt : les résultats annoncés ; une nouvelle publication dit « résultats corrigés ».
    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $remindedCloseAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $closedAnnouncedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $resultsAnnouncedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $remindedStartAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $voteAnnouncedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $voteClosedNoticedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(type: 'string', length: V::CANCEL_REASON_MAX, nullable: true)]
    private ?string $cancelReason = null;

    public function __construct(string $type, string $title, string $slug, ?User $createdBy, \DateTimeImmutable $now)
    {
        $this->type = $type;
        $this->title = $title;
        $this->slug = $slug;
        $this->createdBy = $createdBy;
        $this->host = $createdBy;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getSlug(): string { return $this->slug; }
    public function setSlug(string $slug): self { $this->slug = $slug; return $this; }
    public function getType(): string { return $this->type; }
    public function setType(string $type): self { $this->type = $type; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
    public function isDraft(): bool { return $this->status === V::DRAFT; }
    public function isClosed(): bool { return $this->status === V::CLOSED; }
    public function isCancelled(): bool { return $this->status === V::CANCELLED; }
    public function isSkin(): bool { return $this->type === V::SKIN; }
    public function isLoto(): bool { return $this->type === V::LOTO; }
    public function getParticipation(): string { return $this->participation; }
    public function isTeam(): bool { return $this->participation === V::TEAM; }
    /** Équipes libres : un membre crée son équipe ou en rejoint une ; les places comptent les équipes. */
    public function isFreeTeams(): bool { return $this->isTeam() && $this->teamFormation === V::FREE; }
    /** Tirage au sort : inscription seule, l'animateur tire les équipes parmi les présents. */
    public function isDrawTeams(): bool { return $this->isTeam() && $this->teamFormation === V::DRAW; }
    public function getTeamFormation(): ?string { return $this->teamFormation; }
    public function getTeamMin(): ?int { return $this->teamMin; }
    public function getTeamMax(): ?int { return $this->teamMax; }
    public function setParticipation(string $participation, ?string $formation, ?int $min, ?int $max): self
    {
        $this->participation = $participation;
        $this->teamFormation = $participation === V::TEAM ? $formation : null;
        $this->teamMin = $participation === V::TEAM ? $min : null;
        $this->teamMax = $participation === V::TEAM ? $max : null;

        return $this;
    }
    public function getTeamsAnnouncedAt(): ?\DateTimeImmutable { return $this->teamsAnnouncedAt; }
    public function setTeamsAnnouncedAt(?\DateTimeImmutable $at): self { $this->teamsAnnouncedAt = $at; return $this; }
    public function isOrientation(): bool { return $this->type === V::ORIENTATION; }
    public function hasShiftedStarts(): bool { return $this->courseShiftedStarts; }
    public function setShiftedStarts(bool $shifted): self { $this->courseShiftedStarts = $shifted; return $this; }
    public function getBackupAfterMin(): int { return $this->courseBackupAfterMin; }
    public function setBackupAfterMin(int $minutes): self { $this->courseBackupAfterMin = $minutes; return $this; }
    public function getZoneAfterMin(): int { return $this->courseZoneAfterMin; }
    public function setZoneAfterMin(int $minutes): self { $this->courseZoneAfterMin = $minutes; return $this; }
    public function showsCourseNames(): bool { return $this->courseShowNames; }
    public function setShowCourseNames(bool $show): self { $this->courseShowNames = $show; return $this; }
    public function isCourseLivePublic(): bool { return $this->courseLivePublic; }
    public function setCourseLivePublic(bool $public): self { $this->courseLivePublic = $public; return $this; }
    public function getCourseStartedAt(): ?\DateTimeImmutable { return $this->courseStartedAt; }
    public function setCourseStartedAt(?\DateTimeImmutable $at): self { $this->courseStartedAt = $at; return $this; }
    public function getCourseFinishedAt(): ?\DateTimeImmutable { return $this->courseFinishedAt; }
    public function setCourseFinishedAt(?\DateTimeImmutable $at): self { $this->courseFinishedAt = $at; return $this; }
    public function isCourseStarted(): bool { return $this->courseStartedAt !== null; }
    /** La course est partie et pas encore terminée : les validations et les aides sont permises. */
    public function isCourseRunning(): bool { return $this->courseStartedAt !== null && $this->courseFinishedAt === null; }
    public function getCourseVersion(): int { return $this->courseVersion; }
    public function bumpCourse(): self { ++$this->courseVersion; return $this; }
    public function getCourseMessage(): ?string { return $this->courseMessage; }
    public function getCourseMessageAt(): ?\DateTimeImmutable { return $this->courseMessageAt; }
    public function setCourseMessage(?string $message, ?\DateTimeImmutable $at): self { $this->courseMessage = $message; $this->courseMessageAt = $at; return $this; }
    public function getCourseEndMessage(): ?string { return $this->courseEndMessage; }
    public function setCourseEndMessage(?string $message): self { $this->courseEndMessage = $message; return $this; }
    public function isCourseRevealed(): bool { return $this->courseRevealed; }
    public function setCourseRevealed(bool $revealed): self { $this->courseRevealed = $revealed; return $this; }
    /** Le parcours est public : résultats publiés et « Dévoiler le parcours » coché. */
    public function isCourseUnveiled(): bool { return $this->isClosed() && $this->courseRevealed; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): self { $this->title = $title; return $this; }
    public function getTheme(): ?string { return $this->theme; }
    public function setTheme(?string $theme): self { $this->theme = $theme; return $this; }
    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): self { $this->description = $description; return $this; }
    public function getIllustration(): ?string { return $this->illustration; }
    public function setIllustration(?string $illustration): self { $this->illustration = $illustration; return $this; }
    public function getLocation(): ?string { return $this->location; }
    public function setLocation(?string $location): self { $this->location = $location; return $this; }
    public function getHost(): ?User { return $this->host; }
    public function setHost(?User $host): self { $this->host = $host; return $this; }
    public function getStartsAt(): ?\DateTimeImmutable { return $this->startsAt; }
    public function setStartsAt(?\DateTimeImmutable $at): self { $this->startsAt = $at; return $this; }
    public function getEndsAt(): ?\DateTimeImmutable { return $this->endsAt; }
    public function setEndsAt(?\DateTimeImmutable $at): self { $this->endsAt = $at; return $this; }
    public function getRegistrationClosesAt(): ?\DateTimeImmutable { return $this->registrationClosesAt; }
    public function setRegistrationClosesAt(?\DateTimeImmutable $at): self { $this->registrationClosesAt = $at; return $this; }
    public function getResultsExpectedAt(): ?\DateTimeImmutable { return $this->resultsExpectedAt; }
    public function setResultsExpectedAt(?\DateTimeImmutable $at): self { $this->resultsExpectedAt = $at; return $this; }
    public function getPollClosesAt(): ?\DateTimeImmutable { return $this->pollClosesAt; }
    public function setPollClosesAt(?\DateTimeImmutable $at): self { $this->pollClosesAt = $at; return $this; }
    public function getCapacity(): ?int { return $this->capacity; }
    public function setCapacity(?int $capacity): self { $this->capacity = $capacity; return $this; }
    public function countsForSeason(): bool { return $this->countsForSeason; }
    public function setCountsForSeason(bool $counts): self { $this->countsForSeason = $counts; return $this; }
    public function getSeason(): ?int { return $this->season; }
    public function setSeason(?int $season): self { $this->season = $season; return $this; }
    public function getPotGoalKamas(): ?int { return $this->potGoalKamas === null ? null : (int) $this->potGoalKamas; }
    public function setPotGoalKamas(?int $kamas): self { $this->potGoalKamas = $kamas === null ? null : (string) $kamas; return $this; }
    public function getPotKamas(): int { return (int) $this->potKamas; }
    public function setPotKamas(int $kamas): self { $this->potKamas = (string) $kamas; return $this; }
    public function getPotItems(): ?string { return $this->potItems; }
    public function setPotItems(?string $items): self { $this->potItems = $items; return $this; }
    public function getPotItemList(): ?array { return $this->potItemList; }
    public function setPotItemList(?array $list): self { $this->potItemList = $list; return $this; }
    public function getSkinVoteStartsAt(): ?\DateTimeImmutable { return $this->skinVoteStartsAt; }
    public function setSkinVoteStartsAt(?\DateTimeImmutable $at): self { $this->skinVoteStartsAt = $at; return $this; }
    public function getSkinVoteEndsAt(): ?\DateTimeImmutable { return $this->skinVoteEndsAt; }
    public function setSkinVoteEndsAt(?\DateTimeImmutable $at): self { $this->skinVoteEndsAt = $at; return $this; }
    public function getSkinVotesPerMember(): int { return $this->skinVotesPerMember; }
    public function setSkinVotesPerMember(int $votes): self { $this->skinVotesPerMember = $votes; return $this; }
    public function getLotoRangeMin(): ?int { return $this->lotoRangeMin; }
    public function getLotoRangeMax(): ?int { return $this->lotoRangeMax; }
    public function setLotoRange(?int $min, ?int $max): self { $this->lotoRangeMin = $min; $this->lotoRangeMax = $max; return $this; }
    public function announcesOnDiscord(): bool { return $this->announceDiscord; }
    public function setAnnounceDiscord(bool $announce): self { $this->announceDiscord = $announce; return $this; }
    public function sendsReminders(): bool { return $this->reminders; }
    public function setReminders(bool $reminders): self { $this->reminders = $reminders; return $this; }
    public function getRemindedCloseAt(): ?\DateTimeImmutable { return $this->remindedCloseAt; }
    public function setRemindedCloseAt(?\DateTimeImmutable $at): self { $this->remindedCloseAt = $at; return $this; }
    public function getClosedAnnouncedAt(): ?\DateTimeImmutable { return $this->closedAnnouncedAt; }
    public function setClosedAnnouncedAt(?\DateTimeImmutable $at): self { $this->closedAnnouncedAt = $at; return $this; }
    public function getResultsAnnouncedAt(): ?\DateTimeImmutable { return $this->resultsAnnouncedAt; }
    public function setResultsAnnouncedAt(?\DateTimeImmutable $at): self { $this->resultsAnnouncedAt = $at; return $this; }
    public function getRemindedStartAt(): ?\DateTimeImmutable { return $this->remindedStartAt; }
    public function setRemindedStartAt(?\DateTimeImmutable $at): self { $this->remindedStartAt = $at; return $this; }
    public function getVoteAnnouncedAt(): ?\DateTimeImmutable { return $this->voteAnnouncedAt; }
    public function setVoteAnnouncedAt(?\DateTimeImmutable $at): self { $this->voteAnnouncedAt = $at; return $this; }
    public function getVoteClosedNoticedAt(): ?\DateTimeImmutable { return $this->voteClosedNoticedAt; }
    public function setVoteClosedNoticedAt(?\DateTimeImmutable $at): self { $this->voteClosedNoticedAt = $at; return $this; }
    public function getCreatedBy(): ?User { return $this->createdBy; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
    public function touch(\DateTimeImmutable $now): self { $this->updatedAt = $now; return $this; }
    public function getPublishedAt(): ?\DateTimeImmutable { return $this->publishedAt; }
    public function setPublishedAt(?\DateTimeImmutable $at): self { $this->publishedAt = $at; return $this; }
    public function getClosedAt(): ?\DateTimeImmutable { return $this->closedAt; }
    public function setClosedAt(?\DateTimeImmutable $at): self { $this->closedAt = $at; return $this; }
    public function getCancelledAt(): ?\DateTimeImmutable { return $this->cancelledAt; }
    public function getCancelReason(): ?string { return $this->cancelReason; }
    public function cancel(string $reason, \DateTimeImmutable $now): self
    {
        $this->status = V::CANCELLED;
        $this->cancelReason = $reason;
        $this->cancelledAt = $now;
        $this->updatedAt = $now;

        return $this;
    }
}
