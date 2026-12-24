<?php

namespace App\Notification;

use App\Discord\DiscordIdentity;
use App\Entity\Characters;
use App\Entity\Member\MembershipRequest;
use App\Entity\User;
use App\Member\HelpVocabulary;

/**
 * Salon « recrutement » (lot 08, étape 7) : l'arrivée d'un membre sur le site.
 * - « Nouveau compte » : à chaque inscription (déplacé du salon site-web le 13 décembre 2026) ;
 * - « Profil complété » : quand un compte créé après la mise en ligne termine les étapes
 *   obligatoires du parcours, avec un résumé de son profil d'entraide pour l'accueillir.
 */
final class RecruitmentNotifier
{
    public const CHANNEL = 'recrutement';
    /** Le salon de la blacklist, avec un message déjà construit. */
    public const BLACKLIST_CHANNEL = 'blacklist_message';
    private const FOOTER = 'Recrutement · Système Erebor';

    public function __construct(private readonly DiscordPublisher $discord)
    {
    }

    public function accountCreated(User $user, ?Characters $character): void
    {
        $roles = $user->getStoredRoles();
        $elevated = DisplayNames::isAboveUser($roles);
        $discord = self::discordName($user);

        $fields = [
            ['name' => 'Personnage lié', 'value' => $character ? sprintf('%s (%s)', $character->getPseudo(), $character->getClass()) : 'Aucun', 'inline' => true],
            ['name' => 'Rôle', 'value' => DisplayNames::role($roles), 'inline' => true],
        ];
        if ($discord !== null) {
            $fields[] = ['name' => 'Discord', 'value' => $discord, 'inline' => true];
        }
        if ($elevated) {
            $fields[] = [
                'name' => '⚠️ À vérifier',
                'value' => "Ce compte a été créé directement avec un rôle supérieur à Utilisateur. Vérifiez-le dans la gestion des comptes.",
                'inline' => false,
            ];
        }

        $this->discord->publish(self::CHANNEL, 'account_created', [
            'title' => '🆕 Nouveau compte sur le site',
            'description' => sprintf(
                '**%s** vient de créer un compte%s.',
                $user->getUsername(),
                $discord !== null ? ' avec Discord' : ''
            ),
            'color' => $elevated ? DiscordPublisher::RED : DiscordPublisher::BLUE,
            'fields' => $fields,
        ], [
            'userId' => $user->getId(),
            'username' => $user->getUsername(),
            'character' => $character?->getPseudo(),
            'characterId' => $character?->getId(),
            'role' => DisplayNames::role($roles),
            'roles' => $roles,
            'elevated' => $elevated,
            'viaDiscord' => $discord !== null,
            'discord' => $discord,
        ], self::sheet($character?->getId()), self::FOOTER);
    }

    /** Lot 16 : un compte qui existait déjà retrouve sa fiche, prouvée par son rôle Discord. */
    public function accountLinked(User $user, Characters $character): void
    {
        $this->discord->publish(self::CHANNEL, 'account_linked', [
            'title' => '🔗 Compte relié à sa fiche',
            'description' => sprintf('**%s** a retrouvé sa fiche : **%s**.', $user->getUsername(), $character->getPseudo()),
            'color' => DiscordPublisher::BLUE,
            'fields' => self::who($user, $character),
        ], ['userId' => $user->getId(), 'username' => $user->getUsername(), 'character' => $character->getPseudo(), 'characterId' => $character->getId()],
            self::sheet($character->getId()), self::FOOTER);
    }

