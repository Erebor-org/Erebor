<?php

namespace App\Security;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Qui a accès à la guilde (correctif des accès, 24 décembre 2026) : un compte relié à un personnage
 * non archivé, ou un rôle de gestion (ROLE_ADMIN et au-dessus, ROLE_DAMS compris) même sans
 * personnage, pour qu'un Meneur puisse toujours réparer un compte. ROLE_ANIMATEUR n'est pas un rôle
 * d'administration : une animatrice partie perd l'accès comme les autres.
 *
 * Lu en base à chaque appel : archiver ou réactiver une fiche agit tout de suite, sans reconnexion.
 */
final class MemberAccess
{
    public const MESSAGE = 'Ton compte n\'est relié à aucun membre actif d\'Erebor.';

    public function __construct(
        private readonly Connection $db,
        private readonly RoleHierarchyInterface $hierarchy,
    ) {
    }

    public function isMember(User $user): bool
    {
        if (in_array('ROLE_ADMIN', $this->hierarchy->getReachableRoleNames($user->getRoles()), true)) {
            return true;
        }

        return $user->getCharacterId() !== null && (bool) $this->db->fetchOne(
            'SELECT 1 FROM characters WHERE id = ? AND is_archived = false',
            [$user->getCharacterId()],
        );
    }
}
