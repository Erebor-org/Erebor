<?php

namespace App\Member;

use App\Discord\DiscordAccounts;
use App\Discord\DiscordIdentity;
use App\Entity\Characters;
use App\Entity\GuildEvent;
use App\Entity\Member\MembershipRequest;
use App\Entity\Member\PlayedCharacterProfile;
use App\Entity\User;
use App\Notification\RecruitmentNotifier;
use App\Registre\PseudoRegistry;
use App\Repository\BlacklistRepository;
use App\Repository\UserRepository;
use App\Validation\MemberFields;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lot 16, § 4 et 5 : entrer sur le site. Trois chemins : « Je suis dans la guilde » et « J'ai quitté
 * la guilde » retrouvent une fiche du registre, « Je découvre le site » crée un personnage extérieur.
 *
 * Relier une fiche est immédiat quand Discord prouve qui l'on est (rôle « membre » pour une fiche
 * active, rôle des anciens pour une fiche archivée). Sinon, une demande part chez les enrôleurs.
 *
 * Qui entre est soit un nouveau venu (`$account` nul : son compte est créé ici, avec son Discord ou un
 * mot de passe), soit un compte déjà connecté qui n'a pas encore de fiche.
 */
final class EntryService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly AllCharacters $characters,
        private readonly PseudoRegistry $pseudos,
        private readonly BlacklistRepository $blacklist,
        private readonly DiscordAccounts $discord,
        private readonly RecruitmentNotifier $notifier,
    ) {
    }

    /**
     * @return array{pseudo: string, class: string, sex: int, since: ?string, until: ?string, direct: bool}
     *
     * @throws EntryError
     */
    public function search(string $kind, mixed $pseudo, ?User $account, ?DiscordIdentity $identity): array
    {
        [$character, $sure] = $this->sheet($kind, $pseudo);

        return [
            'pseudo' => $character->getPseudo(),
            'class' => $character->getClass(),
            'sex' => $character->getDisplaySex(),
            'since' => $character->getRecruitedAt()?->format('Y-m'),
            'until' => $character->getArchivedAt()?->format('Y-m'),
            // Vrai : relié tout de suite. Faux : un enrôleur vérifiera.
            'direct' => $sure && $this->proven($kind, $account, $identity),
        ];
    }

    /**
     * Relie la fiche, ou dépose la demande.
     *
     * @return User le compte, créé au besoin
     *
     * @throws EntryError
     */
    public function link(string $kind, mixed $pseudo, ?User $account, ?DiscordIdentity $identity, ?string $username = null, ?string $passwordHash = null): User
    {
        $this->assertCanEnter($account, false);

        return $this->atomically(function () use ($kind, $pseudo, $account, $identity, $username, $passwordHash): User {
            [$character, $sure] = $this->sheet($kind, $pseudo, lock: true);
            $direct = $sure && $this->proven($kind, $account, $identity);
            $user = $account ?? $this->newAccount($username ?? $character->getPseudo(), $identity, $passwordHash);
            if ($direct) {
                $this->attach($user, $character);
                $this->em->flush();
                // Au journal, pour que « Les portes » montre qui est entré tout seul et permette de délier.
                $this->em->persist(GuildEvent::account(GuildEvent::ACCOUNT_LINKED, $user, $character)->setActor($user));
                $this->em->flush();
                $account === null
                    ? $this->notifier->accountCreated($user, $character)
                    : $this->notifier->accountLinked($user, $character);

                return $user;
            }
            $request = new MembershipRequest($user, $character, $kind);
            $this->em->persist($request);
            $this->em->flush();
            $this->notifier->membershipRequested($request);

            return $user;
        });
    }

    /**
     * Crée le personnage d'un voyageur ou d'un ami. Aucun message Discord : il n'entre pas dans la guilde.
     *
     * @param array<string, mixed> $data pseudo, server, class, sex, level, seeksGuild, ankamaPseudo
     *
     * @throws EntryError
     */
    public function create(array $data, ?User $account, ?DiscordIdentity $identity): User
    {
        $this->assertCanEnter($account, true);

        ['pseudo' => $pseudo, 'class' => $class, 'server' => $server, 'sex' => $sex, 'level' => $level, 'seeks' => $seeks, 'ankama' => $ankama] = $this->fields($data, $account, $identity);

        return $this->atomically(function () use ($pseudo, $class, $server, $sex, $level, $seeks, $ankama, $account, $identity): User {
            $character = Characters::outsider($pseudo, $class, $server)->setSex($sex)->setSeeksGuild($seeks);
            if ($ankama !== null) {
                $character->setAnkamaPseudo($ankama);
            }
            $this->em->persist($character);
            if ($level !== null) {
                $this->em->persist(PlayedCharacterProfile::forCharacter($character)->setLevel($level));
            }
            $user = $account ?? $this->newAccount($pseudo, $identity, null);
            $this->em->flush();
            $user->setCharacterId($character->getId());
            $this->em->flush();

            return $user;
        }, EntryError::pseudoTaken($pseudo, false));
    }

    /**
     * Un voyageur ou un ami change son personnage depuis « Mon profil ». Une fiche du registre ne se
     * change pas ici : elle appartient à la guilde.
     *
     * @param array<string, mixed> $data les mêmes champs qu'à la création
     *
     * @throws EntryError
     */
    public function update(User $user, array $data): void
    {
        $character = $this->characters->of($user);
        if ($character === null || $character->isInGuild()) {
            throw EntryError::inRegistry();
        }
        $f = $this->fields($data, $user, null, $character);
        $this->atomically(function () use ($character, $f): User|null {
            // Dans cet ordre : la base refuse « cherche une guilde » hors de Tylezia.
            $character->setSeeksGuild(false)->moveToServer($f['server'])->setSeeksGuild($f['seeks'])
                ->setPseudo($f['pseudo'])->setClass($f['class'])->setSex($f['sex'])->setAnkamaPseudo($f['ankama']);
            $profile = $this->em->getRepository(PlayedCharacterProfile::class)->findOneBy(['character' => $character]);
            if ($profile === null && $f['level'] !== null) {
                $this->em->persist($profile = PlayedCharacterProfile::forCharacter($character));
            }
            $profile?->setLevel($f['level']);
            $this->em->flush();

            return null;
        }, EntryError::pseudoTaken($f['pseudo'], false));
    }

    /**
     * Relie un compte à sa fiche de la guilde. Son personnage extérieur, s'il en avait un, est gardé
     * sans compte et archivé : son pseudo ne bloque plus personne.
     */
    public function attach(User $user, Characters $character): void
    {
        $this->detach($user);
        $user->setCharacterId($character->getId());
    }

    /** Le compte perd son personnage. Un extérieur est archivé avec : son pseudo ne bloque plus personne. */
    public function detach(User $user): void
    {
        $previous = $this->characters->of($user);
        if ($previous !== null && !$previous->isInGuild()) {
            $previous->setSeeksGuild(false)->setIsArchived(true);
        }
        $user->setCharacterId(null);
    }

    /**
     * Les champs d'un personnage extérieur, vérifiés : saisie, blacklist, pseudo libre sur Tylezia.
     *
     * @param array<string, mixed> $data
     * @return array{pseudo: string, class: string, server: string, sex: ?int, level: ?int, seeks: bool, ankama: ?string}
     *
     * @throws EntryError
     */
    private function fields(array $data, ?User $account, ?DiscordIdentity $identity, ?Characters $current = null): array
    {
        $pseudo = MemberFields::text($data['pseudo'] ?? null) ?? throw EntryError::invalid('Écris ton pseudo en jeu.');
        $class = MemberFields::className($data['class'] ?? null) ?? throw EntryError::invalid('Choisis ta classe.');
        $server = $data['server'] ?? Characters::SERVER_TYLEZIA;
        if (!in_array($server, [Characters::SERVER_TYLEZIA, Characters::SERVER_OTHER], true)) {
            throw EntryError::invalid('Choisis ton serveur.');
        }
        $sex = $data['sex'] ?? null;
        if (!in_array($sex, [null, 0, 1], true)) {
            throw EntryError::invalid('Cette apparence n\'existe pas.');
        }
        $level = $data['level'] ?? null;
        if ($level !== null && (!is_int($level) || $level < HelpVocabulary::LEVEL_MIN || $level > HelpVocabulary::LEVEL_MAX)) {
            throw EntryError::invalid(sprintf('Le niveau va de %d à %d.', HelpVocabulary::LEVEL_MIN, HelpVocabulary::LEVEL_MAX));
        }
        $tylezia = $server === Characters::SERVER_TYLEZIA;
        $seeks = ($data['seeksGuild'] ?? false) === true;
        if ($seeks && !$tylezia) {
            throw EntryError::invalid('Erebor recrute seulement sur Tylezia.');
        }
        // Gardé seulement si la personne cherche une guilde.
        $ankama = $seeks ? (MemberFields::text($data['ankamaPseudo'] ?? null) ?? throw EntryError::invalid('Écris ton pseudo Ankama : les enrôleurs en ont besoin.')) : null;

        if ($this->blacklist->matchesPseudo($pseudo) || ($ankama !== null && $this->blacklist->matchesAnkamaPseudo($ankama))) {
            $this->notifier->entryRefused($pseudo, $ankama, $account, $identity);
            throw EntryError::refused();
        }
        if ($tylezia && ($found = $this->pseudos->find($pseudo, ['character' => $current?->getId()])) !== null) {
            throw EntryError::pseudoTaken($found['pseudo'], $found['circle'] === Characters::CIRCLE_GUILD);
        }

        return ['pseudo' => $pseudo, 'class' => $class, 'server' => $server, 'sex' => $sex, 'level' => $level, 'seeks' => $seeks, 'ankama' => $ankama];
    }

    /**
     * La fiche libre à ce pseudo exact : active pour un membre, archivée pour un ancien. Le registre a
     * des pseudos en double : dans ce cas la fiche n'est pas sûre, et un enrôleur vérifie toujours.
     *
     * @return array{0: Characters, 1: bool}
     *
     * @throws EntryError
     */
    private function sheet(string $kind, mixed $pseudo, bool $lock = false): array
    {
        if (!in_array($kind, [MembershipRequest::KIND_MEMBER, MembershipRequest::KIND_FORMER], true)) {
            throw EntryError::invalid('Dis-nous d\'abord si tu es dans la guilde ou si tu l\'as quittée.');
        }
        $pseudo = MemberFields::text($pseudo) ?? throw EntryError::invalid('Écris ton pseudo.');
        $rows = $this->em->getConnection()->fetchFirstColumn(<<<'SQL'
            SELECT c.id FROM all_characters c
            WHERE c.circle = 'GUILDE' AND LOWER(TRIM(c.pseudo)) = LOWER(:pseudo) AND c.is_archived = :archived
              AND NOT EXISTS (SELECT 1 FROM "user" u WHERE u.character_id = c.id)
            ORDER BY c.id
        SQL . ($lock ? ' FOR UPDATE OF c' : ''), [
            'pseudo' => $pseudo,
            'archived' => $kind === MembershipRequest::KIND_FORMER ? 'true' : 'false',
        ]);
        $character = $rows === [] ? null : $this->em->find(Characters::class, (int) $rows[0]);
        if ($character === null || $this->blacklist->matchesPseudo($pseudo) || $this->blacklist->matchesAnkamaPseudo((string) $character->getAnkamaPseudo())) {
            throw EntryError::notFound();
        }

        return [$character, count($rows) === 1];
    }

    private function proven(string $kind, ?User $account, ?DiscordIdentity $identity): bool
    {
        return $kind === MembershipRequest::KIND_MEMBER
            ? ($account?->isDiscordMember() ?? $identity?->isMember) === true
            : ($account?->isDiscordFriend() ?? $identity?->isFriend) === true;
    }

    /** @throws EntryError */
    private function assertCanEnter(?User $account, bool $creating): void
    {
        if ($account === null) {
            return;
        }
        $character = $this->characters->of($account);
        if ($character !== null && ($creating || $character->isInGuild())) {
            throw EntryError::already();
        }
        if ($this->em->getRepository(MembershipRequest::class)->findOneBy(['user' => $account, 'state' => MembershipRequest::PENDING]) !== null) {
            throw EntryError::pending();
        }
    }

    /** @throws EntryError */
    private function newAccount(string $username, ?DiscordIdentity $identity, ?string $passwordHash): User
    {
        if ($identity === null && $passwordHash === null) {
            throw new \LogicException('Un compte se crée avec Discord ou avec un mot de passe.');
        }
        $user = (new User())->setCreatedAt(new \DateTimeImmutable());
        $user->setRank('user');
        $user->setRoles(['ROLE_USER']);
        if ($passwordHash !== null) {
            if ($this->users->findOneBy(['username' => $username]) !== null) {
                throw EntryError::usernameTaken();
            }
            $user->setUsername($username)->setPassword($passwordHash);
        } else {
            if ($this->discord->findLinked($identity) !== null) {
                throw EntryError::discordTaken();
            }
            $user->setUsername($this->freeUsername($username))->setDiscordId($identity->id)->setDiscordLinkedAt(new \DateTimeImmutable());
            $this->discord->refresh($user, $identity);
        }
        $this->em->persist($user);

        return $user;
    }

    /** L'identifiant d'un compte Discord : son pseudo en jeu, suivi d'un numéro s'il est déjà pris. */
    private function freeUsername(string $pseudo): string
    {
        $base = mb_substr((string) preg_replace('/\s+/u', '', $pseudo), 0, 200);
        $base = mb_strlen($base) < 3 ? $base . '-erebor' : $base;
        $username = $base;
        for ($n = 2; $this->users->findOneBy(['username' => $username]) !== null; ++$n) {
            $username = $base . $n;
        }

        return $username;
    }

    /**
     * Tout ou rien. Deux envois en même temps (double clic, deux onglets) : le second bute sur une
     * contrainte unique, et reçoit une réponse lisible.
     *
     * @template T
     * @param callable(): T $write
     * @return T
     */
    private function atomically(callable $write, ?EntryError $onConflict = null): mixed
    {
        try {
            return $this->em->wrapInTransaction($write);
        } catch (UniqueConstraintViolationException $e) {
            throw match (true) {
                str_contains($e->getMessage(), 'uniq_membership_request_pending') => EntryError::pending(),
                str_contains($e->getMessage(), 'uniq_outsider_pseudo') && $onConflict !== null => $onConflict,
                default => EntryError::already(),
            };
        }
    }
}
