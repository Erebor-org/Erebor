<?php

namespace App\Security;

use App\Entity\User;
use App\Member\MemberStatus;
use App\Service\AppSettings;
use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Le statut d'un compte (correctif des accès, puis lot 16, § 3), dans cet ordre :
 *
 * 1. Membre : son personnage est dans la guilde et non archivé, ou il a un rôle de gestion (ROLE_ADMIN
 *    et au-dessus, ROLE_DAMS compris) même sans personnage, pour qu'un Meneur puisse toujours réparer
 *    un compte. ROLE_ANIMATEUR n'en est pas un : une animatrice partie perd l'accès comme les autres.
 * 2. Le statut forcé par un Meneur (Ami ou Voyageur) : il ne retire jamais l'accès d'un membre actif.
 * 3. Ami de la Montagne : son Discord porte le rôle des anciens.
 * 4. Voyageur : sinon.
 *
 * Lu en base à chaque appel : archiver ou réactiver une fiche agit tout de suite, sans reconnexion.
 */
final class MemberAccess
{
    public const MESSAGE = 'Ton compte n\'est relié à aucun membre actif d\'Erebor.';

    public function __construct(
        private readonly Connection $db,
        private readonly RoleHierarchyInterface $hierarchy,
        private readonly AppSettings $settings,
    ) {
    }

    /** Calcule le statut et le pose sur le compte : User::getRoles() en dépend. */
    public function statusOf(User $user): MemberStatus
    {
        $status = match (true) {
            $this->isManager($user), $this->hasActiveMember($user) => MemberStatus::Member,
            $user->getForcedStatus() !== null => $user->getForcedStatus(),
            $user->isDiscordFriend() === true => MemberStatus::Friend,
            default => MemberStatus::Traveler,
        };
        $user->setStatus($status);

        return $status;
    }

    public function isMember(User $user): bool
    {
        return $this->statusOf($user) === MemberStatus::Member;
    }

    /** Le site est-il ouvert à ce compte ? Deux réglages des Meneurs, coupés au départ. */
    public function isOpenTo(User $user): bool
    {
        return match ($this->statusOf($user)) {
            MemberStatus::Member => true,
            MemberStatus::Friend => $this->settings->get(AppSettings::OPEN_TO_FRIENDS),
            MemberStatus::Traveler => $this->settings->get(AppSettings::OPEN_TO_TRAVELERS),
        };
    }

    /** @return array{key: string, label: string, short: string, open: bool} */
    public function payload(User $user): array
    {
        $status = $this->statusOf($user);

        return ['key' => $status->value, 'label' => $status->label(), 'short' => $status->shortLabel(), 'open' => $this->isOpenTo($user)];
    }

    /** Enrôleur et au-dessus, d'après les rôles enregistrés. */
    public function isManager(User $user): bool
    {
        return in_array('ROLE_ADMIN', $this->hierarchy->getReachableRoleNames($user->getStoredRoles()), true);
    }

    /** `characters` est la vue de la guilde : un personnage extérieur n'y est pas. */
    private function hasActiveMember(User $user): bool
    {
        return $user->getCharacterId() !== null && (bool) $this->db->fetchOne(
            'SELECT 1 FROM characters WHERE id = ? AND is_archived = false',
            [$user->getCharacterId()],
        );
    }
}
