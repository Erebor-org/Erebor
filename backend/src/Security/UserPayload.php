<?php

namespace App\Security;

use App\Entity\User;
use App\Entity\Ranks;
use App\Member\AllCharacters;

/**
 * Le compte tel que le renvoient la connexion, l'inscription et l'échange Discord (même forme
 * qu'avant le lot 08 : le front l'enregistre tel quel avec le JWT).
 */
class UserPayload
{
    public function __construct(
        private AllCharacters $characters,
        private EffectiveRoles $effectiveRoles,
        private MemberAccess $memberAccess,
    ) {
    }

    public function of(User $user): array
    {
        $character = $this->characters->of($user);

        return [
            'id' => $user->getId(),
            'username' => $user->getUsername(),
            'roles' => $this->effectiveRoles->of($user),
            // Faux : aucun membre actif, le front n'affiche que la page « aucun membre actif ».
            'member' => $this->memberAccess->isMember($user),
            'status' => $this->memberAccess->payload($user),
            'characterId' => $user->getCharacterId(),
            'character' => $character ? [
                'id' => $character->getId(),
                'pseudo' => $character->getPseudo(),
                'ankamaPseudo' => $character->getAnkamaPseudo(),
                'class' => $character->getClass(),
                'sex' => $character->getDisplaySex(),
                'recruitedAt' => $character->getRecruitedAt()?->format('Y-m-d'),
                'circle' => $character->getCircle(),
                'server' => $character->getServer(),
                'rank' => self::rank($character->getRank()),
            ] : null,
        ];
    }

    /** Nul pour un personnage extérieur. */
    public static function rank(?Ranks $rank): ?array
    {
        return $rank ? [
            'id' => $rank->getId(),
            'name' => $rank->getName(),
            'description' => $rank->getDescription(),
            'requiredDays' => $rank->getRequiredDays(),
            'lead' => $rank->getLead(),
            'recruiter' => $rank->getRecruiter(),
            'needUpdate' => $rank->getNeedUpdate(),
        ] : null;
    }
}