    /** Lot 16 : une demande à vérifier, un seul message par demande. */
    public function membershipRequested(MembershipRequest $request): void
    {
        $user = $request->getUser();
        $character = $request->getCharacter();
        $former = $request->getKind() === MembershipRequest::KIND_FORMER;
        $this->discord->publish(self::CHANNEL, 'membership_requested', [
            'title' => '🚪 Une demande à vérifier',
            'description' => sprintf(
                "**%s** dit être **%s**, %s. Son Discord n'a pas suffi à le prouver : un enrôleur doit vérifier.",
                $user->getUsername(),
                $character->getPseudo(),
                $former ? 'un ancien membre' : 'membre de la guilde'
            ),
            'color' => DiscordPublisher::GOLD,
            'fields' => self::who($user, $character),
        ], [
            'requestId' => $request->getId(),
            'kind' => $request->getKind(),
            'userId' => $user->getId(),
            'username' => $user->getUsername(),
            'character' => $character->getPseudo(),
            'characterId' => $character->getId(),
            'discord' => self::discordName($user),
        ], self::sheet($character->getId()), self::FOOTER);
    }

    /** Lot 16 : un joueur de la blacklist a essayé d'entrer. Lui n'a vu qu'un refus sans raison. */
    public function entryRefused(string $pseudo, ?string $ankamaPseudo, ?User $account, ?DiscordIdentity $identity): void
    {
        $discord = $account !== null ? self::discordName($account) : ($identity !== null ? '@' . $identity->username : null);
        $fields = [['name' => 'Pseudo', 'value' => $pseudo, 'inline' => true]];
        if ($ankamaPseudo !== null) {
            $fields[] = ['name' => 'Pseudo Ankama', 'value' => $ankamaPseudo, 'inline' => true];
        }
        if ($discord !== null) {
            $fields[] = ['name' => 'Discord', 'value' => $discord, 'inline' => true];
        }
        $this->discord->publish(self::BLACKLIST_CHANNEL, 'entry_refused', [
            'title' => '⛔ Entrée refusée sur le site',
            'description' => 'Un joueur de la blacklist a voulu créer son personnage. Le site a refusé sans dire pourquoi.',
            'color' => DiscordPublisher::RED,
            'fields' => $fields,
        ], ['pseudo' => $pseudo, 'ankamaPseudo' => $ankamaPseudo, 'discord' => $discord], '/blacklist', 'Blacklist · Système Erebor');
    }

    /** @return list<array{name: string, value: string, inline: bool}> */
    private static function who(User $user, Characters $character): array
    {
        return [
            ['name' => 'Personnage', 'value' => sprintf('%s (%s)', $character->getPseudo(), $character->getClass()), 'inline' => true],
            ['name' => 'Discord', 'value' => self::discordName($user) ?? 'Non relié', 'inline' => true],
        ];
    }

    /**
     * @param array  $view        le profil d'entraide (App\Member\HelpProfileView::public)
     * @param string|null $completedBy le lead qui a validé la dernière étape à sa place, s'il y en a un
     */
    public function profileCompleted(User $user, array $view, ?string $completedBy): void
    {
        $pseudo = $view['pseudo'] ?? $user->getUsername();
        $characters = $view['characters'] ?? [];
        $main = $characters[0] ?? null;
        $fields = [];

        if ($main !== null) {
            $fields[] = ['name' => 'Personnage principal', 'value' => self::character($main), 'inline' => false];
        }
        $others = array_slice($characters, 1);
        if ($others !== []) {
            $fields[] = ['name' => 'Autres personnages', 'value' => implode("\n", array_map(self::character(...), $others)), 'inline' => false];
        }
        $fields[] = ['name' => 'Métiers', 'value' => self::jobs($characters), 'inline' => false];
        $fields[] = ['name' => 'Disponibilités', 'value' => self::availability($view['availability'] ?? []), 'inline' => false];
        $fields[] = ['name' => 'Vocal', 'value' => HelpVocabulary::VOICE[$view['voice'] ?? ''] ?? 'Non précisé', 'inline' => true];
        $tags = $view['tags'] ?? [];
        foreach ([
            'LANGUAGE' => ['Langues', true],
            'INTEREST' => ['Envies', false],
            'GROUP_ROLE' => ['Rôle en groupe', false],
            'HELP_OFFER' => ['Peut aider pour', false],
            'HELP_NEED' => ['Cherche de l\'aide pour', false],
        ] as $kind => [$label, $inline]) {
            if (($tags[$kind] ?? []) !== []) {
                $fields[] = ['name' => $label, 'value' => self::labels($kind, $tags[$kind]), 'inline' => $inline];
            }
        }
        $discord = self::discordName($user);
        if ($discord !== null) {
            $fields[] = ['name' => 'Discord', 'value' => $discord, 'inline' => true];
        }

        $description = sprintf('**%s** a terminé son parcours d\'accueil : son profil d\'entraide est prêt.', $pseudo);
        if ($completedBy !== null) {
            $description .= sprintf("\nDernière étape validée par la table ronde (%s).", $completedBy);
        }

        $this->discord->publish(self::CHANNEL, 'profile_completed', [
            'title' => '✅ Profil complété',
            'description' => $description,
            'color' => DiscordPublisher::GREEN,
            'fields' => $fields,
        ], [
            'userId' => $user->getId(),
            'username' => $user->getUsername(),
            'characterId' => $view['characterId'] ?? null,
            'pseudo' => $pseudo,
            'completedBy' => $completedBy,
            'discord' => $discord,
        ], self::sheet($view['characterId'] ?? null), self::FOOTER);
    }

