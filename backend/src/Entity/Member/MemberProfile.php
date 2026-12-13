<?php

namespace App\Entity\Member;

use App\Entity\User;
use App\Repository\Member\MemberProfileRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Le profil d'entraide d'un compte (un par compte) : contact, notes d'entraide et état du
 * parcours guidé. Les personnages joués, métiers, donjons, succès visés, disponibilités et
 * tags ont leurs propres tables (spec 08, § 2).
 */
#[ORM\Entity(repositoryClass: MemberProfileRepository::class)]
#[ORM\Table(name: 'member_profile')]
class MemberProfile
{
    public const NOTE_MAX = 500;

    #[ORM\Id]
    #[ORM\OneToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $user;

    /** OUI, NON ou PARFOIS (HelpVocabulary::VOICE). */
    #[ORM\Column(type: 'string', length: 8, nullable: true)]
    private ?string $voice = null;

    #[ORM\Column(type: 'string', length: self::NOTE_MAX, nullable: true)]
    private ?string $canHelpNote = null;

    #[ORM\Column(type: 'string', length: self::NOTE_MAX, nullable: true)]
    private ?string $needHelpNote = null;

    /** Étape validée => date ISO 8601 (HelpVocabulary::STEPS). */
    #[ORM\Column(type: 'json', options: ['jsonb' => true])]
    private array $onboardingSteps = [];

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $onboardingPromptedAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $onboardingCompletedAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $homeCardDismissedAt = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /** Lot 09 : rappel des sorties d'entraide en message privé Discord, et son délai. */
    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private bool $dmReminders = true;

    /** 15, 30 ou 60 minutes avant l'heure (EntraideVocabulary::REMINDER_MINUTES). */
    #[ORM\Column(type: 'smallint', options: ['default' => 30])]
    private int $dmReminderMinutes = 30;

    public function __construct(User $user)
    {
        $this->user = $user;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getUser(): User { return $this->user; }

    public function getVoice(): ?string { return $this->voice; }
    public function setVoice(?string $voice): self { $this->voice = $voice; return $this->touch(); }

    public function getCanHelpNote(): ?string { return $this->canHelpNote; }
    public function setCanHelpNote(?string $note): self { $this->canHelpNote = $note; return $this->touch(); }

    public function getNeedHelpNote(): ?string { return $this->needHelpNote; }
    public function setNeedHelpNote(?string $note): self { $this->needHelpNote = $note; return $this->touch(); }

    /** @return array<string, string> */
    public function getOnboardingSteps(): array { return $this->onboardingSteps; }

    public function markStep(string $step, \DateTimeImmutable $at): self
    {
        $this->onboardingSteps[$step] ??= $at->format(DATE_ATOM);

        return $this->touch();
    }

    public function hasStep(string $step): bool { return isset($this->onboardingSteps[$step]); }

    public function getOnboardingPromptedAt(): ?\DateTimeImmutable { return $this->onboardingPromptedAt; }
    public function setOnboardingPromptedAt(?\DateTimeImmutable $at): self { $this->onboardingPromptedAt = $at; return $this; }

    public function getOnboardingCompletedAt(): ?\DateTimeImmutable { return $this->onboardingCompletedAt; }
    public function setOnboardingCompletedAt(?\DateTimeImmutable $at): self { $this->onboardingCompletedAt = $at; return $this; }

    public function getHomeCardDismissedAt(): ?\DateTimeImmutable { return $this->homeCardDismissedAt; }
    public function setHomeCardDismissedAt(?\DateTimeImmutable $at): self { $this->homeCardDismissedAt = $at; return $this; }

    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    public function hasDmReminders(): bool { return $this->dmReminders; }
    public function getDmReminderMinutes(): int { return $this->dmReminderMinutes; }
    public function setDmReminders(bool $enabled, int $minutes): self
    {
        $this->dmReminders = $enabled;
        $this->dmReminderMinutes = $minutes;

        return $this;
    }

    public function touch(): self
    {
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }
}
