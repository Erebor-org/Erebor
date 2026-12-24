<?php

namespace App\Member;

/**
 * Lot 16 : le statut d'un compte. Le seul endroit, côté serveur, qui porte les libellés (côté front :
 * memberStatus.js). L'ordre du calcul est dans App\Security\MemberAccess.
 */
enum MemberStatus: string
{
    case Member = 'MEMBRE';
    case Friend = 'AMI';
    case Traveler = 'VOYAGEUR';

    public function label(): string
    {
        return match ($this) {
            self::Member => 'Membre',
            self::Friend => 'Ami de la Montagne',
            self::Traveler => 'Voyageur',
        };
    }

    public function shortLabel(): string
    {
        return $this === self::Friend ? 'Ami' : $this->label();
    }

    /** Le rôle Symfony donné par le statut (role_hierarchy : membre > ami > voyageur). */
    public function role(): string
    {
        return match ($this) {
            self::Member => 'ROLE_USER',
            self::Friend => 'ROLE_AMI',
            self::Traveler => 'ROLE_VOYAGEUR',
        };
    }
}