    /** La fiche du membre dans le registre, ou la page Utilisateurs pour un compte sans personnage. */
    private static function sheet(?int $characterId): string
    {
        return $characterId !== null ? '/membres?fiche=' . $characterId : '/utilisateurs';
    }

    private static function discordName(User $user): ?string
    {
        if ($user->getDiscordId() === null) {
            return null;
        }
        $name = $user->getDiscordGlobalName();
        $username = $user->getDiscordUsername();

        return match (true) {
            $name !== null && $username !== null && $name !== $username => sprintf('%s (@%s)', $name, $username),
            $username !== null => '@' . $username,
            default => $name ?? 'relié',
        };
    }

    private static function character(array $c): string
    {
        $parts = [sprintf('**%s** · %s', $c['pseudo'], $c['class'])];
        $parts[] = $c['level'] !== null ? 'niv. ' . $c['level'] : 'niveau non précisé';
        if (($c['elements'] ?? []) !== []) {
            $parts[] = implode('/', array_map(fn ($e) => HelpVocabulary::ELEMENTS[$e] ?? $e, $c['elements']));
        }

        return implode(' · ', $parts);
    }

    private static function jobs(array $characters): string
    {
        $lines = [];
        foreach ($characters as $c) {
            if (($c['jobs'] ?? []) === []) {
                continue;
            }
            $list = implode(', ', array_map(fn ($j) => sprintf('%s %d', $j['name'], $j['level']), $c['jobs']));
            $lines[] = count($characters) > 1 ? sprintf('%s : %s', $c['pseudo'], $list) : $list;
        }

        return $lines !== [] ? implode("\n", $lines) : 'Aucun métier pour l\'instant';
    }

    /** @param array<array{day: int, slot: string}> $rows triés par jour puis créneau */
    private static function availability(array $rows): string
    {
        $byDay = [];
        foreach ($rows as $row) {
            $byDay[$row['day']][] = mb_strtolower(HelpVocabulary::SLOTS[$row['slot']] ?? $row['slot']);
        }
        if ($byDay === []) {
            return 'Non précisées';
        }
        $lines = [];
        foreach ($byDay as $day => $slots) {
            $lines[] = sprintf('%s : %s', HelpVocabulary::DAYS[$day] ?? $day, implode(', ', $slots));
        }

        return implode("\n", $lines);
    }

    private static function labels(string $kind, array $codes): string
    {
        return implode(', ', array_map(fn ($code) => HelpVocabulary::TAGS[$kind][$code] ?? $code, $codes));
    }
}
