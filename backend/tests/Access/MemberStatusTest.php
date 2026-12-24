<?php

namespace App\Tests\Access;

use App\Entity\Characters;
use App\Entity\User;
use App\Member\MemberStatus;
use App\Security\MemberAccess;
use App\Service\AppSettings;
use App\Tests\DatabaseTestCase;

/** Lot 16, § 3 : le statut d'un compte, son ordre de calcul, et ce que les deux réglages ouvrent. */
class MemberStatusTest extends DatabaseTestCase
{
    private function account(string $name, ?Characters $character = null, array $roles = ['ROLE_USER']): User
    {
        $this->em->flush();
        $user = $this->makeUser($name, $roles, $character);
        $this->em->flush();

        return $user;
    }

    private function outsider(string $pseudo): Characters
    {
        $character = Characters::outsider($pseudo, 'iop');
        $this->em->persist($character);
        $this->em->flush();

        return $character;
    }

    private function status(User $user): MemberStatus
    {
        return static::getContainer()->get(MemberAccess::class)->statusOf($user);
    }

    public function testTheThreeStatusesInOrder(): void
    {
        $rank = $this->makeRank('Néophyte', 0);
        $active = $this->makeCharacter('Actif', $rank);
        $left = $this->makeCharacter('Parti', $rank)->setIsArchived(true);

        $member = $this->account('actif', $active)->setDiscordRoles(false, true);
        $this->assertSame(MemberStatus::Member, $this->status($member), 'le personnage passe avant le rôle Discord');
        $this->assertSame(MemberStatus::Friend, $this->status($this->account('parti', $left)->setDiscordRoles(false, true)));
        $this->assertSame(MemberStatus::Traveler, $this->status($this->account('dehors', $this->outsider('Dehors'))));
        $this->assertSame(MemberStatus::Traveler, $this->status($this->account('sans-rien')->setDiscordRoles(true, false)), 'le rôle « membre » seul ne donne pas accès : il faut une fiche');
        $this->assertSame(MemberStatus::Member, $this->status($this->account('gestion', null, ['ROLE_ADMIN'])), 'un rôle de gestion garde l\'accès');
        $this->assertSame(MemberStatus::Traveler, $this->status($this->account('animatrice', null, ['ROLE_ANIMATEUR'])));
    }

    public function testForcedStatus(): void
    {
        $former = $this->account('parti', $this->makeCharacter('Parti', $this->makeRank('Néophyte', 0))->setIsArchived(true));
        $former->setForcedStatus(MemberStatus::Friend);
        $this->assertSame(MemberStatus::Friend, $this->status($former));
        $former->setDiscordRoles(false, true)->setForcedStatus(MemberStatus::Traveler);
        $this->assertSame(MemberStatus::Traveler, $this->status($former), 'le choix du Meneur passe avant Discord');
        $former->setForcedStatus(null);
        $this->assertSame(MemberStatus::Friend, $this->status($former));

        $member = $this->account('actif', $this->makeCharacter('Actif', $this->em->getRepository(\App\Entity\Ranks::class)->findOneBy([])));
        $member->setForcedStatus(MemberStatus::Traveler);
        $this->assertSame(MemberStatus::Member, $this->status($member), 'forcer ne ferme pas la porte à un membre actif');

        $this->expectException(\InvalidArgumentException::class);
        $member->setForcedStatus(MemberStatus::Member);
    }

    public function testRolesFollowTheStatus(): void
    {
        $fresh = (new User())->setUsername('neuf')->setRoles(['ROLE_USER']);
        $this->assertSame(['ROLE_VOYAGEUR'], $fresh->getRoles(), 'fermé tant que le statut n\'est pas calculé');
        $this->assertSame(['ROLE_USER'], $fresh->getStoredRoles());

        $animator = $this->account('animatrice', null, ['ROLE_ANIMATEUR']);
        $this->status($animator);
        $this->assertSame(['ROLE_VOYAGEUR'], $animator->getRoles(), 'partie, elle n\'anime plus');
        $this->assertSame(['ROLE_ANIMATEUR', 'ROLE_USER'], $animator->getStoredRoles(), 'le rôle choisi reste enregistré');
    }

    public function testBothSettingsAreOffAndOpenOnlyTheAccountItself(): void
    {
        $settings = static::getContainer()->get(AppSettings::class);
        $this->assertFalse($settings->get(AppSettings::OPEN_TO_FRIENDS));
        $this->assertFalse($settings->get(AppSettings::OPEN_TO_TRAVELERS));

        $traveler = $this->account('dehors', $this->outsider('Dehors'));
        $friend = $this->account('ami')->setDiscordRoles(false, true);
        $this->em->flush();

        $profile = $this->requestAs($traveler, 'GET', '/user/profile');
        $this->assertSame(['key' => 'VOYAGEUR', 'label' => 'Voyageur', 'short' => 'Voyageur', 'open' => false], $profile['status']);
        $this->assertFalse($profile['member']);
        $this->assertSame(['ROLE_VOYAGEUR'], $profile['roles']);
        $this->assertSame(['Dehors', 'EXTERIEUR', 'TYLEZIA', null, null, null], [
            $profile['character']['pseudo'], $profile['character']['circle'], $profile['character']['server'],
            $profile['character']['rank'], $profile['character']['recruitedAt'], $profile['character']['ankamaPseudo'],
        ], 'son propre personnage, sans les lignes du registre');

        static::getContainer()->get(AppSettings::class)->set(AppSettings::OPEN_TO_FRIENDS, true);
        $profile = $this->requestAs($friend, 'GET', '/user/profile');
        $this->assertSame(['key' => 'AMI', 'label' => 'Ami de la Montagne', 'short' => 'Ami', 'open' => true], $profile['status']);
        $this->assertSame('not_member', $this->requestAs($traveler, 'GET', '/characters/')['error'], 'l\'autre réglage reste coupé');
        $this->requestAs($friend, 'GET', '/characters/');
        $this->assertSame(403, $this->client->getResponse()->getStatusCode(), 'ouvert aux amis, mais pas le registre');
    }
}
