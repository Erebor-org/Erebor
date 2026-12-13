<?php

namespace App\Entraide;

/**
 * Ce que l'entraide sait d'un membre pour le croiser avec une demande (spec 09, § 7) : ses
 * donjons, ses succès visés, ses métiers (meilleur niveau, principal et mules confondus), ses
 * disponibilités, son meilleur niveau et ses puces d'entraide. Chargé en lot par EntraideMembers.
 */
final class MemberSnapshot
{
    /**
     * @param array<int, string> $dungeons      dungeonId => CARRY | PARTANT | CHERCHE
     * @param array<int, true>   $targets       achievementId => true
     * @param array<int, int>    $jobs          jobId => meilleur niveau
     * @param array<string, true> $availability « jour:CRENEAU » => true
     * @param array<string, true> $helpOffer    codes HELP_OFFER
     * @param array<string, true> $helpNeed     codes HELP_NEED
     */
    public function __construct(
        public readonly int $userId,
        public readonly ?int $maxLevel = null,
        public readonly array $dungeons = [],
        public readonly array $targets = [],
        public readonly array $jobs = [],
        public readonly array $availability = [],
        public readonly array $helpOffer = [],
        public readonly array $helpNeed = [],
    ) {
    }

    public function isAvailable(int $day, string $slot): bool
    {
        return isset($this->availability[$day . ':' . $slot]);
    }

    public function isAvailableAt(\DateTimeInterface $at): bool
    {
        return $this->isAvailable(ParisTime::day($at), ParisTime::slot($at));
    }

    /** Vrai si un de ses personnages a ce niveau (niveau inconnu : non, sauf sans minimum). */
    public function hasLevel(int $min): bool
    {
        return $min <= 0 || ($this->maxLevel !== null && $this->maxLevel >= $min);
    }
}
