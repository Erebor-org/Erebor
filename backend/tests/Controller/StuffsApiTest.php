<?php

namespace App\Tests\Controller;

use App\Entity\Characters;
use App\Entity\GuildEvent;
use App\Entity\Mule;
use App\Entity\User;
use App\Tests\DatabaseTestCase;

/**
 * Les stuffs et la bibliothèque du profil (lot 08.1, spec 08.1 § 3 et § 6) : les validations du
 * § 2, les droits (chez soi, ou la table ronde par /members/{id}/profile/*, notée dans la
 * chronique), le champ Dofusbook du parcours qui remplace le stuff mis en avant, et l'onglet
 * Stuffs de la fiche (ni archivés, ni pseudo Ankama).
 */
class StuffsApiTest extends DatabaseTestCase
{
    private Characters $main;
    private Mule $mule;
    private Mule $archivedMule;
    private User $member;
    private Characters $otherMain;
    private Mule $otherMule;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $rank = $this->makeRank('Néophyte', 0);
        $this->main = $this->makeCharacter('Siisko', $rank);
        $this->otherMain = $this->makeCharacter('Brakhar', $rank);
        $this->em->flush();
        $this->mule = $this->makeMule('Nyxelle', $this->main);
        $this->archivedMule = $this->makeMule('Ancienne', $this->main);
        $this->archivedMule->setIsArchived(true);
        $this->otherMule = $this->makeMule('Faramir', $this->otherMain);
        $this->member = $this->makeUser('siisko', ['ROLE_USER'], $this->main);
        $this->other = $this->makeUser('brakhar', ['ROLE_USER'], $this->otherMain);
        $this->em->flush();
    }

    public function testAnonymousIsRefused(): void
    {
        $id = $this->main->getId();
        foreach ([['PUT', "/me/played/character/$id/stuffs"], ['PUT', '/me/links'], ['GET', "/members/$id/stuffs"], ['PUT', "/members/$id/profile/links"]] as [$method, $uri]) {
            $this->client->request($method, $uri);
            $this->assertSame(401, $this->client->getResponse()->getStatusCode(), "$method $uri");
        }
    }

    public function testStuffsAreReplacedInOrderWithOneFeatured(): void
    {
        $uri = '/me/played/character/' . $this->main->getId() . '/stuffs';
        $saved = $this->requestAs($this->member, 'PUT', $uri, [
            ['label' => '  PvM   Air 200 ', 'url' => 'https://d-bk.net/fr/d/1AsiT'],
            ['label' => 'PvM Terre tank 200', 'url' => 'https://d-bk.net/fr/d/1NxL9', 'featured' => true],
            ['label' => 'XP sagesse 168', 'url' => 'https://www.dofusbook.net/fr/equipement/3'],
        ]);
        $this->assertResponseIsSuccessful();
        $this->assertSame(['PvM Air 200', 'PvM Terre tank 200', 'XP sagesse 168'], array_column($saved['stuffs'], 'label'));
        $this->assertSame([false, true, false], array_column($saved['stuffs'], 'featured'));
        $this->assertSame('https://d-bk.net/fr/d/1NxL9', $saved['dofusbookUrl']);

        // On change de stuff mis en avant (l'index unique partiel ne doit pas gêner), on en retire un.
        $ids = array_column($saved['stuffs'], 'id');
        $saved = $this->requestAs($this->member, 'PUT', $uri, [
            ['label' => 'XP sagesse 168', 'url' => 'https://www.dofusbook.net/fr/equipement/3', 'featured' => true],
            ['label' => 'PvM Air 200', 'url' => 'https://d-bk.net/fr/d/1AsiT'],
        ]);
        $this->assertResponseIsSuccessful();
        $this->assertSame([true, false], array_column($saved['stuffs'], 'featured'));
        $this->assertSame([$ids[2], $ids[0]], array_column($saved['stuffs'], 'id'), 'un lien déjà présent garde sa ligne');

        // Aucun mis en avant : le premier le devient.
        $saved = $this->requestAs($this->member, 'PUT', $uri, [['label' => 'Seul', 'url' => 'https://d-bk.net/fr/d/seul']]);
        $this->assertSame([true], array_column($saved['stuffs'], 'featured'));

        $me = $this->requestAs($this->member, 'GET', '/me/help-profile');
        $this->assertSame([['label' => 'Seul', 'url' => 'https://d-bk.net/fr/d/seul', 'featured' => true]], array_map(fn ($s) => array_diff_key($s, ['id' => 0]), $me['characters'][0]['stuffs']));
        $this->assertSame('https://d-bk.net/fr/d/seul', $me['characters'][0]['dofusbookUrl']);
        $this->assertSame([], $me['links']);
        $this->assertFalse($me['empty']);

        $this->requestAs($this->member, 'PUT', $uri, []);
        $this->assertResponseIsSuccessful();
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM played_character_stuff'));
    }

    public function testStuffValidations(): void
    {
        $uri = '/me/played/mule/' . $this->mule->getId() . '/stuffs';
        $ok = fn (int $i) => ['label' => "Stuff $i", 'url' => "https://d-bk.net/fr/d/$i"];
        $cases = [
            'domaine refusé' => [['label' => 'Skin', 'url' => 'https://barbofus.com/skins/1']],
            'http' => [['label' => 'Stuff', 'url' => 'http://www.dofusbook.net/fr/equipement/1']],
            'javascript' => [['label' => 'Stuff', 'url' => 'javascript:alert(1)']],
            'IP' => [['label' => 'Stuff', 'url' => 'https://192.168.1.10/fr/d/1']],
            'trop long' => [['label' => 'Stuff', 'url' => 'https://d-bk.net/' . str_repeat('a', 240)]],
            'sixième stuff' => array_map($ok, range(1, 6)),
            'deux mis en avant' => [$ok(1) + ['featured' => true], $ok(2) + ['featured' => true]],
            'nom vide' => [['label' => '   ', 'url' => 'https://d-bk.net/fr/d/1']],
            'nom trop long' => [['label' => str_repeat('é', 61), 'url' => 'https://d-bk.net/fr/d/1']],
            'pas une liste' => ['label' => 'Stuff', 'url' => 'https://d-bk.net/fr/d/1'],
            'featured non booléen' => [$ok(1) + ['featured' => 'oui']],
        ];
        foreach ($cases as $case => $body) {
            $error = $this->requestAs($this->member, 'PUT', $uri, $body);
            $this->assertResponseStatusCodeSame(400, $case);
            $this->assertNotEmpty($error['error'], $case);
        }
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM played_character_stuff'), 'rien n\'est écrit');

        // Cinq stuffs et un nom de 60 caractères : permis.
        $this->requestAs($this->member, 'PUT', $uri, array_merge(array_map($ok, range(1, 4)), [['label' => str_repeat('é', 60), 'url' => 'https://dofusbook.net/fr/d/5']]));
        $this->assertResponseIsSuccessful();
        $this->assertSame(5, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM played_character_stuff'));
    }

    public function testLinksAreReplacedAndTheSiteIsDeduced(): void
    {
        $saved = $this->requestAs($this->member, 'PUT', '/me/links', [
            ['label' => 'Ma collection', 'url' => 'https://www.dofuscollection.com/profil/siisko'],
            ['label' => 'Tous mes stuffs', 'url' => 'https://www.dofusbook.net/fr/membre/1/siisko', 'site' => 'BARBOFUS'],
            ['label' => 'Mes skins', 'url' => 'https://barbofus.com/skins/42'],
            ['label' => 'Ma page DofusDB', 'url' => 'https://dofusdb.fr/fr/x'],
            ['label' => 'Mon lien', 'url' => 'https://www.monsite.fr/stuffs'],
        ]);
        $this->assertResponseIsSuccessful();
        $this->assertSame(['DOFUSCOLLECTION', 'DOFUSBOOK', 'BARBOFUS', 'DOFUSDB', 'AUTRE'], array_column($saved['links'], 'site'), 'le site envoyé est ignoré');
        $this->assertSame(['DofusCollection', 'Dofusbook', 'Barbofus', 'DofusDB', 'Autre site'], array_column($saved['links'], 'siteName'));
        $this->assertSame('monsite.fr', $saved['links'][4]['domain']);
        $this->assertSame(array_column($saved['links'], 'url'), array_column($this->requestAs($this->member, 'GET', '/me/help-profile')['links'], 'url'));

        $seven = array_map(fn ($i) => ['label' => "Lien $i", 'url' => "https://monsite$i.fr"], range(1, 7));
        foreach (['septième lien' => $seven, 'http' => [['label' => 'X', 'url' => 'http://monsite.fr']], 'data' => [['label' => 'X', 'url' => 'data:text/html,x']], 'IP' => [['label' => 'X', 'url' => 'https://10.0.0.1/x']], 'nom vide' => [['label' => '', 'url' => 'https://monsite.fr']]] as $case => $body) {
            $this->requestAs($this->member, 'PUT', '/me/links', $body);
            $this->assertResponseStatusCodeSame(400, $case);
        }
        $this->assertSame(5, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM member_link'), 'rien n\'a changé');

        $this->requestAs($this->member, 'PUT', '/me/links', array_slice($seven, 0, 6));
        $this->assertResponseIsSuccessful();
        $this->assertSame(6, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM member_link'));
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM member_link WHERE user_id = ?', [$this->other->getId()]));
    }

    public function testTheJourneyFieldReplacesTheFeaturedStuff(): void
    {
        $played = '/me/played/character/' . $this->main->getId();

        // Sans stuff : le parcours crée « Mon stuff », mis en avant.
        $saved = $this->requestAs($this->member, 'PUT', $played, ['dofusbookUrl' => 'https://d-bk.net/fr/d/1KjmR']);
        $this->assertResponseIsSuccessful();
        $this->assertSame('https://d-bk.net/fr/d/1KjmR', $saved['dofusbookUrl']);
        $this->assertSame([['label' => 'Mon stuff', 'url' => 'https://d-bk.net/fr/d/1KjmR', 'featured' => true]], $this->stuffs());

        // Avec des stuffs : le lien remplace celui du mis en avant, son nom reste.
        $this->requestAs($this->member, 'PUT', "$played/stuffs", [
            ['label' => 'PvM Air 200', 'url' => 'https://d-bk.net/fr/d/air', 'featured' => true],
            ['label' => 'XP sagesse', 'url' => 'https://d-bk.net/fr/d/xp'],
        ]);
        $this->requestAs($this->member, 'PUT', $played, ['dofusbookUrl' => 'https://www.dofusbook.net/fr/equipement/air2']);
        $this->assertResponseIsSuccessful();
        $this->assertSame([
            ['label' => 'PvM Air 200', 'url' => 'https://www.dofusbook.net/fr/equipement/air2', 'featured' => true],
            ['label' => 'XP sagesse', 'url' => 'https://d-bk.net/fr/d/xp', 'featured' => false],
        ], $this->stuffs());

        // Vide : le mis en avant part, le suivant prend sa place.
        $saved = $this->requestAs($this->member, 'PUT', $played, ['dofusbookUrl' => '']);
        $this->assertResponseIsSuccessful();
        $this->assertSame('https://d-bk.net/fr/d/xp', $saved['dofusbookUrl']);
        $this->assertSame([['label' => 'XP sagesse', 'url' => 'https://d-bk.net/fr/d/xp', 'featured' => true]], $this->stuffs());
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT MIN(position) FROM played_character_stuff'));

        // Les autres clés n'y touchent pas.
        $this->requestAs($this->member, 'PUT', $played, ['level' => 200]);
        $this->assertCount(1, $this->stuffs());

        $this->requestAs($this->member, 'PUT', $played, ['dofusbookUrl' => 'https://barbofus.com/x']);
        $this->assertResponseStatusCodeSame(400);
    }

    public function testOnlyTheOwnerOrTheRoundTableWrites(): void
    {
        $body = [['label' => 'PvM', 'url' => 'https://d-bk.net/fr/d/1']];
        $otherId = $this->otherMain->getId();

        // Un membre : ni la mule d'un autre par /me, ni le profil d'un autre par /members.
        $this->requestAs($this->member, 'PUT', '/me/played/mule/' . $this->otherMule->getId() . '/stuffs', $body);
        $this->assertResponseStatusCodeSame(403);
        $this->requestAs($this->member, 'PUT', '/me/played/character/' . $otherId . '/stuffs', $body);
        $this->assertResponseStatusCodeSame(403);
        $this->requestAs($this->member, 'PUT', '/me/played/mule/' . $this->archivedMule->getId() . '/stuffs', $body);
        $this->assertResponseStatusCodeSame(404, 'une mule archivée ne se modifie plus');
        $enroleur = $this->makeUser('enroleur', ['ROLE_ADMIN']);
        $this->em->flush();
        foreach ([$this->member, $enroleur] as $viewer) {
            $this->requestAs($viewer, 'PUT', "/members/$otherId/profile/played/mule/" . $this->otherMule->getId() . '/stuffs', $body);
            $this->assertResponseStatusCodeSame(403);
            $this->requestAs($viewer, 'PUT', "/members/$otherId/profile/links", [['label' => 'X', 'url' => 'https://monsite.fr']]);
            $this->assertResponseStatusCodeSame(403);
        }
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM played_character_stuff') + (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM member_link'));

        // La table ronde : permis, noté dans la chronique (une ligne, deux rubriques).
        $lead = $this->makeUser('conseiller', ['ROLE_SUPER_ADMIN']);
        $this->em->flush();
        $this->requestAs($lead, 'PUT', "/members/$otherId/profile/played/mule/" . $this->otherMule->getId() . '/stuffs', $body);
        $this->assertResponseIsSuccessful();
        $this->requestAs($lead, 'PUT', "/members/$otherId/profile/links", [['label' => 'Ma collection', 'url' => 'https://dofuscollection.com/x']]);
        $this->assertResponseIsSuccessful();
        $this->requestAs($lead, 'PUT', "/members/$otherId/profile/played/mule/" . $this->mule->getId() . '/stuffs', $body);
        $this->assertResponseStatusCodeSame(403, 'la mule d\'un autre compte reste refusée');

        $events = $this->events(GuildEvent::PROFILE_EDITED_BY_LEAD);
        $this->assertCount(1, $events);
        $this->assertSame(['sections' => ['stuffs', 'bibliothèque']], $events[0]['payload']);
        $this->assertSame((int) $lead->getId(), (int) $events[0]['actor_user_id']);
        $this->assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM member_link WHERE user_id = ?', [$this->other->getId()]));

        // Soi-même par /members : permis, rien dans la chronique.
        $this->requestAs($this->member, 'PUT', '/members/' . $this->main->getId() . '/profile/links', [['label' => 'Mon lien', 'url' => 'https://monsite.fr']]);
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $this->events(GuildEvent::PROFILE_EDITED_BY_LEAD));
    }

    public function testThePublicStuffsTab(): void
    {
        $id = $this->main->getId();
        $this->requestAs($this->member, 'PUT', '/me/played/mule/' . $this->mule->getId() . '/stuffs', [
            ['label' => 'Soin Feu 187', 'url' => 'https://www.dofusbook.net/fr/equipement/9'],
            ['label' => 'PvP', 'url' => 'https://d-bk.net/fr/d/pvp', 'featured' => true],
        ]);
        $this->requestAs($this->member, 'PUT', '/me/links', [['label' => 'Ma collection', 'url' => 'https://www.dofuscollection.com/x']]);
        // Un stuff resté sur une mule archivée : en base, jamais affiché.
        $db = $this->em->getConnection();
        $profileId = (int) $db->fetchOne("INSERT INTO played_character_profile (mule_id, elements, updated_at) VALUES (?, '[]', NOW()) RETURNING id", [$this->archivedMule->getId()]);
        $db->executeStatement("INSERT INTO played_character_stuff (profile_id, label, url, is_featured, position, created_at, updated_at) VALUES (?, 'Archivé', 'https://d-bk.net/fr/d/archive', true, 0, NOW(), NOW())", [$profileId]);

        $tab = $this->requestAs($this->other, 'GET', "/members/$id/stuffs");
        $this->assertResponseIsSuccessful();
        $this->assertSame(['characterId', 'pseudo', 'mine', 'characters', 'links'], array_keys($tab));
        $this->assertFalse($tab['mine']);
        $this->assertSame(['Nyxelle'], array_column($tab['characters'], 'pseudo'), 'seulement les personnages qui ont un stuff');
        $this->assertSame(['PvP', 'Soin Feu 187'], array_column($tab['characters'][0]['stuffs'], 'label'), 'le mis en avant d\'abord');
        $this->assertSame(['DOFUSCOLLECTION'], array_column($tab['links'], 'site'));
        $json = json_encode($tab);
        foreach (['#0000', 'Ancienne', 'archive', 'discord', 'ankama'] as $private) {
            $this->assertStringNotContainsStringIgnoringCase($private, $json, $private);
        }
        $this->assertTrue($this->requestAs($this->member, 'GET', "/members/$id/stuffs")['mine']);

        // L'onglet Entraide montre le stuff mis en avant.
        $help = $this->requestAs($this->other, 'GET', "/members/$id/help-profile");
        $this->assertSame(['label' => 'PvP', 'url' => 'https://d-bk.net/fr/d/pvp'], $help['characters'][1]['featuredStuff']);

        // Un membre archivé : aucun personnage, sa bibliothèque reste.
        $db->executeStatement('UPDATE characters SET is_archived = true WHERE id = ?', [$id]);
        $tab = $this->requestAs($this->other, 'GET', "/members/$id/stuffs");
        $this->assertSame([], $tab['characters']);
        $this->assertCount(1, $tab['links']);

        // Sans compte relié : ses personnages, pas de bibliothèque.
        $this->assertSame(['characterId' => $this->otherMain->getId(), 'pseudo' => 'Brakhar', 'mine' => true, 'characters' => [], 'links' => []], $this->requestAs($this->other, 'GET', '/members/' . $this->otherMain->getId() . '/stuffs'));
        $this->requestAs($this->other, 'GET', '/members/999999/stuffs');
        $this->assertResponseStatusCodeSame(404);
    }

    /** @return list<array{label: string, url: string, featured: bool}> les stuffs du principal */
    private function stuffs(): array
    {
        return array_map(fn ($s) => ['label' => $s['label'], 'url' => $s['url'], 'featured' => $s['featured']], $this->requestAs($this->member, 'GET', '/me/help-profile')['characters'][0]['stuffs']);
    }
}
