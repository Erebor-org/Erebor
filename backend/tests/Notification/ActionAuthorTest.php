<?php

namespace App\Tests\Notification;

use App\Tests\DatabaseTestCase;
use App\Tests\Support\HttpRecorder;

/**
 * Lot 2.5 : qui a fait l'action apparaît dans Discord (archivage d'un personnage ou d'une mule,
 * inscription sur la liste noire) et, pour la liste noire, dans l'interface.
 */
class ActionAuthorTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HttpRecorder::reset();
    }

    private function sent(string $webhook): array
    {
        return HttpRecorder::sentTo('/webhook/' . $webhook);
    }

    public function testArchivingACharacterNamesWhoDidIt(): void
    {
        $rank = $this->makeRank('Néophyte', 1);
        $leaving = $this->makeCharacter('Partant', $rank, '-200 days');
        $this->makeMule('MuleActive', $leaving);
        $vorgan = $this->makeCharacter('Vorgan', $this->makeRank('Enroleur', null, false, true));
        $this->em->flush();
        $lead = $this->makeUser('lead', ['ROLE_ADMIN'], $vorgan);
        $this->em->flush();

        $this->requestAs($lead, 'PUT', '/characters/' . $leaving->getId() . '/archive', ['isArchived' => true]);
        $this->assertResponseIsSuccessful();

        $messages = $this->sent('archivage');
        $this->assertCount(1, $messages);
        $embed = $messages[0]['embeds'][0];
        $this->assertStringContainsString('**Partant**', $embed['description']);
        $this->assertStringContainsString('avec 1 mule', $embed['description']);
        $this->assertStringContainsString('**Archivé par** : Vorgan', $embed['description']);
        $this->assertSame('Archivé par Vorgan · Système Erebor', $embed['footer']['text']);
    }

    public function testUnarchivingThroughTheSameRouteSendsNoArchiveMessage(): void
    {
        $member = $this->makeCharacter('Revenant', $this->makeRank('Néophyte', 1));
        $member->setIsArchived(true);
        $lead = $this->makeUser('lead', ['ROLE_ADMIN']);
        $this->em->flush();

        $this->requestAs($lead, 'PUT', '/characters/' . $member->getId() . '/archive', ['isArchived' => false]);
        $this->assertResponseIsSuccessful();
        $this->assertSame([], $this->sent('archivage'));
    }

    public function testArchivingAMuleNamesWhoDidItAndOnlyOnce(): void
    {
        $main = $this->makeCharacter('Principal', $this->makeRank('Néophyte', 1));
        $mule = $this->makeMule('PetiteMule', $main);
        $lead = $this->makeUser('oxalis', ['ROLE_ADMIN']);
        $this->em->flush();

        $this->requestAs($lead, 'PUT', '/mule/archive/' . $mule->getId(), ['isArchived' => true]);
        $this->assertResponseIsSuccessful();

        $messages = $this->sent('archivage');
        $this->assertCount(1, $messages);
        $embed = $messages[0]['embeds'][0];
        $this->assertSame('Archivage d\'une mule 🐴', $embed['title']);
        $this->assertStringContainsString('**PetiteMule**', $embed['description']);
        $this->assertStringContainsString('de **Principal**', $embed['description']);
        $this->assertStringContainsString('**Archivé par** : oxalis', $embed['description'], 'sans personnage lié : le nom du compte');

        HttpRecorder::reset();
        $this->requestAs($lead, 'PUT', '/mule/archive/' . $mule->getId(), ['isArchived' => true]);
        $this->assertSame([], $this->sent('archivage'), 'une mule déjà archivée ne renvoie pas de message');
    }

    public function testBlacklistEntryKeepsItsAuthorAndDate(): void
    {
        $siisko = $this->makeCharacter('Siisko', $this->makeRank('Néophyte', 1));
        $this->em->flush();
        $lead = $this->makeUser('lead', ['ROLE_ADMIN'], $siisko);
        $this->em->flush();

        $created = $this->requestAs($lead, 'POST', '/blacklist', [
            'pseudo' => 'Ombrefiel', 'ankamaPseudo' => 'ombrefiel#1', 'reason' => 'Harcèlement.',
        ]);
        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('Siisko', $created['createdBy']);
        $this->assertNotNull($created['createdAt']);

        $embed = $this->sent('blacklist')[0]['embeds'][0];
        $this->assertStringContainsString('ajouté à la blacklist par **Siisko**', $embed['description']);

        $list = $this->requestAs($lead, 'GET', '/blacklist');
        $this->assertSame('Siisko', $list[0]['createdBy']);
    }

    public function testOldBlacklistEntriesHaveNoAuthorAndADeletedAccountIsForgotten(): void
    {
        $author = $this->makeUser('auteur', ['ROLE_ADMIN']);
        $reader = $this->makeUser('lecteur', ['ROLE_ADMIN']);
        $this->em->flush();

        $this->requestAs($author, 'POST', '/blacklist', ['pseudo' => 'A', 'ankamaPseudo' => 'a#1', 'reason' => 'Raison.']);
        $this->assertResponseStatusCodeSame(201);

        // Le compte de l'auteur est supprimé : l'entrée reste, sans auteur (ON DELETE SET NULL).
        $this->em->getConnection()->executeStatement('DELETE FROM "user" WHERE id = ' . (int) $author->getId());
        $this->em->clear();

        $list = $this->requestAs($reader, 'GET', '/blacklist');
        $this->assertNull($list[0]['createdBy']);
    }
}
