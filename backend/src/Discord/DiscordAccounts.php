<?php

namespace App\Discord;

use App\Entity\Characters;
use App\Entity\GuildEvent;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Relier, délier et rafraîchir le Discord d'un compte (lot 08, spec § 5). Un Discord ne se
 * relie qu'à un seul compte ; on ne délie pas un compte sans mot de passe (il ne pourrait plus
 * se connecter). Les liaisons et déliaisons sont journalisées quand le compte a un personnage.
 */
class DiscordAccounts
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserRepository $users,
    ) {
    }

    public function findLinked(DiscordIdentity $identity): ?User
    {
        return $this->users->findOneBy(['discordId' => $identity->id]);
    }

    /** Pseudo, nom affiché, avatar et appartenance au serveur, à chaque connexion ou liaison. */
    public function refresh(User $user, DiscordIdentity $identity): void
    {
        $user->setDiscordUsername(mb_substr($identity->username, 0, 64))
            ->setDiscordGlobalName($identity->globalName !== null ? mb_substr($identity->globalName, 0, 64) : null)
            ->setDiscordAvatar($identity->avatar !== null ? mb_substr($identity->avatar, 0, 64) : null)
            ->setDiscordInGuild($identity->inGuild)
            ->setDiscordCheckedAt(new \DateTimeImmutable());
        // Lot 16 : si Discord n'a pas répondu, les anciennes valeurs restent.
        if ($identity->isMember !== null || $identity->isFriend !== null) {
            $user->setDiscordRoles($identity->isMember ?? $user->isDiscordMember() ?? false, $identity->isFriend ?? $user->isDiscordFriend() ?? false);
        }
    }

    /** @throws DiscordConflict */
    public function link(User $user, DiscordIdentity $identity, ?User $actor = null): void
    {
        $owner = $this->findLinked($identity);
        if ($owner !== null && $owner->getId() !== $user->getId()) {
            throw new DiscordConflict(DiscordConflict::TAKEN, 'taken');
        }
        if ($user->getDiscordId() !== null && $user->getDiscordId() !== $identity->id) {
            throw new DiscordConflict(DiscordConflict::OTHER_DISCORD, 'other');
        }
        $isNew = $user->getDiscordId() === null;
        $user->setDiscordId($identity->id);
        if ($isNew) {
            $user->setDiscordLinkedAt(new \DateTimeImmutable());
        }
        $this->refresh($user, $identity);
        if ($isNew) {
            $this->log(GuildEvent::DISCORD_LINKED, $user, $actor ?? $user);
        }
        $this->em->flush();
    }

    /** @throws DiscordConflict */
    public function unlink(User $user, User $actor): void
    {
        if ($user->getDiscordId() === null) {
            return;
        }
        if (!$user->hasPassword()) {
            throw new DiscordConflict(DiscordConflict::NO_PASSWORD, 'no_password');
        }
        $username = $user->getDiscordUsername();
        $user->setDiscordId(null)->setDiscordUsername(null)->setDiscordGlobalName(null)->setDiscordAvatar(null)
            ->setDiscordLinkedAt(null)->setDiscordInGuild(null)->setDiscordCheckedAt(null)->clearDiscordRoles();
        $this->log(GuildEvent::DISCORD_UNLINKED, $user, $actor, ['username' => $username]);
        $this->em->flush();
    }

    private function log(string $type, User $user, User $actor, array $payload = []): void
    {
        $character = $user->getCharacterId() !== null ? $this->em->find(Characters::class, $user->getCharacterId()) : null;
        if ($character === null) {
            return;
        }
        $payload += ['username' => $user->getDiscordUsername()];
        if ($actor->getId() !== $user->getId()) {
            $payload['byLead'] = true;
        }
        $this->em->persist((new GuildEvent($type, $character))->setActor($actor)->setPayload($payload));
    }
}
