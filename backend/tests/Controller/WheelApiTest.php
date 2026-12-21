<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Perf\QueryTimer;
use App\Taverne\Reward\RewardService;
use App\Taverne\TaverneVocabulary as V;
use App\Tests\Taverne\TaverneTestCase;
use App\Wheel\WheelClassStuffs;
use App\Wheel\WheelMembers;

/**
 * La roue des membres (spec 11, § 4.1) : GET /roues/membres, les principaux actifs sans rien de
 * privé, leur apparence, leur couronne et l'allure de leur rang d'ancienneté ; scellé pendant
 * une partie d'Erebordle.
 */
class WheelApiTest extends TaverneTestCase
{
    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        // Les rangs : Néophyte (1 jour, créé par TaverneTestCase), Gardien (130 jours), un rang de lead.
        $this->makeRank('Gardien', 130);
        $this->makeRank('Main du roi', null, true);
        $this->em->flush();
        $this->player = $this->member('Kaelith', '-200 days');
    }

    private function status(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    /** @return array<string, array<string, mixed>> par pseudo */
    private function byPseudo(array $body): array
    {
        return array_column($body['members'], null, 'pseudo');
    }

    public function testTheMembersAreTheActiveMainsWithNothingPrivate(): void
    {
        $archived = $this->member('Oxalis');
        $this->db->executeStatement('UPDATE characters SET is_archived = true WHERE id = ?', [$archived->getCharacterId()]);
        $this->makeMule('Mulette', $this->em->find(\App\Entity\Characters::class, $this->player->getCharacterId()));
        $unlinked = $this->makeCharacter('Galadrin', $this->em->getReference(\App\Entity\Ranks::class, $this->rank->getId()), '-10 days');
        $this->em->flush();
        $this->db->executeStatement('UPDATE characters SET sex = 1, class = ? WHERE id = ?', ['Sadida', $unlinked->getId()]);

        $body = $this->requestAs($this->player, 'GET', '/roues/membres');
        $this->assertSame(200, $this->status());
        $this->assertSame(['members', 'ranks'], array_keys($body));
        $members = $this->byPseudo($body);
        $this->assertSame(['Kaelith', 'Galadrin'], array_keys($members), 'ni archivé, ni mule, ni fondateur archivé');

        $kaelith = $members['Kaelith'];
        $this->assertSame(['characterId', 'pseudo', 'class', 'breedId', 'sex', 'rank', 'appearance', 'rankLook', 'crown'], array_keys($kaelith));
        $this->assertSame(['skin', 'title', 'ornament'], array_keys($kaelith['appearance']));
        $json = json_encode($body);
        foreach (['#0000', 'ankama', 'note', 'discord', 'recruited', 'userId', 'mule'] as $private) {
            $this->assertStringNotContainsStringIgnoringCase($private, $json, $private);
        }

        $galadrin = $members['Galadrin'];
        $this->assertNull($galadrin['appearance'], 'pas de compte relié');
        $this->assertSame(['sadida', 10, 1], [$galadrin['class'], $galadrin['breedId'], $galadrin['sex']]);
        $this->assertSame(['id' => $this->rank->getId(), 'name' => 'Néophyte'], $galadrin['rank']);

        $this->assertSame(['Néophyte', 'Gardien', 'Main du roi'], array_column($body['ranks'], 'name'));
        $this->assertSame(['id', 'name', 'description'], array_keys($body['ranks'][0]));
    }

    public function testTheRankLookFollowsSeniorityAndTheDisplayedSex(): void
    {
        $neo = $this->member('Ysolde', '-3 days');
        $this->db->executeStatement('UPDATE characters SET sex = 1 WHERE id IN (?, ?)', [$this->player->getCharacterId(), $neo->getCharacterId()]);

        $members = $this->byPseudo($this->requestAs($this->player, 'GET', '/roues/membres'));
        // 200 jours : Gardien (le rang enregistré reste Néophyte), accordé au féminin.
        $this->assertSame(['title' => 'Gardienne', 'ornament' => 23], $members['Kaelith']['rankLook']);
        $this->assertSame('Néophyte', $members['Kaelith']['rank']['name'], 'le rang enregistré ne change pas');
        $this->assertSame(['title' => 'Néophyte', 'ornament' => 1], $members['Ysolde']['rankLook'], 'Néophyte n\'a pas de féminin');

        $this->db->executeStatement('UPDATE characters SET sex = 0 WHERE id = ?', [$this->player->getCharacterId()]);
        $members = $this->byPseudo($this->requestAs($this->player, 'GET', '/roues/membres'));
        $this->assertSame(['title' => 'Gardien', 'ornament' => 23], $members['Kaelith']['rankLook']);

        // Un rang sans récompense RANG_* (ici le seul seuil atteint s'appelle autrement) : null.
        $this->assertNull(WheelMembers::rankLook('Main du roi', 0));
        $this->assertNull(WheelMembers::rankLook(null, 1));
        $ladder = [['name' => 'Gardien', 'days' => 130], ['name' => 'Néophyte', 'days' => 1]];
        $this->assertSame('Néophyte', WheelMembers::seniorityRank($ladder, 0), 'au moins un jour');
        $this->assertSame('Gardien', WheelMembers::seniorityRank($ladder, 130));
        $this->assertNull(WheelMembers::seniorityRank([['name' => 'Gardien', 'days' => 130]], 12));
    }

    public function testTheEquippedLookAndTheCrownAreSent(): void
    {
        static::getContainer()->get(RewardService::class)->grant($this->player->getId(), 'RANG_NEOPHYTE');
        $this->requestAs($this->player, 'PUT', '/me/appearance', ['ornamentCode' => 'RANG_NEOPHYTE', 'ladderHidden' => true]);
        $this->assertSame(200, $this->status());
        $this->db->executeStatement(
            "INSERT INTO season_champion (season, rank, user_id, character_id, renown, closed_at) VALUES ('2026-11', 1, ?, ?, 500, now())",
            [$this->player->getId(), $this->player->getCharacterId()],
        );

        $kaelith = $this->byPseudo($this->requestAs($this->player, 'GET', '/roues/membres'))['Kaelith'];
        $this->assertSame(1, $kaelith['appearance']['ornament'], 'l\'ornement équipé, même masqué des classements');
        $this->assertNull($kaelith['appearance']['title']);
        $this->assertNotNull($kaelith['appearance']['skin'], 'la pose par défaut de sa classe');
        $this->assertSame(['rank' => 1, 'season' => '2026-11'], $kaelith['crown']);
    }

    public function testAccountRequiredAndSealedDuringErebordle(): void
    {
        $this->client->request('GET', '/roues/membres');
        $this->assertSame(401, $this->status());

        $other = $this->member('Bardrum');
        $this->setPuzzle(V::EREBORDLE, V::LEVEL_NORMAL, $other->getCharacterId());
        $this->requestAs($this->player, 'POST', '/taverne/erebordle/daily/guess', ['value' => 'Kaelith']);
        $this->assertSame(200, $this->status());
        $this->assertSame(['error' => 'sealed', 'message' => 'Les registres sont scellés le temps de ta partie.'], $this->requestAs($this->player, 'GET', '/roues/membres'));
        $this->assertSame(423, $this->status());
        $this->requestAs($other, 'GET', '/roues/membres');
        $this->assertSame(200, $this->status(), 'un autre membre n\'est pas scellé');
    }

    public function testTheQueryCountDoesNotGrowWithTheMembers(): void
    {
        $service = static::getContainer()->get(WheelMembers::class);
        $timer = static::getContainer()->get(QueryTimer::class);
        $this->member('Bardrum');
        $service->list(); // les couronnes partent en cache

        $timer->reset();
        $this->assertCount(2, $service->list()['members']);
        $few = $timer->summary()['sqlQueries'];

        for ($i = 0; $i < 28; $i++) {
            $this->member('Membre' . $i);
        }
        $timer->reset();
        $this->assertCount(30, $service->list()['members']);
        $this->assertSame($few, $timer->summary()['sqlQueries']);
        $this->assertLessThanOrEqual(3, $few);
    }

    /** Un profil d'entraide pour un principal ou une mule ; le lien devient son stuff mis en avant (lot 08.1). */
    private function profile(?int $characterId, ?int $muleId, ?int $level, array $elements, ?string $url, string $label = 'Mon stuff'): int
    {
        $id = (int) $this->db->fetchOne(
            'INSERT INTO played_character_profile (character_id, mule_id, level, elements, updated_at) VALUES (?, ?, ?, ?, NOW()) RETURNING id',
            [$characterId, $muleId, $level, json_encode($elements)],
        );
        if ($url !== null) {
            $this->stuff($id, $label, $url, true, 0);
        }

        return $id;
    }

    private function stuff(int $profileId, string $label, string $url, bool $featured, int $position): void
    {
        $this->db->executeStatement(
            'INSERT INTO played_character_stuff (profile_id, label, url, is_featured, position, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
            [$profileId, $label, $url, $featured, $position],
            [\Doctrine\DBAL\ParameterType::INTEGER, \Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ParameterType::BOOLEAN, \Doctrine\DBAL\ParameterType::INTEGER],
        );
    }

    public function testTheClassSheetCountsTheGuildAndListsSixFeaturedStuffsAtMost(): void
    {
        $iops = [];
        $profiles = [];
        foreach (['Aldo', 'Bryn', 'Cael', 'Dara', 'Eryn', 'Fael', 'Gwen'] as $i => $pseudo) {
            $iops[$pseudo] = $this->member($pseudo);
            $profiles[$pseudo] = $this->profile($iops[$pseudo]->getCharacterId(), null, 190 + $i, ['TERRE', 'FEU'], 'https://www.dofusbook.net/fr/equipement/' . $i, $pseudo === 'Fael' ? 'PvM Feu 200' : 'Mon stuff');
        }
        // Lot 08.1 : seul le stuff mis en avant compte ; d-bk.net est un lien Dofusbook.
        $this->stuff($profiles['Gwen'], 'XP sagesse', 'https://d-bk.net/fr/d/pas-en-avant', false, 1);
        // Le joueur (Iop) n'a pas de Dofusbook ; un archivé, un lien hors Dofusbook et une mule Crâ.
        $archived = $this->member('Oxalis');
        $this->profile($archived->getCharacterId(), null, 200, ['AIR'], 'https://www.dofusbook.net/fr/equipement/archive');
        $this->db->executeStatement('UPDATE characters SET is_archived = true WHERE id = ?', [$archived->getCharacterId()]);
        $odd = $this->member('Hessa');
        $this->profile($odd->getCharacterId(), null, 120, [], 'http://example.org/stuff');
        $main = $this->em->find(\App\Entity\Characters::class, $this->player->getCharacterId());
        $mule = $this->makeMule('Mulette', $main);
        $this->em->flush();
        $this->profile(null, $mule->getId(), 150, ['EAU'], 'https://d-bk.net/fr/d/mule');

        $body = $this->requestAs($this->player, 'GET', '/roues/classes/8/stuffs');
        $this->assertSame(200, $this->status());
        $this->assertSame(['count', 'stuffs'], array_keys($body));
        $this->assertSame(9, $body['count'], 'Kaelith, les 7, Hessa : pas l\'archivé');
        $this->assertCount(WheelClassStuffs::MAX_STUFFS, $body['stuffs']);
        $this->assertSame(['Gwen', 'Fael', 'Eryn', 'Dara', 'Cael', 'Bryn'], array_column($body['stuffs'], 'pseudo'), 'du plus haut niveau au plus bas');
        $gwen = $body['stuffs'][0];
        $this->assertSame(['characterId', 'pseudo', 'mule', 'level', 'element', 'label', 'url'], array_keys($gwen));
        $this->assertSame([$iops['Gwen']->getCharacterId(), false, 196, 'terre', 'Terre et Feu · niveau 196'], [$gwen['characterId'], $gwen['mule'], $gwen['level'], $gwen['element'], $gwen['label']]);
        $this->assertSame('PvM Feu 200', $body['stuffs'][1]['label'], 'le nom du stuff, sauf « Mon stuff »');
        $json = json_encode($body);
        foreach (['#0000', 'ankama', 'discord', 'example.org', 'archive', 'Oxalis', 'pas-en-avant', 'XP sagesse'] as $private) {
            $this->assertStringNotContainsStringIgnoringCase($private, $json, $private);
        }

        // Les mules comptent et montrent leur stuff.
        $cra = $this->requestAs($this->player, 'GET', '/roues/classes/9/stuffs');
        $this->assertSame(1, $cra['count']);
        $this->assertSame([['characterId' => $this->player->getCharacterId(), 'pseudo' => 'Mulette', 'mule' => true, 'level' => 150, 'element' => 'eau', 'label' => 'Eau · niveau 150', 'url' => 'https://d-bk.net/fr/d/mule']], $cra['stuffs']);

        $this->requestAs($this->player, 'GET', '/roues/classes/19/stuffs');
        $this->assertSame(404, $this->status(), 'pas de classe 19');
        $this->assertSame(['count' => 0, 'stuffs' => []], $this->requestAs($this->player, 'GET', '/roues/classes/21/stuffs'));
    }

    public function testTheClassSheetNeedsAnAccountAndIsSealedDuringErebordle(): void
    {
        $this->client->request('GET', '/roues/classes/8/stuffs');
        $this->assertSame(401, $this->status());

        $other = $this->member('Bardrum');
        $this->setPuzzle(V::EREBORDLE, V::LEVEL_NORMAL, $other->getCharacterId());
        $this->requestAs($this->player, 'POST', '/taverne/erebordle/daily/guess', ['value' => 'Kaelith']);
        $this->assertSame(['error' => 'sealed', 'message' => 'Les registres sont scellés le temps de ta partie.'], $this->requestAs($this->player, 'GET', '/roues/classes/8/stuffs'));
        $this->assertSame(423, $this->status());
    }
}
