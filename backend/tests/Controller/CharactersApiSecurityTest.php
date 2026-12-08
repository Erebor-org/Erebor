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
        $this->assertSame(['id', 'pseudo', 'class', 'rank'], array_keys($list[0]));
        $this->assertSame(['id' => $lead->getId(), 'name' => 'Bras droit'], $list[0]['rank']);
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
        $member = $this->makeUser('membre', ['ROLE_USER']);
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
}
