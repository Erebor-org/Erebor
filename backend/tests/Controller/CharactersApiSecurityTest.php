<?php

namespace App\Tests\Controller;

use App\Tests\DatabaseTestCase;

/**
 * Format et visibilité des routes de lecture de /characters : pas d'entité brute sérialisée,
 * pas de champ de gestion (notes) hors des rôles qui y ont droit.
 */
class CharactersApiSecurityTest extends DatabaseTestCase
{
    public function testLeadListIsFormattedAndActiveOnly(): void
    {
        $member = $this->makeRank('Membre', 0);
        $lead = $this->makeRank('Bras droit', null, lead: true);
        $active = $this->makeCharacter('LeadActif', $lead, '-400 days');
        $active->setNotes('note de gestion confidentielle');
        $gone = $this->makeCharacter('LeadParti', $lead, '-500 days');
        $gone->setIsArchived(true);
        $this->makeCharacter('Simple', $member, '-30 days', $active);
        $this->em->flush();
        $superAdmin = $this->makeUser('gardien', ['ROLE_SUPER_ADMIN']);
        $this->em->flush();

        $list = $this->requestAs($superAdmin, 'GET', '/characters/lead');

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertSame(['LeadActif'], array_column($list, 'pseudo'));
        $this->assertSame(['id', 'pseudo', 'class', 'sex', 'rank'], array_keys($list[0]));
        $this->assertSame(['id' => $lead->getId(), 'name' => 'Bras droit'], $list[0]['rank']);
    }

    /** Inscription : seuls les membres actifs et non liés, sans pseudo Ankama ni mules ni rang. */
    public function testRegistrationListIsMinimalAndPublic(): void
    {
        $rank = $this->makeRank('Membre', 0);
        $free = $this->makeCharacter('Libre', $rank);
        $free->setNotes('note de gestion confidentielle');
        $this->makeMule('MuleLibre', $free);
        $linked = $this->makeCharacter('DejaLie', $rank);
        $gone = $this->makeCharacter('Parti', $rank);
        $gone->setIsArchived(true);
        $this->em->flush();
        $this->makeUser('proprio', ['ROLE_USER'], $linked);
        $this->em->flush();

        $this->client->request('GET', '/register/characters');

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertSame([
            ['id' => $free->getId(), 'pseudo' => 'Libre', 'class' => 'Iop', 'sex' => $free->getDisplaySex()],
        ], json_decode($content, true));
        $this->assertStringNotContainsString('#0000', $content);
        $this->assertStringNotContainsString('note de gestion', $content);
    }

