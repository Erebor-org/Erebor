<?php

namespace App\Tests\Controller;

use App\Tests\DatabaseTestCase;

class DashboardControllerTest extends DatabaseTestCase
{
    public function testMembersGetTheDashboardWithoutAdminBlocks(): void
    {
        $member = $this->makeCharacter('Membre', $this->makeRank('Néophyte', 1), '-3 days');
        $this->em->flush();
        $user = $this->makeUser('membre', ['ROLE_USER'], $member);
        $this->em->flush();

        $body = $this->requestAs($user, 'GET', '/dashboard/home');

        $this->assertResponseIsSuccessful();
        $this->assertSame(1, $body['counters']['active']['value']);
        $this->assertCount(12, $body['monthly']);
        $this->assertSame('Membre', $body['myProgress']['pseudo']);
        $this->assertSame(['position' => 1, 'total' => 1, 'topPercent' => 100, 'placesGained' => null], $body['mySeniority']);
        $this->assertArrayHasKey('rate', $body['retention61']);
        $this->assertSame('joined', $body['movements'][0]['type']);
        $this->assertSame([], $body['recentPromotions']);
        $this->assertNull($body['admin'], 'les blocs de gestion ne sortent pas du serveur pour un simple membre');
    }

    public function testMembersGetTheRanksLadderAndTheCouncil(): void
    {
        $neophyte = $this->makeRank('Néophyte', 1);
        $this->makeRank('Gardien', 122);
        $roi = $this->makeRank('Vieux roi', null, true, true);
        $member = $this->makeCharacter('Membre', $neophyte, '-3 days');
        $this->makeCharacter('Vorgan', $roi, '-200 days');
        $this->em->flush();
        $user = $this->makeUser('membre', ['ROLE_USER'], $member);
        $this->em->flush();

        $body = $this->requestAs($user, 'GET', '/dashboard/home');

        $this->assertResponseIsSuccessful();
        $this->assertSame(['Néophyte', 'Gardien'], array_column($body['ranksLadder'], 'name'));
        $this->assertSame([1, 1], array_column($body['ranksLadder'], 'memberCount'), 'Vorgan compte au rang Gardien (200 jours)');
        $this->assertSame([['rank' => 'Vieux roi', 'lead' => true, 'recruiter' => true, 'members' => [
            ['characterId' => $body['council'][0]['members'][0]['characterId'], 'pseudo' => 'Vorgan', 'class' => 'Iop', 'sex' => $body['council'][0]['members'][0]['characterId'] % 2 === 1 ? 0 : 1],
        ]]], $body['council']);
        $this->assertNull($body['admin'], 'un simple membre n\'obtient toujours pas les blocs de gestion');
    }

    public function testAdminsAlsoGetManagementBlocks(): void
    {
        $this->makeCharacter('Recrue', $this->makeRank('Néophyte', 1), '-3 days');
        $admin = $this->makeUser('enroleur', ['ROLE_ADMIN']);
        $this->em->flush();

        $body = $this->requestAs($admin, 'GET', '/dashboard/home');

        $this->assertResponseIsSuccessful();
        $this->assertSame([], $body['admin']['ghost']['nominees'], 'la manche du mois est ouverte d\'office');
        $this->assertSame(1, $body['admin']['ghost']['eligibleVoters']);
        $this->assertSame('Recrue', $body['admin']['freshRecruits'][0]['pseudo']);
    }

    public function testActivityPagesAreBounded(): void
    {
        $rank = $this->makeRank('Néophyte', 1);
        for ($i = 1; $i <= 3; $i++) {
            $last = $this->makeCharacter("M$i", $rank, "-$i days");
        }
        $this->em->flush();
        $user = $this->makeUser('membre', ['ROLE_USER'], $last);
        $this->em->flush();

        $body = $this->requestAs($user, 'GET', '/dashboard/activity?limit=2&offset=0');
        $this->assertSame(['M1', 'M2'], array_column($body['items'], 'pseudo'));
        $this->assertTrue($body['hasMore']);

        $body = $this->requestAs($user, 'GET', '/dashboard/activity?limit=2&offset=2');
        $this->assertSame(['M3'], array_column($body['items'], 'pseudo'));
        $this->assertFalse($body['hasMore']);

        $body = $this->requestAs($user, 'GET', '/dashboard/activity?kind=promotions');
        $this->assertSame([], $body['items']);

        $this->requestAs($user, 'GET', '/dashboard/activity?kind=nimportequoi');
        $this->assertResponseStatusCodeSame(400);
    }

    public function testAnonymousIsRejected(): void
    {
        $this->client->request('GET', '/dashboard/home');
        $this->assertResponseStatusCodeSame(401);
    }
}
