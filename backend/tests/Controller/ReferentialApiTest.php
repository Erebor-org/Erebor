<?php

namespace App\Tests\Controller;

use App\Dofus\DofusAssets;
use App\Dofusdb\DofusdbClient;
use App\Dofusdb\DofusdbSynchronizer;
use App\Dofusdb\ReferentialUpsert;
use App\Dofusdb\TaverneReferentials;
use App\Entity\User;
use App\Tests\DatabaseTestCase;
use App\Tests\Support\DofusdbReplay;

/** GET /referentials/* : réservé aux membres connectés, filtres, cache HTTP (spec 08, § 4). */
class ReferentialApiTest extends DatabaseTestCase
{
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $client = new DofusdbClient((new DofusdbReplay())->client(), 0);
        $db = $this->em->getConnection();
        (new DofusdbSynchronizer($this->em, $client, new DofusAssets(null), new TaverneReferentials($db, $client, new ReferentialUpsert($db), new DofusAssets(null))))
            ->run([DofusdbSynchronizer::JOBS, DofusdbSynchronizer::DUNGEONS, DofusdbSynchronizer::ACHIEVEMENTS], false, sys_get_temp_dir());
        $character = $this->makeCharacter('Membre', $this->makeRank('Néophyte', 0));
        $this->em->flush();
        $this->member = $this->makeUser('membre', ['ROLE_USER'], $character);
        $this->em->flush();
    }

    public function testAnonymousIsRefused(): void
    {
        foreach (['/referentials/jobs', '/referentials/dungeons', '/referentials/areas', '/referentials/dungeons/1/achievements'] as $uri) {
            $this->client->request('GET', $uri);
            $this->assertSame(401, $this->client->getResponse()->getStatusCode(), $uri);
        }
    }

    public function testJobs(): void
    {
        $jobs = $this->requestAs($this->member, 'GET', '/referentials/jobs');

        $this->assertResponseIsSuccessful();
        $this->assertCount(20, $jobs);
        $this->assertSame(['id' => 26, 'name' => 'Alchimiste', 'category' => 'RECOLTE', 'craftJobId' => null, 'position' => 1, 'icon' => '/img/metiers/26.png'], $jobs[0]);
        $joaillomage = array_values(array_filter($jobs, fn ($j) => $j['id'] === 63))[0];
        $this->assertSame(16, $joaillomage['craftJobId']);
    }

    public function testDungeonsAndFilters(): void
    {
        $all = $this->requestAs($this->member, 'GET', '/referentials/dungeons');
        $this->assertCount(132, $all, 'Par défaut, les donjons classiques.');
        $this->assertSame(40, count(array_filter($all, fn ($d) => $d['hasExpedition'])));
        $this->assertSame(580, array_sum(array_column($all, 'achievementCount')));

        $court = array_values(array_filter($all, fn ($d) => $d['id'] === 1))[0];
        $this->assertSame('Cour du Bouftou Royal', $court['name']);
        $this->assertSame('Astrub', $court['area']['name']);
        $this->assertSame(['id' => 147, 'name' => 'Bouftou Royal'], $court['boss']);
        $this->assertSame('/img/donjons/74.png', $court['image']);
        $araknas = array_values(array_filter($all, fn ($d) => $d['id'] === 96))[0];
        $this->assertNull($araknas['image']);
        $this->assertSame(0, $araknas['achievementCount']);

        $high = $this->requestAs($this->member, 'GET', '/referentials/dungeons?minLevel=191&maxLevel=200');
        $this->assertNotEmpty($high);
        foreach ($high as $d) {
            $this->assertGreaterThanOrEqual(191, $d['level']);
        }

        $search = $this->requestAs($this->member, 'GET', '/referentials/dungeons?q=bouftou');
        $this->assertContains('Cour du Bouftou Royal', array_column($search, 'name'));

        $areaId = $court['area']['id'];
        $inArea = $this->requestAs($this->member, 'GET', '/referentials/dungeons?area=' . $areaId);
        $this->assertSame([$areaId], array_values(array_unique(array_map(fn ($d) => $d['area']['id'], $inArea))));

        $expeditions = $this->requestAs($this->member, 'GET', '/referentials/dungeons?kind=EXPEDITION');
        $this->assertCount(60, $expeditions);

        foreach (['?minLevel=0', '?maxLevel=201', '?minLevel=abc', '?area=x', '?kind=PIRATE'] as $bad) {
            $this->requestAs($this->member, 'GET', '/referentials/dungeons' . $bad);
            $this->assertSame(400, $this->client->getResponse()->getStatusCode(), $bad);
        }
    }

    public function testAreas(): void
    {
        $areas = $this->requestAs($this->member, 'GET', '/referentials/areas');

        $this->assertContains('Astrub', array_column($areas, 'name'));
        $this->assertSame(132, array_sum(array_column($areas, 'dungeonCount')), 'Chaque donjon classique a sa zone.');
    }

    public function testAchievementsOfADungeon(): void
    {
        $achievements = $this->requestAs($this->member, 'GET', '/referentials/dungeons/90/achievements');

        $this->assertResponseIsSuccessful();
        $this->assertNotContains(33, array_column($achievements, 'id'), 'Pas de Victoire.');
        $duo = array_values(array_filter($achievements, fn ($a) => $a['id'] === 487))[0];
        $this->assertSame('Duo', $duo['name']);
        $this->assertSame('Kardorim (Duo)', $duo['fullName']);
        $this->assertSame(20, $duo['points']);

        $this->requestAs($this->member, 'GET', '/referentials/dungeons/999999/achievements');
        $this->assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    public function testEtagGivesNotModified(): void
    {
        $this->requestAs($this->member, 'GET', '/referentials/dungeons');
        $response = $this->client->getResponse();
        $etag = $response->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));

        $token = static::getContainer()->get(\Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface::class)->create($this->member);
        $this->client->request('GET', '/referentials/dungeons', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
            'HTTP_IF_NONE_MATCH' => $etag,
        ]);
        $this->assertSame(304, $this->client->getResponse()->getStatusCode());

        $this->client->request('GET', '/referentials/dungeons?minLevel=100', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
            'HTTP_IF_NONE_MATCH' => $etag,
        ]);
        $this->assertSame(200, $this->client->getResponse()->getStatusCode(), 'Un autre filtre a son propre ETag.');
    }
}
