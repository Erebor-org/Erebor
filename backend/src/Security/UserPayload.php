<?php

namespace App\Security;

use App\Entity\User;
use App\Repository\CharactersRepository;

/**
 * Le compte tel que le renvoient la connexion, l'inscription et l'échange Discord (même forme
 * qu'avant le lot 08 : le front l'enregistre tel quel avec le JWT).
 */
class UserPayload
{
    public function __construct(
        private CharactersRepository $characters,
        private EffectiveRoles $effectiveRoles,
        private MemberAccess $memberAccess,
    ) {
    }

    public function of(User $user): array
    {
        $character = $user->getCharacterId() ? $this->characters->find($user->getCharacterId()) : null;

        return [
            'id' => $user->getId(),
            'username' => $user->getUsername(),
            'roles' => $this->effectiveRoles->of($user),
            // Faux : aucun membre actif, le front n'affiche que la page « aucun membre actif ».
            'member' => $this->memberAccess->isMember($user),
            'characterId' => $user->getCharacterId(),
            'character' => $character ? [
                'id' => $character->getId(),
                'pseudo' => $character->getPseudo(),
                'ankamaPseudo' => $character->getAnkamaPseudo(),
                'class' => $character->getClass(),
                'sex' => $character->getDisplaySex(),
                'recruitedAt' => $character->getRecruitedAt()->format('Y-m-d'),
                'rank' => [
                    'id' => $character->getRank()->getId(),
                    'name' => $character->getRank()->getName(),
                    'description' => $character->getRank()->getDescription(),
                    'requiredDays' => $character->getRank()->getRequiredDays(),
                    'lead' => $character->getRank()->getLead(),
                    'recruiter' => $character->getRank()->getRecruiter(),
                    'needUpdate' => $character->getRank()->getNeedUpdate(),
                ],
            ] : null,
        ];
    }
}