    /** Les mules d'un membre : format explicite, sans remonter au personnage principal ni à ses notes. */
    public function testCharacterMulesAreFormattedWithoutManagementNotes(): void
    {
        $rank = $this->makeRank('Membre', 0);
        $main = $this->makeCharacter('Principal', $rank);
        $main->setNotes('note de gestion confidentielle');
        $mule = $this->makeMule('MuleUne', $main);
        $archivedMule = $this->makeMule('MuleDeux', $main);
        $archivedMule->setIsArchived(true);
        $this->em->flush();
        $member = $this->makeUser('membre', ['ROLE_USER'], $main);
        $this->em->flush();

        $list = $this->requestAs($member, 'GET', '/characters/' . $main->getId() . '/mules');

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertStringNotContainsString('note de gestion confidentielle', (string) $this->client->getResponse()->getContent());
        $this->assertCount(2, $list);
        $byPseudo = array_column($list, null, 'pseudo');
        $this->assertSame([
            'id' => $mule->getId(),
            'pseudo' => 'MuleUne',
            'ankamaPseudo' => 'MuleUne#0000',
            'class' => 'Cra',
            'sex' => $mule->getDisplaySex(),
            'isArchived' => false,
        ], $byPseudo['MuleUne']);
        $this->assertTrue($byPseudo['MuleDeux']['isArchived']);

        $this->requestAs($member, 'GET', '/characters/999999/mules');
        $this->assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    public function testCharacterMulesRequireAuthentication(): void
    {
        $main = $this->makeCharacter('Principal', $this->makeRank('Membre', 0));
        $this->em->flush();

        $this->client->request('GET', '/characters/' . $main->getId() . '/mules');
        $this->assertSame(401, $this->client->getResponse()->getStatusCode());
    }

    /** Routes de lecture brute supprimées (500 permanent, objets vides) : plus rien ne doit y répondre. */
    public function testRawCharacterRoutesAreGone(): void
    {
        $admin = $this->makeUser('enroleur', ['ROLE_ADMIN']);
        $this->em->flush();

        foreach (['/characters/all', '/characters/with-recruiters'] as $uri) {
            $this->requestAs($admin, 'GET', $uri);
            // 405 : le chemin correspond encore à PUT/DELETE /characters/{id}, mais plus aucun GET n'y répond.
            $this->assertContains($this->client->getResponse()->getStatusCode(), [404, 405], $uri);
        }
    }

    /** PUT /characters/{id} renvoie la fiche formatée (avant : [] à cause d'un groupe de sérialisation inexistant). */
    public function testUpdateReturnsTheFormattedCharacter(): void
    {
        $rank = $this->makeRank('Membre', 0);
        $recruiter = $this->makeCharacter('Recruteur', $rank, '-400 days');
        $member = $this->makeCharacter('Membre', $rank, '-30 days', $recruiter);
        $this->makeMule('MuleMembre', $member);
        $this->em->flush();
        $admin = $this->makeUser('enroleur', ['ROLE_ADMIN']);
        $this->em->flush();

        $body = $this->requestAs($admin, 'PUT', '/characters/' . $member->getId(), ['notes' => 'nouvelle note']);

        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertSame($member->getId(), $body['id']);
        $this->assertSame('Membre', $body['pseudo']);
        $this->assertSame('nouvelle note', $body['notes']);
        $this->assertSame($recruiter->getId(), $body['recruiter']['id']);
        $this->assertSame('MuleMembre', $body['mules'][0]['pseudo']);
    }

    /** Un rang lead avec des jours requis ne doit jamais être choisi pour un membre importé. */
    public function testImportedMemberGetsAClassicSeniorityRank(): void
    {
        $classic = $this->makeRank('Recrue', 0);
        $this->makeRank('Lead piège', 5, lead: true, recruiter: true);
        $this->makeRank('Sans palier', null);
        $recruiterRank = $this->makeRank('Enroleur', 1000, recruiter: true);
        $recruiter = $this->makeCharacter('Recruteur', $recruiterRank, '-1200 days');
        $this->em->flush();
        $admin = $this->makeUser('enroleur', ['ROLE_ADMIN']);
        $this->em->flush();

        $body = $this->requestAs($admin, 'POST', '/characters', [
            'pseudo' => 'Nouveau', 'ankamaPseudo' => 'Nouveau#1234', 'class' => 'iop',
            'recruiterId' => $recruiter->getId(),
            'recruitedAt' => (new \DateTime('-10 days'))->format('Y-m-d'),
        ]);

        $this->assertSame(200, $this->client->getResponse()->getStatusCode(), json_encode($body));
        $this->assertSame($classic->getId(), $body['rank']['id']);
        $this->assertFalse($body['rank']['lead']);
    }

    /**
     * La fiche s'ouvre partout (spec 10.1, § 10) : pour un simple membre, la liste qu'elle lit n'a
     * aucune note de gestion, et chaque geste de gestion est refusé par le serveur.
     */
    public function testTheSheetOpenedAnywhereStaysReadOnlyForASimpleMember(): void
    {
        $rank = $this->makeRank('Membre', 0);
        $target = $this->makeCharacter('Cible', $rank, '-100 days');
        $target->setNotes('note de gestion confidentielle');
        $mine = $this->makeCharacter('Moi', $rank, '-50 days');
        $this->em->flush();
        $member = $this->makeUser('simple', ['ROLE_USER'], $mine);
        $this->em->flush();
        $id = $target->getId();

        $list = $this->requestAs($member, 'GET', '/characters/');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertStringNotContainsString('confidentielle', (string) $this->client->getResponse()->getContent());
        $this->assertContains($id, array_column($list, 'id'));
        $one = $this->requestAs($member, 'GET', '/characters/' . $id);
        $this->assertSame([200, null], [$this->client->getResponse()->getStatusCode(), $one['notes'] ?? null]);

        foreach ([
            ['PUT', "/characters/$id", ['notes' => 'x']],
            ['PUT', "/characters/$id/archive", []],
            ['PUT', "/characters/$id/update-recruitment", ['recruiterId' => $mine->getId()]],
            ['PUT', "/characters/$id/update-pseudo", ['pseudo' => 'Pirate']],
            ['PUT', "/characters/$id/update-class", ['class' => 'cra']],
        ] as [$method, $uri, $body]) {
            $this->requestAs($member, $method, $uri, $body);
            $this->assertContains($this->client->getResponse()->getStatusCode(), [401, 403], "$method $uri refusé");
        }
        $this->em->clear();
        $fresh = $this->em->getRepository(\App\Entity\Characters::class)->find($id);
        $this->assertSame(['Cible', false], [$fresh->getPseudo(), $fresh->isArchived()]);
    }
}
