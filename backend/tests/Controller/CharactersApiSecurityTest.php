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
}
