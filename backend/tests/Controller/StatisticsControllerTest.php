<?php

namespace App\Tests\Controller;

use App\Entity\Characters;
use App\Entity\Ranks;
use App\Entity\User;
use App\Service\AppSettings;
use App\Tests\DatabaseTestCase;

/**
 * GET /statistics : accès, paramètres (anciens et combinés) et nouvelles clés.
 */
class StatisticsControllerTest extends DatabaseTestCase
{
    private Ranks $gardien;
    private Characters $alice;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $neophyte = $this->makeRank('Néophyte', 1);
        $this->gardien = $this->makeRank('Gardien', 122);
        $enroleur = $this->makeRank('Enroleur', null, false, true);
        $this->alice = $this->makeCharacter('Alice', $enroleur, '2020-01-01');
        $bob = $this->makeCharacter('Bob', $enroleur, '2021-01-01');
        $this->makeCharacter('GardienAlice', $this->gardien, '-200 days', $this->alice);
        $this->makeCharacter('GardienBob', $this->gardien, '-300 days', $bob);
        $this->makeCharacter('NeoAlice', $neophyte, '-3 days', $this->alice);
        $this->em->flush();
        $this->member = $this->makeUser('membre', ['ROLE_USER'], $bob);
        $this->em->flush();
    }

    private function get(string $query = '', ?User $user = null): array
    {
        return $this->requestAs($user ?? $this->member, 'GET', '/statistics' . ($query ? "?{$query}" : ''));
    }

    public function testAnonymousIsRejected(): void
    {
        $this->client->request('GET', '/statistics');
        $this->assertResponseStatusCodeSame(401);
    }

    public function testMemberGetsEveryKey(): void
    {
        $body = $this->get();

        $this->assertResponseIsSuccessful();
        foreach ([
            'totalCharacters', 'totalCharactersIncludingMules', 'bootyCounts', 'classDistribution', 'classCounts',
            'recruiterPerformance', 'memberRolesDistribution', 'medianSeniorityDays', 'records', 'flows',
            'activeMembersTotal', 'recruitmentAccess',
        ] as $key) {
            $this->assertArrayHasKey($key, $body);
        }
        $this->assertSame(5, $body['totalCharacters']);
        $this->assertCount(12, $body['flows']['months']);
        $this->assertNull($body['recruitmentAccess'], 'un simple membre n\'a pas le tableau du recrutement');
    }

    public function testLegacyByRoleCallIgnoresTheRecruiter(): void
    {
        $roleId = $this->gardien->getId();
        $legacy = $this->get("filter=byRole&roleId={$roleId}&recruiterId={$this->alice->getId()}");

        $this->assertSame(2, $legacy['totalCharacters'], 'ancien sélecteur exclusif : seul le rang compte');
        $this->assertSame(['Gardien' => 2], $legacy['memberRolesDistribution']);
    }

    public function testLegacyGlobalCallIgnoresBothIds(): void
    {
        $body = $this->get("filter=global&roleId={$this->gardien->getId()}");

        $this->assertSame(5, $body['totalCharacters']);
    }

    public function testRoleAndRecruiterCombineWithoutFilter(): void
    {
        $body = $this->get("roleId={$this->gardien->getId()}&recruiterId={$this->alice->getId()}");

        $this->assertSame(1, $body['totalCharacters']);
        $this->assertSame(5, $body['activeMembersTotal']);
    }

    public function testRecruiterFilterNarrowsTheFlows(): void
    {
        $body = $this->get("filter=byRecruiter&recruiterId={$this->alice->getId()}");

        $this->assertSame(2, $body['totalCharacters']);
        $this->assertSame(2, array_sum(array_column($body['flows']['months'], 'arrivals')), 'GardienAlice et NeoAlice, pas les recrues de Bob');
    }

    public function testInvalidParametersAreRejected(): void
    {
        $this->get('roleId=abc');
        $this->assertResponseStatusCodeSame(400);

        $this->get('startDate=31/12/2026');
        $this->assertResponseStatusCodeSame(400);
    }

    public function testRecruitmentAccessFollowsTheSetting(): void
    {
        $enroleur = $this->makeUser('enroleur', ['ROLE_ADMIN'], $this->alice);
        $owner = $this->makeUser('meneur', ['ROLE_OWNERS']);
        $this->em->flush();
        $settings = static::getContainer()->get(AppSettings::class);

        $settings->set(AppSettings::RECRUITMENT_ADMIN_SCOPE, AppSettings::SCOPE_NONE);
        $this->assertNull($this->get('', $enroleur)['recruitmentAccess']);
        $this->assertSame('all', $this->get('', $owner)['recruitmentAccess']);

        $settings->set(AppSettings::RECRUITMENT_ADMIN_SCOPE, AppSettings::SCOPE_OWN);
        $this->assertSame('own', $this->get('', $enroleur)['recruitmentAccess']);

        $settings->set(AppSettings::RECRUITMENT_ADMIN_SCOPE, AppSettings::SCOPE_ALL);
        $this->assertSame('all', $this->get('', $enroleur)['recruitmentAccess']);
    }
}
