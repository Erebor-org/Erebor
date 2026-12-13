<?php

namespace App\Security\Voter;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * PROFILE_EDIT sur un User : modifier son profil d'entraide (lot 08, étape 6).
 * Chacun modifie le sien ; la table ronde (ROLE_SUPER_ADMIN et plus, donc aussi ROLE_OWNERS et
 * ROLE_DAMS par la hiérarchie des rôles) modifie celui de n'importe quel membre.
 *
 * @extends Voter<string, User>
 */
final class ProfileEditVoter extends Voter
{
    public const EDIT = 'PROFILE_EDIT';

    public function __construct(private readonly AuthorizationCheckerInterface $auth)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::EDIT && $subject instanceof User;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $current = $token->getUser();
        if (!$current instanceof User) {
            return false;
        }

        return $current->getId() === $subject->getId() || $this->auth->isGranted('ROLE_SUPER_ADMIN');
    }
}
