<?php

namespace App\Events;

use App\Entity\User;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Qui gère les événements (spec 12, § 7) : ROLE_ANIMATEUR, rôle à part qui n'hérite d'aucun rôle
 * d'administration, ou ROLE_SUPER_ADMIN (la table ronde, et par la hiérarchie ROLE_OWNERS et
 * ROLE_DAMS). Sert au voter EVENT_MANAGE et aux traitements hors requête (échéances, cloche des
 * gestionnaires).
 */
final class EventManagers
{
    public const ROLE_ANIMATEUR = 'ROLE_ANIMATEUR';
    private const MANAGER_ROLES = [self::ROLE_ANIMATEUR, 'ROLE_SUPER_ADMIN'];

    public function __construct(private readonly RoleHierarchyInterface $hierarchy)
    {
    }

    /** @param list<string> $roles les rôles enregistrés (ou ceux du jeton) */
    public function rolesCanManage(array $roles): bool
    {
        return array_intersect(self::MANAGER_ROLES, $this->hierarchy->getReachableRoleNames($roles)) !== [];
    }

    public function canManage(User $user): bool
    {
        return $this->rolesCanManage($user->getRoles());
    }
}
