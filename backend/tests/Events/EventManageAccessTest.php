<?php

namespace App\Tests\Events;

use App\Events\EventManagers;
use App\Security\Voter\CommunityEventVoter;
use App\Tests\DatabaseTestCase;
use App\Tests\Support\HttpRecorder;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

/**
 * Lot 12, étape 1c : le rôle Animateur et le voter EVENT_MANAGE (spec 12, § 7).
 * Gérer = ROLE_ANIMATEUR ou ROLE_SUPER_ADMIN (donc OWNERS et DAMS) ; un ROLE_ADMIN seul, non.
 * La page Utilisateurs donne la case Animateur sans toucher au rôle principal, et l'annonce.
 */
class EventManageAccessTest extends DatabaseTestCase
{
    /** @return iterable<string, array{list<string>, bool}> */
    public static function roles(): iterable
    {
        yield 'membre' => [['ROLE_USER'], false];
        yield 'enrôleur (ROLE_ADMIN seul)' => [['ROLE_ADMIN'], false];
        yield 'animateur seul' => [['ROLE_ANIMATEUR'], true];
        yield 'enrôleur et animateur' => [['ROLE_ADMIN', 'ROLE_ANIMATEUR'], true];
        yield 'table ronde' => [['ROLE_SUPER_ADMIN'], true];
        yield 'meneur' => [['ROLE_OWNERS'], true];
        yield 'dams' => [['ROLE_DAMS'], true];
    }

    /** @dataProvider roles */
    public function testVoter(array $roles, bool $expected): void
    {
        $user = $this->makeUser('u' . md5(implode($roles)), $roles);
        $this->em->flush();
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());

        $this->assertSame($expected, static::getContainer()->get(AccessDecisionManagerInterface::class)->decide($token, [CommunityEventVoter::MANAGE]));
        $this->assertSame($expected, static::getContainer()->get(EventManagers::class)->canManage($user));
    }

    public function testAnimatorInheritsNoAdministrationRole(): void
    {
        $user = $this->makeUser('animatrice', ['ROLE_ANIMATEUR']);
        $this->em->flush();
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        $decider = static::getContainer()->get(AccessDecisionManagerInterface::class);

        $this->assertFalse($decider->decide($token, ['ROLE_USER']), 'c\'est le statut qui donne ROLE_USER (lot 16)');
        $this->assertFalse($decider->decide($token, ['ROLE_ADMIN']));
        $this->assertFalse($decider->decide($token, ['ROLE_SUPER_ADMIN']));
    }

    public function testUsersPageGrantsAndAnnouncesTheAnimatorRole(): void
    {
        $owner = $this->makeUser('meneur', ['ROLE_OWNERS']);
        $bob = $this->makeUser('bob', ['ROLE_ADMIN']);
        $this->em->flush();
        HttpRecorder::reset();

        $this->requestAs($owner, 'PUT', "/admin/users/{$bob->getId()}", ['roles' => ['ROLE_ADMIN', 'ROLE_ANIMATEUR']]);
        $this->assertResponseIsSuccessful();
        $this->em->clear();
        $this->assertEqualsCanonicalizing(['ROLE_ADMIN', 'ROLE_ANIMATEUR', 'ROLE_USER'], $this->reload($bob->getId())->getStoredRoles());
        $sent = $this->sentTo('site_web');
        $this->assertCount(1, $sent);
        $this->assertSame("**meneur** a changé le rôle de **bob** :\nEnroleur → **Enroleur + Animateur**", $sent[0]['embeds'][0]['description']);

        // Changer le rôle principal en gardant la case : la case reste.
        HttpRecorder::reset();
        $this->requestAs($owner, 'PUT', "/admin/users/{$bob->getId()}", ['roles' => ['ROLE_USER', 'ROLE_ANIMATEUR']]);
        $this->em->clear();
        $this->assertEqualsCanonicalizing(['ROLE_ANIMATEUR', 'ROLE_USER'], $this->reload($bob->getId())->getStoredRoles());

        // Retirer la case : annoncé aussi.
        HttpRecorder::reset();
        $this->requestAs($owner, 'PUT', "/admin/users/{$bob->getId()}", ['roles' => ['ROLE_USER']]);
        $this->assertSame("**meneur** a changé le rôle de **bob** :\nUtilisateur + Animateur → **Utilisateur**", $this->sentTo('site_web')[0]['embeds'][0]['description']);
    }

    private function reload(int $id): \App\Entity\User
    {
        return $this->em->find(\App\Entity\User::class, $id);
    }

    /** @return list<array> */
    private function sentTo(string $channel): array
    {
        return HttpRecorder::sentTo('/webhook/' . $channel);
    }
}
