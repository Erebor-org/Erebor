<?php

namespace App\Member;

use App\Entity\Characters;
use App\Entity\GuildEvent;
use App\Entity\Member\MembershipRequest;
use App\Entity\User;
use App\Registre\Enrolment;
use App\Registre\EnrolmentError;
use App\Repository\BlacklistRepository;
use App\Repository\UserRepository;
use App\Security\MemberAccess;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lot 16, § 6 : « Les portes de la Montagne », chez les enrôleurs et la table ronde. Qui demande à
 * retrouver sa fiche, quels voyageurs cherchent une guilde, quels amis ont un compte. Avec
 * AllCharacters, le seul endroit qui montre des personnages hors de la guilde à d'autres qu'eux.
 */
final class DoorsService
{
    /** Les comptes reliés affichés sous les demandes, pour pouvoir délier une erreur. */
    private const RECENT = '30 days';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Connection $db,
        private readonly AllCharacters $characters,
        private readonly UserRepository $users,
        private readonly BlacklistRepository $blacklist,
        private readonly MemberAccess $access,
        private readonly EntryService $entry,
        private readonly Enrolment $enrolment,
    ) {
    }

    /** Le compteur de la colonne des outils : les demandes qui attendent une réponse. */
    public function pendingCount(): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM membership_request WHERE state = ?', [MembershipRequest::PENDING]);
    }

    /** @return array{requests: list<array>, linked: list<array>, travelers: list<array>, friends: list<array>} */
    public function show(): array
    {
        return ['requests' => $this->requests(), 'linked' => $this->recentlyLinked(), 'travelers' => $this->travelers(), 'friends' => $this->friends()];
    }

    /** @throws DoorsError */
    public function accept(int $requestId, User $by, ?int $characterId = null): void
    {
        $this->em->wrapInTransaction(function () use ($requestId, $by, $characterId): void {
            $request = $this->pending($requestId);
            $free = array_column($this->sheetsOf($request), 'id');
            $characterId ??= $request->getCharacter()->getId();
            if (!in_array($characterId, $free, true)) {
                throw new DoorsError('Cette fiche est déjà reliée à un autre compte.');
            }
            $character = $this->em->find(Characters::class, $characterId, LockMode::PESSIMISTIC_WRITE);
            if ($this->isBlacklisted($character->getPseudo(), $character->getAnkamaPseudo())) {
                throw new DoorsError('Ce personnage est sur la blacklist d\'Erebor.');
            }
            $user = $request->getUser();
            if ($this->characters->of($user)?->isInGuild()) {
                throw new DoorsError('Ce compte est déjà relié à une fiche du registre.');
            }
            $this->entry->attach($user, $character);
            $request->decide(true, $by);
            $this->em->persist(GuildEvent::account(GuildEvent::ACCOUNT_LINKED, $user, $character, ['request' => true])->setActor($by));
        });
    }

    /** @throws DoorsError */
    public function refuse(int $requestId, User $by): void
    {
        $this->em->wrapInTransaction(function () use ($requestId, $by): void {
            $request = $this->pending($requestId);
            $request->decide(false, $by);
            $this->em->persist(GuildEvent::account(GuildEvent::ACCOUNT_LINK_REFUSED, $request->getUser(), $request->getCharacter())->setActor($by));
        });
    }

    /**
     * Délie un compte relié par erreur (table ronde). La fiche reste au registre, le compte repasse par
     * « Qui frappe à la porte ? ». Un compte de gestion ne se délie que par un Meneur, depuis Utilisateurs.
     *
     * @throws DoorsError
     */
    public function unlink(int $userId, User $by): void
    {
        $user = $this->users->find($userId) ?? throw new DoorsError('Compte introuvable.', 404);
        $character = $this->characters->of($user);
        if ($character === null || !$character->isInGuild()) {
            throw new DoorsError('Ce compte n\'est relié à aucune fiche du registre.');
        }
        if ($user->getId() === $by->getId() || $this->access->isManager($user)) {
            throw new DoorsError('Ce compte gère le site : seul un Meneur peut le délier, depuis Utilisateurs.', 403);
        }
        $user->setCharacterId(null);
        $this->em->persist(GuildEvent::account(GuildEvent::ACCOUNT_UNLINKED, $user, $character)->setActor($by));
        $this->em->flush();
    }

    /**
     * Le voyageur entre dans la guilde, sur la même ligne et avec le même compte.
     *
     * @param array<string, mixed> $data voir Enrolment, plus `confirmed`
     *
     * @throws DoorsError|EnrolmentError
     */
    public function recruit(int $characterId, array $data): Characters
    {
        if (($data['confirmed'] ?? null) !== true) {
            throw new DoorsError('Confirme d\'abord que c\'est bien la personne qui a ce personnage sur le site.', 400);
        }
        $character = $this->em->wrapInTransaction(function () use ($characterId, $data): Characters {
            // Deux recruteurs en même temps : le second attend, puis voit que c'est fait.
            $this->db->fetchOne('SELECT id FROM all_characters WHERE id = ? FOR UPDATE', [$characterId]);
            $traveler = $this->characters->find($characterId);
            if ($traveler === null || $traveler->isArchived()) {
                throw new DoorsError('Ce voyageur n\'existe plus.', 404);
            }
            $this->characters->reading(fn () => $this->em->refresh($traveler));
            if ($traveler->isInGuild()) {
                throw new DoorsError(sprintf('%s est déjà dans la guilde.', $traveler->getPseudo()));
            }
            if ($traveler->getServer() !== Characters::SERVER_TYLEZIA) {
                throw new DoorsError('Ce personnage n\'est pas sur Tylezia.');
            }

            return $this->enrolment->enrol($data, $traveler);
        });
        $this->enrolment->announce($character);

        return $character;
    }

    /**
     * La fiche d'un ami (membres et plus) ou d'un voyageur (enrôleurs et table ronde). Un membre actif
     * n'en a pas : la sienne est au registre.
     *
     * @throws DoorsError 404, la même réponse qu'elle n'existe pas ou qu'on n'ait pas le droit
     */
    public function sheet(int $characterId, bool $staff): array
    {
        $character = $this->characters->find($characterId);
        $user = $character !== null ? $this->users->findOneBy(['characterId' => $characterId]) : null;
        $status = $user !== null ? $this->access->statusOf($user) : null;
        $hidden = $status === null || $status === MemberStatus::Member || ($status === MemberStatus::Traveler && !$staff);
        if ($hidden) {
            throw new DoorsError('Fiche introuvable.', 404);
        }
        $former = $character->isInGuild();

        return [
            'id' => $character->getId(),
            'pseudo' => $character->getPseudo(),
            'class' => $character->getClass(),
            'sex' => $character->getDisplaySex(),
            'status' => $status->value,
            'server' => $character->getServer(),
            'level' => $this->levelOf($characterId),
            'since' => $character->getRecruitedAt()?->format('Y-m'),
            'until' => $character->getArchivedAt()?->format('Y-m'),
            'joinedSite' => $user->getCreatedAt()?->format('Y-m'),
            'seeksGuild' => $character->isSeekingGuild(),
            'mules' => $former ? $character->getMules()->count() : null,
        ] + ($staff ? [
            'inRegistry' => $former,
            'ankamaPseudo' => $character->getAnkamaPseudo(),
            'discord' => self::discord($user->getDiscordUsername(), $user->isDiscordInGuild(), $user->isDiscordMember(), $user->isDiscordFriend()),
        ] : []);
    }

    /** Ce qu'il faut pour proposer de recruter un voyageur quand on tape son pseudo. */
    public function traveler(int $characterId): ?array
    {
        return $this->travelerRows('c.id = :id', ['id' => $characterId])[0] ?? null;
    }

    /** @return list<array> */
    private function requests(): array
    {
        $requests = $this->em->createQueryBuilder()->select('r', 'u')->from(MembershipRequest::class, 'r')->join('r.user', 'u')
            ->where('r.state = :state')->setParameter('state', MembershipRequest::PENDING)
            ->orderBy('r.createdAt', 'ASC')->getQuery()->getResult();

        return array_map(function (MembershipRequest $r): array {
            $user = $r->getUser();
            $character = $r->getCharacter();
            $sheets = $this->sheetsOf($r);

            return [
                'id' => $r->getId(),
                'kind' => $r->getKind(),
                'createdAt' => $r->getCreatedAt()->format(DATE_ATOM),
                'username' => $user->getUsername(),
                'discord' => self::discord($user->getDiscordUsername(), $user->isDiscordInGuild(), $user->isDiscordMember(), $user->isDiscordFriend()),
                'character' => ['id' => $character->getId(), 'pseudo' => $character->getPseudo(), 'class' => $character->getClass(), 'sex' => $character->getDisplaySex()],
                // Les fiches libres à ce pseudo : plusieurs si le registre l'a en double, aucune si un
                // autre compte l'a prise entre-temps.
                'sheets' => $sheets,
                'blacklisted' => $this->isBlacklisted($character->getPseudo(), $character->getAnkamaPseudo()),
            ];
        }, $requests);
    }

    /** @return list<array{id: int, recruitedAt: string, archivedAt: ?string, recruiter: ?string, rank: string}> */
    private function sheetsOf(MembershipRequest $request): array
    {
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT c.id, c.recruited_at, c.archived_at, c.is_archived, rec.pseudo AS recruiter, r.name AS rank
            FROM characters asked
            JOIN characters c ON c.id = asked.id OR (LOWER(TRIM(c.pseudo)) = LOWER(TRIM(asked.pseudo)) AND c.is_archived = asked.is_archived)
            JOIN ranks r ON r.id = c.rank_id
            LEFT JOIN characters rec ON rec.id = c.recruiter_id
            WHERE asked.id = ? AND NOT EXISTS (SELECT 1 FROM "user" u WHERE u.character_id = c.id)
            ORDER BY c.id
        SQL, [$request->getCharacter()->getId()]);

        return array_map(fn (array $c) => [
            'id' => (int) $c['id'],
            'recruitedAt' => substr($c['recruited_at'], 0, 10),
            'archivedAt' => $c['is_archived'] && $c['archived_at'] !== null ? substr($c['archived_at'], 0, 10) : null,
            'recruiter' => $c['recruiter'],
            'rank' => $c['rank'],
        ], $rows);
    }

    /** Reliés depuis peu, tout seuls (rôle Discord) ou par un enrôleur, et qui le sont toujours. */
    private function recentlyLinked(): array
    {
        $rows = $this->db->fetchAllAssociative(sprintf(<<<'SQL'
            SELECT * FROM (
              SELECT DISTINCT ON (u.id) u.id AS user_id, u.username, u.discord_username, u.discord_in_guild, u.discord_is_member, u.discord_is_friend,
                     c.id, c.pseudo, c.class, c.sex, c.is_archived, e.occurred_at, e.payload, a.pseudo AS actor
              FROM guild_event e
              JOIN "user" u ON u.character_id = e.character_id AND u.id = CAST(e.payload->>'userId' AS int)
              JOIN characters c ON c.id = e.character_id
              LEFT JOIN "user" au ON au.id = e.actor_user_id
              LEFT JOIN characters a ON a.id = au.character_id
              WHERE e.type = :type AND e.occurred_at > CAST(:now AS timestamp) - INTERVAL '%s'
              ORDER BY u.id, e.occurred_at DESC
            ) l ORDER BY occurred_at DESC
        SQL, self::RECENT), ['type' => GuildEvent::ACCOUNT_LINKED, 'now' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')]);

        return array_map(fn (array $r) => [
            'userId' => (int) $r['user_id'],
            'username' => $r['username'],
            'linkedAt' => (new \DateTimeImmutable($r['occurred_at']))->format(DATE_ATOM),
            'by' => (json_decode($r['payload'], true)['request'] ?? false) ? $r['actor'] : null,
            'former' => (bool) $r['is_archived'],
            'discord' => self::discord($r['discord_username'], $r['discord_in_guild'], $r['discord_is_member'], $r['discord_is_friend']),
            'character' => self::character($r),
        ], $rows);
    }

    /** Les voyageurs de Tylezia qui cherchent une guilde. Ceux de la blacklist n'apparaissent pas. */
    private function travelers(): array
    {
        return array_values(array_filter(
            $this->travelerRows('c.seeks_guild AND EXISTS (SELECT 1 FROM "user" x WHERE x.character_id = c.id)', []),
            fn (array $t) => !$this->isBlacklisted($t['pseudo'], $t['ankamaPseudo']),
        ));
    }

    /** @param array<string, mixed> $params */
    private function travelerRows(string $where, array $params): array
    {
        $rows = $this->db->fetchAllAssociative(<<<SQL
            SELECT c.id, c.pseudo, c.class, c.sex, c.ankama_pseudo, c.seeks_guild, p.level, u.id AS user_id, u.username, u.created_at,
                   u.discord_username, u.discord_in_guild, u.discord_is_member, u.discord_is_friend
            FROM all_characters c
            LEFT JOIN "user" u ON u.character_id = c.id
            LEFT JOIN played_character_profile p ON p.character_id = c.id
            WHERE c.circle = 'EXTERIEUR' AND c.server = 'TYLEZIA' AND NOT c.is_archived AND $where
            ORDER BY u.created_at DESC NULLS LAST, c.id DESC
        SQL, $params);

        return array_map(fn (array $r) => self::character($r) + [
            'ankamaPseudo' => $r['ankama_pseudo'],
            'level' => $r['level'] !== null ? (int) $r['level'] : null,
            'seeksGuild' => (bool) $r['seeks_guild'],
            'username' => $r['username'],
            'joinedSite' => $r['created_at'] !== null ? substr($r['created_at'], 0, 10) : null,
            'discord' => self::discord($r['discord_username'], $r['discord_in_guild'], $r['discord_is_member'], $r['discord_is_friend']),
        ], $rows);
    }

    /** Les comptes au statut Ami, avec leur passé dans la guilde s'il est connu. */
    private function friends(): array
    {
        $candidates = $this->em->createQueryBuilder()->select('u')->from(User::class, 'u')
            ->where('u.discordIsFriend = true OR u.forcedStatus = :friend')->setParameter('friend', MemberStatus::Friend)
            ->getQuery()->getResult();
        $friends = [];
        foreach ($candidates as $user) {
            if ($this->access->statusOf($user) !== MemberStatus::Friend) {
                continue;
            }
            $character = $this->characters->of($user);
            $former = $character?->isInGuild() ? $character : null;
            $friends[] = [
                'userId' => $user->getId(),
                'username' => $user->getUsername(),
                'forced' => $user->getForcedStatus() === MemberStatus::Friend,
                'discord' => self::discord($user->getDiscordUsername(), $user->isDiscordInGuild(), $user->isDiscordMember(), $user->isDiscordFriend()),
                'character' => $character !== null ? ['id' => $character->getId(), 'pseudo' => $character->getPseudo(), 'class' => $character->getClass(), 'sex' => $character->getDisplaySex()] : null,
                'since' => $former?->getRecruitedAt()?->format('Y-m'),
                'until' => $former?->getArchivedAt()?->format('Y-m'),
                'rank' => $former?->getRank()?->getName(),
                'server' => $character?->getServer(),
            ];
        }
        usort($friends, fn (array $a, array $b) => strcasecmp($a['character']['pseudo'] ?? $a['username'], $b['character']['pseudo'] ?? $b['username']));

        return $friends;
    }

    /** @throws DoorsError */
    private function pending(int $id): MembershipRequest
    {
        $request = $this->em->find(MembershipRequest::class, $id, LockMode::PESSIMISTIC_WRITE) ?? throw new DoorsError('Demande introuvable.', 404);
        $this->em->refresh($request);
        if ($request->getState() !== MembershipRequest::PENDING) {
            throw new DoorsError('Un autre enrôleur a déjà répondu à cette demande.');
        }

        return $request;
    }

    private function isBlacklisted(string $pseudo, ?string $ankamaPseudo): bool
    {
        return $this->blacklist->matchesPseudo($pseudo) || ($ankamaPseudo !== null && $this->blacklist->matchesAnkamaPseudo($ankamaPseudo));
    }

    private function levelOf(int $characterId): ?int
    {
        $level = $this->db->fetchOne('SELECT level FROM played_character_profile WHERE character_id = ?', [$characterId]);

        return $level === false || $level === null ? null : (int) $level;
    }

    private static function character(array $row): array
    {
        return ['id' => (int) $row['id'], 'pseudo' => $row['pseudo'], 'class' => $row['class'], 'sex' => Characters::displaySexOf($row['sex'] !== null ? (int) $row['sex'] : null, (int) $row['id'])];
    }

    /** @return array{username: string, inGuild: ?bool, isMember: ?bool, isFriend: ?bool}|null */
    private static function discord(?string $username, ?bool $inGuild, ?bool $isMember, ?bool $isFriend): ?array
    {
        return $username === null ? null : ['username' => $username, 'inGuild' => $inGuild, 'isMember' => $isMember, 'isFriend' => $isFriend];
    }
}
