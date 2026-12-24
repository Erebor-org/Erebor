<?php

namespace App\Tests\Controller;

use App\Entity\Characters;
use App\Entity\GuildEvent;
use App\Entity\Mule;
use App\Entity\Referential\DofusAchievement;
use App\Entity\Referential\DofusDungeon;
use App\Entity\Referential\DofusJob;
use App\Entity\User;
use App\Tests\DatabaseTestCase;

/**
 * Le profil d'entraide (lot 08, spec § 4 et § 7) : /me/* n'écrit que chez soi, chaque saisie
 * est vérifiée côté serveur, le parcours se termine côté serveur, l'onglet Entraide de la fiche
 * montre l'avatar Discord à tous, l'ID et la présence sur le serveur à la table ronde seulement.
 *
 * Référentiels minimaux posés à la main (pas besoin de l'instantané complet ici).
 */
class MeApiTest extends DatabaseTestCase
{
    private const ALCHIMISTE = 26;
    private const BUCHERON = 2;
    private const BRICOLEUR = 65;
    private const BOUFTOU = 1;          // classique, sans Expédition
    private const KRALA = 2;            // classique, avec Expédition
    private const KRALA_EXPEDITION = 3; // donjon de type EXPEDITION : refusé
    private const SUCCES_BOUFTOU_1 = 10;
    private const SUCCES_BOUFTOU_2 = 11;
    private const SUCCES_KRALA = 20;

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
        foreach ([self::ALCHIMISTE => 'Alchimiste', self::BUCHERON => 'Bûcheron', self::BRICOLEUR => 'Bricoleur'] as $id => $name) {
            $this->em->persist((new DofusJob($id))->setName($name)->setCategory(DofusJob::RECOLTE));
        }
        $bouftou = (new DofusDungeon(self::BOUFTOU))->setName('Cour du Bouftou Royal')->setOptimalLevel(30)->setKind(DofusDungeon::CLASSIQUE)->setBossName('Bouftou Royal')->setBossGfxId(74);
        $krala = (new DofusDungeon(self::KRALA))->setName('Antre du Kralamoure Géant')->setOptimalLevel(150)->setKind(DofusDungeon::CLASSIQUE)->setHasExpedition(true);
        $expedition = (new DofusDungeon(self::KRALA_EXPEDITION))->setName('Expédition : Kralamoure')->setOptimalLevel(150)->setKind(DofusDungeon::EXPEDITION)->setBaseDungeon($krala);
        foreach ([$bouftou, $krala, $expedition] as $d) {
            $this->em->persist($d);
        }
        foreach ([[self::SUCCES_BOUFTOU_1, $bouftou, 'Duo'], [self::SUCCES_BOUFTOU_2, $bouftou, 'Premier'], [self::SUCCES_KRALA, $krala, 'Versatile']] as $i => [$id, $dungeon, $short]) {
            $this->em->persist((new DofusAchievement($id, $dungeon))->setName($short)->setShortName($short)->setPoints(10)->setPosition($i));
        }

