<?php

namespace App\Notification;

use App\Entity\User;

/**
 * Salon « site-web » : comptes du site (changement de rôle, suppression). La création d'un compte
 * est annoncée dans le salon recrutement depuis le 13 décembre 2026 (RecruitmentNotifier).
 */
final class AccountNotifier
{
    public const CHANNEL = 'site_web';
    private const PAGE = '/utilisateurs';
    private const FOOTER = 'Comptes du site · Système Erebor';

    public function __construct(private readonly DiscordPublisher $discord)
    {
    }

    public function rolesChanged(User $user, array $before, array $after, string $changedBy): void
    {
        $from = DisplayNames::roleWithAnimator($before);
        $to = DisplayNames::roleWithAnimator($after);

        $this->discord->publish(self::CHANNEL, 'account_role_changed', [
            'title' => '🔑 Rôle modifié',
            'description' => sprintf("**%s** a changé le rôle de **%s** :\n%s → **%s**", $changedBy, $user->getUsername(), $from, $to),
            'color' => DiscordPublisher::GOLD,
            'fields' => [
                ['name' => 'Conséquence', 'value' => 'Le compte est déconnecté et devra se reconnecter.', 'inline' => false],
            ],
        ], [
            'userId' => $user->getId(),
            'username' => $user->getUsername(),
            'from' => $from,
            'to' => $to,
            'rolesBefore' => array_values($before),
            'rolesAfter' => array_values($after),
            'changedBy' => $changedBy,
        ], self::PAGE, self::FOOTER);
    }

    /** @param array{id: int, username: string, roles: array, character: ?string} $account état du compte avant suppression */
    public function deleted(array $account, string $deletedBy): void
    {
        $this->discord->publish(self::CHANNEL, 'account_deleted', [
            'title' => '🗑️ Compte supprimé',
            'description' => sprintf('**%s** a supprimé le compte **%s**.', $deletedBy, $account['username']),
            'color' => DiscordPublisher::GREY,
            'fields' => [
                ['name' => 'Personnage lié', 'value' => $account['character'] ?? 'Aucun', 'inline' => true],
                ['name' => 'Rôle', 'value' => DisplayNames::role($account['roles']), 'inline' => true],
            ],
        ], [
            'userId' => $account['id'],
            'username' => $account['username'],
            'character' => $account['character'],
            'role' => DisplayNames::role($account['roles']),
            'deletedBy' => $deletedBy,
        ], self::PAGE, self::FOOTER);
    }
}
