<?php

namespace App\Tests\Entraide;

use App\Entity\User;

/**
 * L'annuaire et « Je peux aider » (spec 09, § 7) : membres actifs seulement, jamais le
 * lecteur, filtres Maintenant / Ce soir (horloge : lundi 11 h à Paris, créneau MATIN), aucun
 * ID Discord, et « Proposer un passage » soumis à la limite de 5 demandes.
 */
class DirectoryApiTest extends EntraideApiTestCase
{
    private User $me;
    private User $bob;
    private User $carol;
    private User $dave;
    private User $gone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = $this->member('Siisko')->setDiscordId(self::DISCORD_ID);
        $this->bob = $this->member('Bob', 199)->setDiscordId(self::OTHER_DISCORD_ID);
        $this->carol = $this->member('Carol', 150);
        $this->dave = $this->member('Dave', 180);
        $this->gone = $this->member('Gone');
        $this->main($this->gone)->setIsArchived(true);
        $this->em->flush();
    }

    public function testDungeonGroupsActiveMembersByRelation(): void
    {
        $this->dungeonStatus($this->me, self::VORTEX, 'CARRY');
        $this->dungeonStatus($this->bob, self::VORTEX, 'CARRY');
        $this->dungeonStatus($this->carol, self::VORTEX, 'CHERCHE');
        $this->dungeonStatus($this->dave, self::VORTEX, 'PARTANT');
        $this->dungeonStatus($this->gone, self::VORTEX, 'CARRY');
        $this->target($this->carol, self::SUCCES_VORTEX);
        $this->available($this->bob, 0, 'SOIR');
        $this->available($this->carol, 0, 'MATIN');
        $this->available($this->carol, 2, 'SOIR');
        $open = $this->dungeonRequest($this->carol);

        $all = $this->requestAs($this->me, 'GET', '/directory/dungeons/' . self::VORTEX);
        $this->assertStatus(200);
        $this->assertNoDiscordId();
        $this->assertSame('Œil de Vortex', $all['dungeon']['name']);
        $this->assertSame('/img/donjons/3000.png', $all['dungeon']['image']);
        $this->assertSame(['Bob'], array_column($all['carry'], 'pseudo'), 'Ni moi, ni le membre archivé.');
        $this->assertSame(['Dave'], array_column($all['partant'], 'pseudo'));
        $this->assertSame(['Carol'], array_column($all['cherche'], 'pseudo'));
        $this->assertSame([['id' => self::SUCCES_VORTEX, 'name' => 'Trio']], $all['cherche'][0]['targets']);
        $this->assertTrue($all['carry'][0]['availableTonight']);
        $this->assertFalse($all['carry'][0]['availableNow']);
        $this->assertTrue($all['cherche'][0]['availableNow']);
        $this->assertSame('Souvent là le soir : lun.', $all['carry'][0]['availabilitySummary']);
        $this->assertSame(['id' => $open->getId(), 'isMine' => false], ['id' => $all['openRequest']['id'], 'isMine' => $all['openRequest']['isMine']]);
        $this->assertSame('Carol', $all['openRequest']['author']['pseudo']);

        $tonight = $this->requestAs($this->me, 'GET', '/directory/dungeons/' . self::VORTEX . '?when=TONIGHT');
        $this->assertSame([['Bob'], [], []], [array_column($tonight['carry'], 'pseudo'), $tonight['partant'], $tonight['cherche']]);
        $now = $this->requestAs($this->me, 'GET', '/directory/dungeons/' . self::VORTEX . '?when=NOW');
        $this->assertSame([[], ['Carol']], [$now['carry'], array_column($now['cherche'], 'pseudo')]);

        $this->requestAs($this->me, 'GET', '/directory/dungeons/123456');
        $this->assertStatus(404);
    }

    public function testAchievementListsTargetingMembersAndCarriers(): void
    {
        $this->target($this->carol, self::SUCCES_VORTEX);
        $this->target($this->dave, self::SUCCES_VORTEX);
        $this->target($this->gone, self::SUCCES_VORTEX);
        $this->target($this->me, self::SUCCES_VORTEX);
        $this->dungeonStatus($this->dave, self::VORTEX, 'PARTANT');
        $this->dungeonStatus($this->bob, self::VORTEX, 'CARRY');

        $view = $this->requestAs($this->me, 'GET', '/directory/achievements/' . self::SUCCES_VORTEX);
        $this->assertStatus(200);
        $this->assertSame('Trio', $view['achievement']['name']);
        $this->assertSame(self::VORTEX, $view['dungeon']['id']);
        $this->assertSame(['Dave', 'Carol'], array_column($view['targeting'], 'pseudo'), 'Du plus haut niveau au plus bas.');
        $this->assertSame(['PARTANT', null], array_column($view['targeting'], 'dungeonStatus'));
        $this->assertSame(['Bob'], array_column($view['carry'], 'pseudo'));
        $this->assertNull($view['openRequest']);

        $counts = $this->requestAs($this->me, 'GET', '/directory/counts');
        $this->assertSame([self::SUCCES_VORTEX => 2], $counts['achievements'], 'Ni moi, ni le membre archivé.');
        $this->assertSame([self::VORTEX => 2], $counts['dungeonTargets']);
    }

    public function testJobKeepsEachMembersBestCharacterAtTheLevel(): void
    {
        $mule = $this->mule($this->bob, 'Bobette', 120);
        $archivedMule = $this->mule($this->dave, 'Rangée', 200);
        $archivedMule->setIsArchived(true);
        $this->em->flush();
        $this->job($this->bob, self::COSTUMAGE, 160);
        $this->job($this->bob, self::COSTUMAGE, 200, $mule);
        $this->job($this->carol, self::COSTUMAGE, 120);
        $this->job($this->dave, self::COSTUMAGE, 200, $archivedMule);
        $this->job($this->gone, self::COSTUMAGE, 200);
        $this->job($this->me, self::COSTUMAGE, 200);

        $view = $this->requestAs($this->me, 'GET', '/directory/jobs/' . self::COSTUMAGE . '?minLevel=150');
        $this->assertStatus(200);
        $this->assertSame('/img/metiers/27.png', $view['job']['image']);
        $this->assertSame(['Bob'], array_column($view['items'], 'pseudo'));
        $this->assertSame(200, $view['items'][0]['jobLevel']);
        $this->assertSame(['type' => 'mule', 'id' => $mule->getId(), 'pseudo' => 'Bobette', 'class' => $mule->getClass(), 'sex' => $mule->getDisplaySex()], $view['items'][0]['jobCharacter']);

        $all = $this->requestAs($this->me, 'GET', '/directory/jobs/' . self::COSTUMAGE);
        $this->assertSame(['Bob', 'Carol'], array_column($all['items'], 'pseudo'));
        $this->assertSame([], $this->requestAs($this->me, 'GET', '/directory/jobs/' . self::COSTUMAGE . '?when=TONIGHT')['items']);

        $counts = $this->requestAs($this->me, 'GET', '/directory/counts');
        $this->assertSame([self::COSTUMAGE => 2], $counts['jobs']);
    }

    public function testPopularDungeonsCountActiveMembers(): void
    {
        $this->dungeonStatus($this->bob, self::BOUFTOU, 'CARRY');
        $this->dungeonStatus($this->carol, self::BOUFTOU, 'CHERCHE');
        $this->dungeonStatus($this->dave, self::VORTEX, 'CARRY');
        $this->dungeonStatus($this->gone, self::VORTEX, 'CARRY');
        $this->dungeonStatus($this->gone, self::BOUFTOU, 'CARRY');

        $popular = $this->requestAs($this->me, 'GET', '/directory/dungeons/popular');
        $this->assertStatus(200);
        $this->assertSame([[self::BOUFTOU, 2], [self::VORTEX, 1]], array_map(fn ($d) => [$d['id'], $d['members']], $popular['items']));
        $this->assertSame('Cour du Bouftou Royal', $popular['items'][0]['name']);
    }

    public function testCanHelpBuildsTheFourBlocks(): void
    {
        $this->dungeonStatus($this->me, self::VORTEX, 'CARRY');
        $this->dungeonStatus($this->me, self::BOUFTOU, 'PARTANT');
        $this->tag($this->me, 'HELP_OFFER', 'CRAFT');
        $this->tag($this->me, 'HELP_OFFER', 'FORGEMAGIE');
        $this->available($this->me, 0, 'SOIR');

        $this->dungeonStatus($this->carol, self::VORTEX, 'CHERCHE');
        $this->dungeonStatus($this->gone, self::VORTEX, 'CHERCHE');
        $carolsRequest = $this->dungeonRequest($this->carol, ['when' => 'ASAP']);
        $this->target($this->dave, self::SUCCES_BOUFTOU);
        $this->target($this->bob, self::SUCCES_BOUFTOU);
        $this->target($this->bob, self::SUCCES_VORTEX);
        $this->tag($this->dave, 'HELP_NEED', 'CRAFT');
        $this->tag($this->dave, 'HELP_NEED', 'KAMAS');
        $this->tag($this->bob, 'HELP_NEED', 'KAMAS');
        $this->available($this->bob, 0, 'SOIR');

        $view = $this->requestAs($this->me, 'GET', '/directory/can-help');
        $this->assertStatus(200);
        $this->assertNoDiscordId();
        $this->assertSame([$carolsRequest->getId()], array_column($view['requests'], 'id'));
        $this->assertSame('Tu fais passer ce donjon', $view['requests'][0]['match']);

        $this->assertCount(1, $view['seek']);
        $this->assertSame(self::VORTEX, $view['seek'][0]['dungeon']['id']);
        $this->assertSame(['Carol'], array_column($view['seek'][0]['members'], 'pseudo'));
        $this->assertSame($carolsRequest->getId(), $view['seek'][0]['members'][0]['openRequestId']);

        $this->assertSame(['Duo', 'Trio'], array_map(fn ($a) => $a['achievement']['name'], $view['achievements']), 'Tri par nombre de membres.');
        $this->assertSame(['Bob', 'Dave'], array_column($view['achievements'][0]['members'], 'pseudo'));
        $this->assertSame('PARTANT', $view['achievements'][0]['myRelation']);

        $this->assertSame(['Dave'], array_column($view['needs'], 'pseudo'));
        $this->assertSame([['code' => 'CRAFT', 'label' => 'Craft d\'objets']], $view['needs'][0]['codes']);

        $this->assertSame(1, $view['me']['carry']);
        $this->assertSame(1, $view['me']['partant']);
        $this->assertSame(['CRAFT', 'FORGEMAGIE'], array_column($view['me']['helpOffer'], 'code'));
        $this->assertSame('Souvent là le soir : lun.', $view['me']['availabilitySummary']);

        $tonight = $this->requestAs($this->me, 'GET', '/directory/can-help?when=TONIGHT');
        $this->assertSame([[], [], ['Bob'], []], [
            $tonight['requests'],
            $tonight['seek'],
            array_column($tonight['achievements'][0]['members'] ?? [], 'pseudo'),
            $tonight['needs'],
        ]);
    }

    public function testOfferPassageCreatesTheRequestAndInvitations(): void
    {
        $this->dungeonStatus($this->me, self::VORTEX, 'CARRY');
        $this->dungeonStatus($this->carol, self::VORTEX, 'CHERCHE');

        $this->requestAs($this->me, 'POST', '/directory/offer-passage', ['dungeonId' => self::VORTEX, 'userIds' => []]);
        $this->assertStatus(400);
        $this->requestAs($this->me, 'POST', '/directory/offer-passage', ['userIds' => [$this->carol->getId()]]);
        $this->assertStatus(400);

        $created = $this->requestAs($this->me, 'POST', '/directory/offer-passage', ['dungeonId' => self::VORTEX, 'userIds' => [$this->carol->getId(), $this->dave->getId()]]);
        $this->assertStatus(201);
        $this->assertNoDiscordId();
        $this->assertSame(['PASSAGE'], array_column($created['tags'], 'code'));
        $this->assertSame(['accepted' => 0, 'total' => 2], $created['slots']);
        $this->assertSame('MANUELLE', $created['acceptance']);
        $this->assertSame('ASAP', $created['when']['mode']);
        $this->assertSame(['Carol', 'Dave'], array_column($created['applications']['invited'], 'pseudo'));
        $this->assertSame([$created['id']], array_column($this->requestAs($this->carol, 'GET', '/me/help-requests')['invitations'], 'id'));

        for ($i = 0; $i < 4; ++$i) {
            $this->requestAs($this->me, 'POST', '/help-requests', ['type' => 'DONJON', 'dungeonId' => self::BOUFTOU, 'tags' => ['MEME_NIVEAU'], 'slots' => 2, 'minLevel' => 0, 'acceptance' => 'AUTO', 'when' => 'ASAP']);
            $this->assertStatus(201);
        }
        $refusal = $this->requestAs($this->me, 'POST', '/directory/offer-passage', ['dungeonId' => self::VORTEX, 'userIds' => [$this->carol->getId()]]);
        $this->assertStatus(422);
        $this->assertSame('limit_reached', $refusal['error']);
        $this->assertSame(5, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM help_request'));
    }

    public function testMatchingMembersOnTheAuthorsRequest(): void
    {
        $this->dungeonStatus($this->bob, self::VORTEX, 'PARTANT');
        $this->dungeonStatus($this->carol, self::VORTEX, 'CARRY');
        $this->dungeonStatus($this->gone, self::VORTEX, 'CARRY');
        $this->target($this->dave, self::SUCCES_VORTEX);
        $this->available($this->bob, 4, 'SOIR');
        $request = $this->datedRequest($this->me, '2026-12-18 21:00', ['achievementIds' => [self::SUCCES_VORTEX], 'tags' => ['SUCCES'], 'acceptance' => 'MANUELLE']);
        $this->service->invite($request->getId(), $this->me, $this->dave->getId(), null);

        $view = $this->requestAs($this->me, 'GET', '/help-requests/' . $request->getId());
        $this->assertSame('vendredi soir', $view['slotLabel']);
        $this->assertSame(['Bob', 'Carol', 'Dave'], array_column($view['matchingMembers'], 'pseudo'), 'Dispo au créneau, puis relations les plus fortes.');
        $this->assertSame([true, false, false], array_column($view['matchingMembers'], 'available'));
        $this->assertSame([false, false, true], array_column($view['matchingMembers'], 'invited'));
        $this->assertSame('PARTANT', $view['matchingMembers'][0]['relation']['dungeon']);
        $this->assertSame(['Trio'], $view['matchingMembers'][2]['relation']['targets']);

        $this->service->join($request->getId(), $this->carol, []);
        $view = $this->requestAs($this->me, 'GET', '/help-requests/' . $request->getId());
        $this->assertSame(['Bob', 'Dave'], array_column($view['matchingMembers'], 'pseudo'), 'Un inscrit n\'est plus proposé.');
    }
}