        $rank = $this->makeRank('Néophyte', 0);
        $this->main = $this->makeCharacter('Aragorn', $rank);
        $this->otherMain = $this->makeCharacter('Boromir', $rank);
        $this->em->flush();
        $this->mule = $this->makeMule('Arwen', $this->main);
        $this->archivedMule = $this->makeMule('Ancienne', $this->main);
        $this->archivedMule->setIsArchived(true);
        $this->otherMule = $this->makeMule('Faramir', $this->otherMain);
        $this->member = $this->makeUser('aragorn', ['ROLE_USER'], $this->main);
        $this->other = $this->makeUser('boromir', ['ROLE_USER'], $this->otherMain);
        $this->em->flush();
    }

    public function testAnonymousIsRefused(): void
    {
        foreach ([['GET', '/me/help-profile'], ['PUT', '/me/dungeons'], ['POST', '/me/onboarding/steps/contact'], ['GET', '/members/' . $this->main->getId() . '/help-profile']] as [$method, $uri]) {
            $this->client->request($method, $uri);
            $this->assertSame(401, $this->client->getResponse()->getStatusCode(), "$method $uri");
        }
    }

    public function testEmptyProfile(): void
    {
        $me = $this->requestAs($this->member, 'GET', '/me/help-profile');

        $this->assertResponseIsSuccessful();
        $this->assertTrue($me['empty']);
        $this->assertSame([['character', 'Aragorn'], ['mule', 'Arwen']], array_map(fn ($c) => [$c['type'], $c['pseudo']], $me['characters']),
            'le principal puis les mules non archivées');
        $this->assertSame(['PARTANT' => [], 'CARRY' => [], 'CHERCHE' => []], $me['dungeons']);
        $this->assertSame(['characters', 'jobs', 'contact', 'dungeons', 'interests', 'help'], array_keys($me['onboarding']['steps']));
        $this->assertSame(0, $me['onboarding']['percent']);
        $this->assertFalse($me['onboarding']['completed']);
        $this->assertFalse($me['noJobs']);
        $this->assertSame(['hasPassword' => true, 'discordLinked' => false], $me['account']);
    }

    public function testPlayedCharacterValidations(): void
    {
        $uri = '/me/played/character/' . $this->main->getId();
        $saved = $this->requestAs($this->member, 'PUT', $uri, ['level' => 200, 'elements' => ['FEU', 'TERRE', 'FEU'], 'dofusbookUrl' => 'https://www.dofusbook.net/fr/equipement/1-aragorn']);
        $this->assertResponseIsSuccessful();
        $this->assertSame(200, $saved['level']);
        $this->assertSame(['TERRE', 'FEU'], $saved['elements'], 'dédoublonnés, dans l\'ordre du vocabulaire');

        // Seules les clés envoyées changent.
        $saved = $this->requestAs($this->member, 'PUT', $uri, ['elements' => []]);
        $this->assertSame(200, $saved['level']);
        $this->assertSame([], $saved['elements']);

        foreach ([['level' => 0], ['level' => 201], ['level' => '150'], ['elements' => ['FEU', 'LUMIERE']], ['dofusbookUrl' => 'http://www.dofusbook.net/x'], ['dofusbookUrl' => 'https://barbofus.com/skins/1'], ['dofusbookUrl' => 'javascript:alert(1)']] as $bad) {
            $this->requestAs($this->member, 'PUT', $uri, $bad);
            $this->assertSame(400, $this->client->getResponse()->getStatusCode(), json_encode($bad));
        }

        $this->requestAs($this->member, 'PUT', '/me/played/mule/' . $this->mule->getId(), ['level' => 120]);
        $this->assertResponseIsSuccessful();
    }

    /** Sexe du personnage : affiché partout (jamais nul, déduit de l'id tant qu'il n'est pas choisi), modifiable par son propriétaire. */
    public function testPlayedCharacterSex(): void
    {
        $byId = fn () => array_column($this->requestAs($this->member, 'GET', '/characters/'), null, 'id');
        $expected = fn (int $id) => $id % 2 === 1 ? 0 : 1;

        $list = $byId();
        $this->assertResponseIsSuccessful();
        $this->assertSame($expected($this->main->getId()), $list[$this->main->getId()]['sex'], 'non choisi : déduit de l\'id');
        $mules = array_column($list[$this->main->getId()]['mules'], null, 'id');
        $this->assertSame($expected($this->mule->getId()), $mules[$this->mule->getId()]['sex']);

        $uri = '/me/played/character/' . $this->main->getId();
        $saved = $this->requestAs($this->member, 'PUT', $uri, ['sex' => 1]);
        $this->assertResponseIsSuccessful();
        $this->assertSame(1, $saved['sex']);
        $this->assertSame(1, $saved['displaySex']);
        $this->assertSame(1, $byId()[$this->main->getId()]['sex']);

        $saved = $this->requestAs($this->member, 'PUT', '/me/played/mule/' . $this->mule->getId(), ['sex' => 0]);
        $this->assertResponseIsSuccessful();
        $this->assertSame(0, $saved['sex']);
        $mules = array_column($byId()[$this->main->getId()]['mules'], null, 'id');
        $this->assertSame(0, $mules[$this->mule->getId()]['sex']);

        foreach ([['sex' => 2], ['sex' => '1'], ['sex' => true]] as $bad) {
            $this->requestAs($this->member, 'PUT', $uri, $bad);
            $this->assertSame(400, $this->client->getResponse()->getStatusCode(), json_encode($bad));
        }
        $this->assertSame(1, $byId()[$this->main->getId()]['sex'], 'une saisie refusée ne change rien');

        $saved = $this->requestAs($this->member, 'PUT', $uri, ['sex' => null]);
        $this->assertNull($saved['sex'], 'retour à « non choisi »');
        $this->assertSame($expected($this->main->getId()), $saved['displaySex']);
    }

    public function testCannotWriteSomeoneElsesCharacters(): void
    {
        $this->requestAs($this->member, 'PUT', '/me/played/character/' . $this->otherMain->getId(), ['level' => 1]);
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
        $this->requestAs($this->member, 'PUT', '/me/played/mule/' . $this->otherMule->getId(), ['level' => 1]);
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
        $this->requestAs($this->member, 'PUT', '/me/played/mule/' . $this->otherMule->getId() . '/jobs', [['jobId' => self::ALCHIMISTE, 'level' => 10]]);
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
        $this->requestAs($this->member, 'PUT', '/me/played/mule/' . $this->archivedMule->getId(), ['level' => 1]);
        $this->assertSame(404, $this->client->getResponse()->getStatusCode(), 'mule archivée');

        // Même un lead ne modifie pas le profil d'un autre par ces routes.
        $lead = $this->makeUser('lead', ['ROLE_OWNERS']);
        $this->em->flush();
        $this->requestAs($lead, 'PUT', '/me/played/character/' . $this->main->getId(), ['level' => 1]);
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());

        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM played_character_profile'));
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM character_job'));
    }

    public function testJobsAreReplacedAsAWhole(): void
    {
        $uri = '/me/played/character/' . $this->main->getId() . '/jobs';
        $jobs = $this->requestAs($this->member, 'PUT', $uri, [['jobId' => self::ALCHIMISTE, 'level' => 100], ['jobId' => self::BRICOLEUR, 'level' => 200]]);
        $this->assertResponseIsSuccessful();
        $this->assertSame([[self::BRICOLEUR, 200], [self::ALCHIMISTE, 100]], array_map(fn ($j) => [$j['jobId'], $j['level']], $jobs['jobs']));
        // Même forme que dans GET /me/help-profile : le front remplace la liste telle quelle.
        $this->assertSame(['jobId', 'name', 'category', 'level', 'icon'], array_keys($jobs['jobs'][0]));
        $this->assertSame('/img/metiers/' . self::BRICOLEUR . '.png', $jobs['jobs'][0]['icon']);

        $jobs = $this->requestAs($this->member, 'PUT', $uri, [['jobId' => self::ALCHIMISTE, 'level' => 120], ['jobId' => self::BUCHERON, 'level' => 5]]);
        $this->assertSame([[self::ALCHIMISTE, 120], [self::BUCHERON, 5]], array_map(fn ($j) => [$j['jobId'], $j['level']], $jobs['jobs']));
        $this->assertSame(2, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM character_job'));

        // Les mules ont leurs propres métiers.
        $this->requestAs($this->member, 'PUT', '/me/played/mule/' . $this->mule->getId() . '/jobs', [['jobId' => self::ALCHIMISTE, 'level' => 60]]);
        $this->assertResponseIsSuccessful();

        foreach ([
            [['jobId' => self::ALCHIMISTE, 'level' => 10], ['jobId' => self::ALCHIMISTE, 'level' => 20]],
            [['jobId' => 9999, 'level' => 10]],
            [['jobId' => self::ALCHIMISTE, 'level' => 201]],
            [['jobId' => self::ALCHIMISTE]],
            ['jobId' => self::ALCHIMISTE, 'level' => 10],
        ] as $bad) {
            $this->requestAs($this->member, 'PUT', $uri, $bad);
            $this->assertSame(400, $this->client->getResponse()->getStatusCode(), json_encode($bad));
        }

        $this->requestAs($this->member, 'PUT', $uri, []);
        $this->assertResponseIsSuccessful();
        $this->assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM character_job'), 'il reste celui de la mule');
    }

    public function testContactTagsAndNotes(): void
    {
        $me = $this->requestAs($this->member, 'PUT', '/me/help-profile', [
            'voice' => 'PARFOIS',
            'availability' => [['day' => 0, 'slot' => 'SOIR'], ['day' => 5, 'slot' => 'MATIN'], ['day' => 0, 'slot' => 'SOIR']],
            'tags' => ['INTEREST' => ['PVM', 'SUCCES'], 'LANGUAGE' => ['FR'], 'HELP_OFFER' => ['CRAFT']],
            'canHelpNote' => '  Je crafte les panoplies 200.  ',
        ]);
        $this->assertResponseIsSuccessful();
        $this->assertSame('PARFOIS', $me['voice']);
        $this->assertSame([['day' => 0, 'slot' => 'SOIR'], ['day' => 5, 'slot' => 'MATIN']], $me['availability']);
        $this->assertSame(['PVM', 'SUCCES'], $me['tags']['INTEREST']);
        $this->assertSame([], $me['tags']['GROUP_ROLE']);
        $this->assertSame('Je crafte les panoplies 200.', $me['canHelpNote']);
        $this->assertFalse($me['empty']);

        // Remplacement partiel : un groupe de puces envoyé remplace ce groupe seulement.
        $me = $this->requestAs($this->member, 'PUT', '/me/help-profile', ['tags' => ['INTEREST' => ['KOLIZEUM']], 'needHelpNote' => '']);
        $this->assertSame(['KOLIZEUM'], $me['tags']['INTEREST']);
        $this->assertSame(['FR'], $me['tags']['LANGUAGE']);
        $this->assertSame('PARFOIS', $me['voice']);
        $this->assertCount(2, $me['availability']);
        $this->assertNull($me['needHelpNote']);

        foreach ([
            ['voice' => 'PEUT-ETRE'],
            ['availability' => [['day' => 7, 'slot' => 'SOIR']]],
            ['availability' => [['day' => 1, 'slot' => 'MIDI']]],
            ['tags' => ['INTEREST' => ['PECHE']]],
            ['tags' => ['FAVORI' => ['PVM']]],
            ['tags' => ['HELP_NEED' => 'DONJON']],
            ['canHelpNote' => str_repeat('a', 501)],
        ] as $bad) {
            $this->requestAs($this->member, 'PUT', '/me/help-profile', $bad);
            $this->assertSame(400, $this->client->getResponse()->getStatusCode(), json_encode($bad));
        }
        $this->assertSame(['KOLIZEUM'], $this->requestAs($this->member, 'GET', '/me/help-profile')['tags']['INTEREST'], 'un refus n\'écrit rien');
    }

    public function testDungeonStatesAndExpedition(): void
    {
        $result = $this->requestAs($this->member, 'PUT', '/me/dungeons', [
            ['dungeonId' => self::BOUFTOU, 'status' => 'CARRY'],
            ['dungeonId' => self::KRALA, 'status' => 'PARTANT', 'withExpedition' => true],
        ]);
        $this->assertResponseIsSuccessful();
        $this->assertSame('Cour du Bouftou Royal', $result['dungeons']['CARRY'][0]['name']);
        $this->assertSame('/img/donjons/74.png', $result['dungeons']['CARRY'][0]['image']);
        $this->assertTrue($result['dungeons']['PARTANT'][0]['withExpedition']);

        $result = $this->requestAs($this->member, 'PUT', '/me/dungeons', [['dungeonId' => self::KRALA, 'status' => 'CHERCHE'], ['dungeonId' => self::BOUFTOU, 'status' => null]]);
        $this->assertSame([], $result['dungeons']['CARRY'], 'null retire l\'état');
        $this->assertSame([], $result['dungeons']['PARTANT']);
        $this->assertFalse($result['dungeons']['CHERCHE'][0]['withExpedition']);

        foreach ([
            [['dungeonId' => self::BOUFTOU, 'status' => 'PARTANT', 'withExpedition' => true]],   // pas d'Expédition
            [['dungeonId' => self::KRALA, 'status' => 'CHERCHE', 'withExpedition' => true]],      // pas avec CHERCHE
            [['dungeonId' => self::KRALA_EXPEDITION, 'status' => 'PARTANT']],                     // pas un classique
            [['dungeonId' => self::BOUFTOU, 'status' => 'FAIT']],
            [['dungeonId' => 9999, 'status' => 'CARRY']],
        ] as $bad) {
            $this->requestAs($this->member, 'PUT', '/me/dungeons', $bad);
            $this->assertSame(400, $this->client->getResponse()->getStatusCode(), json_encode($bad));
        }
    }

    public function testAchievementTargetsBelongToTheirDungeon(): void
    {
        $r = $this->requestAs($this->member, 'PUT', '/me/achievement-targets', ['dungeonId' => self::BOUFTOU, 'achievementIds' => [self::SUCCES_BOUFTOU_2, self::SUCCES_BOUFTOU_1]]);
        $this->assertResponseIsSuccessful();
        $this->assertSame([self::SUCCES_BOUFTOU_1, self::SUCCES_BOUFTOU_2], $r['achievementIds'], 'aucun état de donjon exigé');
        $this->requestAs($this->member, 'PUT', '/me/achievement-targets', ['dungeonId' => self::KRALA, 'achievementIds' => [self::SUCCES_KRALA]]);

        $r = $this->requestAs($this->member, 'PUT', '/me/achievement-targets', ['dungeonId' => self::BOUFTOU, 'achievementIds' => [self::SUCCES_BOUFTOU_1]]);
        $this->assertSame([self::SUCCES_BOUFTOU_1], $r['achievementIds']);
        $me = $this->requestAs($this->member, 'GET', '/me/help-profile');
        $this->assertSame([self::KRALA, self::BOUFTOU], array_map(fn ($g) => $g['dungeon']['id'], $me['achievementTargets']), 'le Krala reste visé');

        $this->requestAs($this->member, 'PUT', '/me/achievement-targets', ['dungeonId' => self::BOUFTOU, 'achievementIds' => [self::SUCCES_KRALA]]);
        $this->assertSame(400, $this->client->getResponse()->getStatusCode(), 'un succès d\'un autre donjon');
    }

    public function testOnboardingCompletesOnRequiredSteps(): void
    {
        $this->requestAs($this->member, 'POST', '/me/onboarding/steps/characters');
        $this->assertSame(400, $this->client->getResponse()->getStatusCode(), 'le niveau du principal est exigé');
        $this->requestAs($this->member, 'POST', '/me/onboarding/steps/jobs');
        $this->assertSame(400, $this->client->getResponse()->getStatusCode(), 'au moins un métier, ou « aucun métier »');
        $this->requestAs($this->member, 'POST', '/me/onboarding/steps/inconnue');
        $this->assertSame(404, $this->client->getResponse()->getStatusCode());

        $this->requestAs($this->member, 'PUT', '/me/played/character/' . $this->main->getId(), ['level' => 180]);
        $state = $this->requestAs($this->member, 'POST', '/me/onboarding/steps/characters');
        $this->assertResponseIsSuccessful();
        $this->assertNotNull($state['steps']['characters']);
        $this->assertSame(17, $state['percent']);

        $state = $this->requestAs($this->member, 'POST', '/me/onboarding/steps/jobs', ['noJobs' => true]);
        $this->assertFalse($state['completed']);
        $this->assertTrue($this->requestAs($this->member, 'GET', '/me/help-profile')['noJobs']);

        $state = $this->requestAs($this->member, 'POST', '/me/onboarding/steps/contact');
        $this->assertTrue($state['completed'], 'terminé côté serveur dès les trois étapes obligatoires');
        $this->requestAs($this->member, 'POST', '/me/onboarding/steps/contact');

        $events = $this->events(GuildEvent::PROFILE_ONBOARDING_COMPLETED);
        $this->assertCount(1, $events, 'journalisé une seule fois');
        $this->assertSame($this->main->getId(), $events[0]['character_id']);
        $this->assertSame($this->member->getId(), $events[0]['actor_user_id']);

        $profile = $this->requestAs($this->member, 'GET', '/user/profile');
        $this->assertTrue($profile['onboarding']['completed']);
        $this->assertSame(50, $profile['onboarding']['percent']);
        $this->assertFalse($profile['onboarding']['prompted']);

        $this->requestAs($this->member, 'POST', '/me/onboarding/prompted');
        $state = $this->requestAs($this->member, 'POST', '/me/onboarding/dismiss-card');
        $this->assertTrue($state['prompted']);
        $this->assertTrue($state['cardDismissed']);
    }

    public function testAccountWithoutCharacterHasTheReducedJourney(): void
    {
        // Un rôle de gestion : sans personnage, un simple compte est arrêté avant (MemberAccessListener).
        $alone = $this->makeUser('sansperso', ['ROLE_ADMIN']);
        $this->em->flush();

        $profile = $this->requestAs($alone, 'GET', '/user/profile');
        $this->assertSame(['contact', 'interests', 'help'], array_keys($profile['onboarding']['steps']));
        $this->assertFalse($profile['onboarding']['hasCharacter']);
        $this->assertSame([], $this->requestAs($alone, 'GET', '/me/help-profile')['characters']);

        $this->requestAs($alone, 'POST', '/me/onboarding/steps/characters');
        $this->assertSame(404, $this->client->getResponse()->getStatusCode());
        $this->requestAs($alone, 'PUT', '/me/played/character/' . $this->main->getId(), ['level' => 1]);
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());

        $state = $this->requestAs($alone, 'POST', '/me/onboarding/steps/contact');
        $this->assertTrue($state['completed']);
        $this->assertSame([], $this->events(GuildEvent::PROFILE_ONBOARDING_COMPLETED), 'pas de personnage, pas de ligne de chronique');
    }

    public function testMemberHelpProfileTab(): void
    {
        $this->member->setDiscordId('123456789012345678')->setDiscordUsername('aragorn')->setDiscordAvatar(str_repeat('ab', 16))->setDiscordInGuild(true);
        $this->em->flush();
        $this->requestAs($this->member, 'PUT', '/me/played/mule/' . $this->mule->getId() . '/jobs', [['jobId' => self::BRICOLEUR, 'level' => 200]]);
        $this->requestAs($this->member, 'PUT', '/me/dungeons', [['dungeonId' => self::BOUFTOU, 'status' => 'CARRY']]);

        $seen = $this->requestAs($this->other, 'GET', '/members/' . $this->main->getId() . '/help-profile');
        $this->assertResponseIsSuccessful();
        $this->assertFalse($seen['empty']);
        $this->assertSame('Bricoleur', $seen['characters'][1]['jobs'][0]['name']);
        $this->assertArrayNotHasKey('id', $seen['discord'], 'l\'ID Discord reste à la table ronde');
        $this->assertArrayNotHasKey('inGuild', $seen['discord'], 'la présence sur le serveur reste à la table ronde');
        $this->assertNotNull($seen['discord']['avatarUrl'], 'l\'avatar est visible de tous les membres');
        $this->assertArrayNotHasKey('onboarding', $seen);
        $this->assertNotNull($seen['updatedAt'], 'métiers et donjons datent aussi le profil');

        foreach (['ROLE_ADMIN' => false, 'ROLE_SUPER_ADMIN' => true] as $role => $sensitive) {
            $viewer = $this->makeUser('vue-' . $role, [$role]);
            $this->em->flush();
            $seen = $this->requestAs($viewer, 'GET', '/members/' . $this->main->getId() . '/help-profile');
            $this->assertSame($sensitive, array_key_exists('inGuild', $seen['discord']), $role);
            $this->assertSame($sensitive, array_key_exists('id', $seen['discord']), $role);
        }
        $this->assertSame('123456789012345678', $seen['discord']['id']);
        $this->assertTrue($seen['discord']['inGuild']);

        // Sans compte relié : profil vide, mais la fiche répond.
        $nobody = $this->makeCharacter('SansCompte', $this->makeRank('Vétéran', 400));
        $this->em->flush();
        $seen = $this->requestAs($this->other, 'GET', '/members/' . $nobody->getId() . '/help-profile');
        $this->assertTrue($seen['empty']);
        $this->assertNull($seen['discord']);

        // Archivé : ses personnages et métiers ne sont plus montrés.
        $this->em->getConnection()->executeStatement('UPDATE characters SET is_archived = true WHERE id = ?', [$this->main->getId()]);
        $this->em->clear();
        $seen = $this->requestAs($this->other, 'GET', '/members/' . $this->main->getId() . '/help-profile');
        $this->assertSame([], $seen['characters']);

        $this->requestAs($this->other, 'GET', '/members/999999/help-profile');
        $this->assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    /** Étape 6a : la table ronde modifie le profil d'un membre ; un membre ne le peut pas. */
    public function testLeadEditsAMembersProfile(): void
    {
        $id = $this->main->getId();
        $base = "/members/$id/profile";

        // Un simple membre (ou un enrôleur) : refusé, rien n'est écrit.
        foreach ([$this->other, $this->makeUser('enroleur', ['ROLE_ADMIN'])] as $viewer) {
            $this->em->flush();
            $this->requestAs($viewer, 'GET', $base);
            $this->assertResponseStatusCodeSame(403);
            $this->requestAs($viewer, 'PUT', "$base/dungeons", [['dungeonId' => self::BOUFTOU, 'status' => 'CARRY']]);
            $this->assertResponseStatusCodeSame(403);
        }
        $this->assertSame([], $this->requestAs($this->member, 'GET', '/me/help-profile')['dungeons']['CARRY']);

        // Soi-même par la route /members : permis, et rien au journal.
        $this->requestAs($this->member, 'PUT', "$base", ['voice' => 'OUI']);
        $this->assertResponseIsSuccessful();
        $this->assertSame([], $this->events(GuildEvent::PROFILE_EDITED_BY_LEAD));

        // La table ronde (ROLE_SUPER_ADMIN, et par héritage ROLE_OWNERS) : lit et écrit.
        $lead = $this->makeUser('conseiller', ['ROLE_SUPER_ADMIN']);
        $owner = $this->makeUser('owner', ['ROLE_OWNERS']);
        $this->em->flush();
        $seen = $this->requestAs($lead, 'GET', $base);
        $this->assertResponseIsSuccessful();
        $this->assertSame('Aragorn', $seen['pseudo']);
        $this->assertArrayHasKey('onboarding', $seen);
        $this->assertArrayNotHasKey('account', $seen, 'le compte reste l\'affaire du membre');

        $this->requestAs($lead, 'PUT', "$base/dungeons", [['dungeonId' => self::BOUFTOU, 'status' => 'CARRY']]);
        $this->assertResponseIsSuccessful();
        $this->requestAs($lead, 'PUT', "$base/played/mule/" . $this->mule->getId() . '/jobs', [['jobId' => self::BRICOLEUR, 'level' => 120]]);
        $this->assertResponseIsSuccessful();
        $this->requestAs($lead, 'PUT', "$base/played/character/" . $this->otherMain->getId(), ['level' => 50]);
        $this->assertResponseStatusCodeSame(403, 'un personnage d\'un autre compte reste refusé');
        $this->requestAs($owner, 'PUT', $base, ['voice' => 'PARFOIS']);
        $this->assertResponseIsSuccessful();

        $me = $this->requestAs($this->member, 'GET', '/me/help-profile');
        $this->assertSame('Cour du Bouftou Royal', $me['dungeons']['CARRY'][0]['name']);
        $this->assertSame('Bricoleur', $me['characters'][1]['jobs'][0]['name']);
        $this->assertSame('PARFOIS', $me['voice']);

        // Journal : une ligne par auteur et par heure, qui cumule les rubriques.
        $events = $this->events(GuildEvent::PROFILE_EDITED_BY_LEAD);
        $this->assertCount(2, $events);
        $this->assertSame(['donjons', 'métiers'], $events[0]['payload']['sections']);
        $this->assertSame((int) $lead->getId(), (int) $events[0]['actor_user_id']);
        $this->assertSame(['profil'], $events[1]['payload']['sections']);

        // Chronique : visible de la table ronde, cachée aux membres (le membre lui-même compris).
        $types = fn (User $viewer) => array_column($this->requestAs($viewer, 'GET', "/characters/$id/chronicle"), 'type');
        $this->assertContains(GuildEvent::PROFILE_EDITED_BY_LEAD, $types($lead));
        $this->assertNotContains(GuildEvent::PROFILE_EDITED_BY_LEAD, $types($this->member));
        $this->assertNotContains(GuildEvent::PROFILE_EDITED_BY_LEAD, $types($this->other));

        // La fiche dit à qui afficher « Modifier son profil ».
        $this->assertTrue($this->requestAs($lead, 'GET', "/members/$id/help-profile")['canEdit']);
        $this->assertFalse($this->requestAs($this->other, 'GET', "/members/$id/help-profile")['canEdit']);
        $this->assertFalse($this->requestAs($this->member, 'GET', "/members/$id/help-profile")['canEdit'], 'sa propre fiche a déjà « Modifier mon profil »');

        // Un personnage sans compte : pas de profil à modifier.
        $nobody = $this->makeCharacter('SansCompte', $this->makeRank('Vétéran', 400));
        $this->em->flush();
        $this->requestAs($lead, 'GET', '/members/' . $nobody->getId() . '/profile');
        $this->assertResponseStatusCodeSame(404);
        $this->assertFalse($this->requestAs($lead, 'GET', '/members/' . $nobody->getId() . '/help-profile')['canEdit']);
        $this->assertNull($this->requestAs($lead, 'GET', '/members/' . $nobody->getId() . '/help-profile')['userId']);
        $this->assertSame($this->member->getId(), $this->requestAs($this->other, 'GET', "/members/$id/help-profile")['userId'], 'le compte à inviter depuis la fiche');
    }

    public function testDeletingTheAccountDeletesItsHelpProfile(): void
    {
        $this->requestAs($this->member, 'PUT', '/me/help-profile', ['voice' => 'OUI', 'tags' => ['LANGUAGE' => ['FR']], 'availability' => [['day' => 1, 'slot' => 'NUIT']]]);
        $this->requestAs($this->member, 'PUT', '/me/dungeons', [['dungeonId' => self::BOUFTOU, 'status' => 'CARRY']]);
        $this->requestAs($this->member, 'PUT', '/me/achievement-targets', ['dungeonId' => self::BOUFTOU, 'achievementIds' => [self::SUCCES_BOUFTOU_1]]);

        $db = $this->em->getConnection();
        $db->executeStatement('DELETE FROM "user" WHERE id = ?', [$this->member->getId()]);
        foreach (['member_profile', 'member_tag', 'member_availability', 'member_dungeon', 'member_achievement_target'] as $table) {
            $this->assertSame(0, (int) $db->fetchOne("SELECT COUNT(*) FROM $table"), $table);
        }
    }
}
