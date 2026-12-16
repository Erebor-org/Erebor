<?php

namespace App\Notification;

use App\Entity\User;
use App\Repository\CharactersRepository;

/** Noms affichés dans les messages Discord. */
final class DisplayNames
{
    /** Du plus haut au plus bas, mêmes libellés que la gestion des comptes. */
    private const ROLE_LABELS = [
        'ROLE_OWNERS' => 'Meneur',
        'ROLE_SUPER_ADMIN' => 'Main du Roi / Conseiller',
        'ROLE_ADMIN' => 'Enroleur',
        'ROLE_USER' => 'Utilisateur',
    ];

    public function __construct(private readonly CharactersRepository $characters)
    {
    }

    /** Pseudo du personnage lié, à défaut nom d'utilisateur. */
    public function of(User $user): string
    {
        $character = $user->getCharacterId() ? $this->characters->find($user->getCharacterId()) : null;

        return $character?->getPseudo() ?? $user->getUsername();
    }

    /** Libellé du rôle le plus élevé (ROLE_DAMS, géré en base, est ignoré). */
    public static function role(array $roles): string
    {
        foreach (self::ROLE_LABELS as $role => $label) {
            if (in_array($role, $roles, true)) {
                return $label;
            }
        }

        return self::ROLE_LABELS['ROLE_USER'];
    }

    /** Animateur des événements (lot 12) : un rôle à part, hors du libellé du rôle principal. */
    public static function isAnimator(array $roles): bool
    {
        return in_array('ROLE_ANIMATEUR', $roles, true);
    }

    /** Le libellé du rôle, suivi de « + Animateur » si le compte anime les événements. */
    public static function roleWithAnimator(array $roles): string
    {
        return self::role($roles) . (self::isAnimator($roles) ? ' + Animateur' : '');
    }

    public static function isAboveUser(array $roles): bool
    {
        return self::role($roles) !== self::ROLE_LABELS['ROLE_USER'];
    }
}
