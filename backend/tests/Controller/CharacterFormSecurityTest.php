<?php

namespace App\Tests\Controller;

use App\Entity\Blacklist;
use App\Entity\Characters;
use App\Tests\DatabaseTestCase;

/**
 * Le formulaire d'import de membre doit être refusé par le serveur s'il est incomplet
 * (recruteur, pseudos, classe, date), et les actions d'écriture sur /characters/{id}
 * ne doivent pas être ouvertes à un simple membre (ROLE_USER).
 */
class CharacterFormSecurityTest extends DatabaseTestCase
{
    private function validPayload(Characters $recruiter): array
    {
        return [
            'pseudo' => 'NouvelleRecrue',
            'ankamaPseudo' => 'recrue#1234',
            'class' => 'iop',
            'recruitedAt' => (new \DateTime('-1 day'))->format('Y-m-d'),
            'recruiterId' => $recruiter->getId(),
            'notes' => '',
        ];
    }

    private function setUpGuild(): array
    {
        $this->makeRank('Recrue', 0);
        $enroleurRank = $this->makeRank('Enroleur', 1000, false, true);
        $recruiter = $this->makeCharacter('Enroleur', $enroleurRank, '-400 days');
        $this->em->flush();
        $admin = $this->makeUser('enroleur', ['ROLE_ADMIN'], $recruiter);
        $this->em->flush();

        return [$admin, $recruiter];
    }

    private function countCharacters(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM characters');
    }

    public function testImportWithAllFieldsSucceeds(): void
    {
        [$admin, $recruiter] = $this->setUpGuild();

        $body = $this->requestAs($admin, 'POST', '/characters', $this->validPayload($recruiter));

        $this->assertResponseIsSuccessful();
        $this->assertSame($recruiter->getId(), $body['recruiter']['id']);
    }

    /** @return iterable<string, array{0: callable(array): array}> */
    public static function incompletePayloads(): iterable
    {
        yield 'sans recruteur' => [fn (array $p) => array_diff_key($p, ['recruiterId' => 1])];
        yield 'recruteur null' => [fn (array $p) => ['recruiterId' => null] + $p];
        yield 'recruteur inexistant' => [fn (array $p) => ['recruiterId' => 999999] + $p];
        yield 'pseudo vide' => [fn (array $p) => ['pseudo' => '   '] + $p];
        yield 'pseudo Ankama absent' => [fn (array $p) => array_diff_key($p, ['ankamaPseudo' => 1])];
        yield 'classe inconnue' => [fn (array $p) => ['class' => 'paladin'] + $p];
        yield 'date absente' => [fn (array $p) => array_diff_key($p, ['recruitedAt' => 1])];
        yield 'date future' => [fn (array $p) => ['recruitedAt' => (new \DateTime('+3 days'))->format('Y-m-d')] + $p];
        yield 'mule incomplète' => [fn (array $p) => ['mules' => [['pseudo' => 'Mule', 'class' => 'cra']]] + $p];
    }

    /** @dataProvider incompletePayloads */
    public function testIncompleteImportIsRejected(callable $mutate): void
    {
        [$admin, $recruiter] = $this->setUpGuild();
        $before = $this->countCharacters();

        $this->requestAs($admin, 'POST', '/characters', $mutate($this->validPayload($recruiter)));

        $this->assertSame(400, $this->client->getResponse()->getStatusCode());
        $this->assertSame($before, $this->countCharacters());
    }

    public function testBlacklistedPseudoIsRejectedServerSide(): void
    {
        [$admin, $recruiter] = $this->setUpGuild();
        $this->em->persist((new Blacklist())->setPseudo('NOUVELLERECRUE')->setAnkamaPseudo('x#1')->setReason('test'));
        $this->em->flush();

        $this->requestAs($admin, 'POST', '/characters', $this->validPayload($recruiter));

        $this->assertSame(400, $this->client->getResponse()->getStatusCode());
    }

    public function testSimpleMemberCannotImport(): void
    {
        [, $recruiter] = $this->setUpGuild();
        $member = $this->makeUser('membre', ['ROLE_USER']);
        $this->em->flush();

        $this->requestAs($member, 'POST', '/characters', $this->validPayload($recruiter));

        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    /** @return iterable<string, array{string, string, ?array}> */
    public static function adminOnlyWrites(): iterable
    {
        yield 'archiver' => ['PUT', '/characters/%d/archive', ['isArchived' => true]];
        yield 'désarchiver' => ['PUT', '/characters/%d/unarchive', null];
        yield 'modifier' => ['PUT', '/characters/%d', ['pseudo' => 'Pirate']];
        yield 'supprimer' => ['DELETE', '/characters/%d', null];
        yield 'changer le recrutement' => ['PUT', '/characters/%d/update-recruitment', ['recruiterId' => null]];
    }

    /** @dataProvider adminOnlyWrites */
    public function testSimpleMemberCannotWriteOtherCharacters(string $method, string $uri, ?array $json): void
    {
        [, $recruiter] = $this->setUpGuild();
        $member = $this->makeUser('membre', ['ROLE_USER']);
        $this->em->flush();

        $this->requestAs($member, $method, sprintf($uri, $recruiter->getId()), $json);

        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testMemberCanRenameOwnCharacterButNotSomeoneElse(): void
    {
        [, $recruiter] = $this->setUpGuild();
        $own = $this->makeCharacter('MonPerso', $recruiter->getRank());
        $this->em->flush();
        $member = $this->makeUser('membre', ['ROLE_USER'], $own);
        $this->em->flush();

        $this->requestAs($member, 'PUT', sprintf('/characters/%d/update-pseudo', $own->getId()), ['pseudo' => 'NouveauNom']);
        $this->assertResponseIsSuccessful();

        $this->requestAs($member, 'PUT', sprintf('/characters/%d/update-pseudo', $recruiter->getId()), ['pseudo' => 'Pirate']);
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testSingularMuleArchiveRouteRequiresAuthentication(): void
    {
        [, $recruiter] = $this->setUpGuild();
        $mule = $this->makeMule('Mulette', $recruiter);
        $this->em->flush();

        $this->client->request('PUT', sprintf('/mule/archive/%d', $mule->getId()), [], [], ['CONTENT_TYPE' => 'application/json'], '{"isArchived":true}');

        $this->assertSame(401, $this->client->getResponse()->getStatusCode());
    }

    public function testSavingANoteKeepsTheRecruiter(): void
    {
        [$admin, $recruiter] = $this->setUpGuild();
        $recruit = $this->makeCharacter('Recrue', $recruiter->getRank(), '-10 days', $recruiter);
        $this->em->flush();

        $this->requestAs($admin, 'PUT', sprintf('/characters/%d', $recruit->getId()), ['notes' => 'Très actif']);

        $this->assertResponseIsSuccessful();
        $recruiterId = $this->em->getConnection()->fetchOne('SELECT recruiter_id FROM characters WHERE id = ?', [$recruit->getId()]);
        $this->assertSame($recruiter->getId(), (int) $recruiterId);
    }

    public function testRegistrationIgnoresRolesSentByTheClient(): void
    {
        [, $recruiter] = $this->setUpGuild();
        $free = $this->makeCharacter('Libre', $recruiter->getRank());
        $this->em->flush();

        $this->client->request('POST', '/register', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'username' => 'intrus', 'password' => 'secret123', 'pseudo' => 'Libre', 'characterId' => $free->getId(),
            'roles' => ['ROLE_OWNERS', 'ROLE_DAMS'], 'rank' => 'owner',
        ]));

        $this->assertLessThan(300, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        $roles = $this->em->getConnection()->fetchOne('SELECT roles FROM "user" WHERE username = ?', ['intrus']);
        $this->assertSame(['ROLE_USER'], json_decode($roles, true));
        $this->assertNull($this->em->getConnection()->fetchOne('SELECT character_id FROM "user" WHERE username = ?', ['intrus']), 'un personnage envoyé par son numéro est ignoré');
    }

    // ------------------------------------------------------------------ deuxième vague

    public function testUpdateRefusesRankArchiveAndAccountFields(): void
    {
        [$admin, $recruiter] = $this->setUpGuild();
        $recruit = $this->makeCharacter('Recrue', $recruiter->getRank(), '-10 days', $recruiter);
        $this->em->flush();

        foreach ([['rankId' => $recruiter->getRank()->getId()], ['isArchived' => true], ['userId' => 1]] as $payload) {
            $this->requestAs($admin, 'PUT', sprintf('/characters/%d', $recruit->getId()), $payload);
            $this->assertSame(400, $this->client->getResponse()->getStatusCode(), json_encode($payload));
        }
    }

    public function testRecruiterCannotBeRemovedOrSetToAnArchivedMember(): void
    {
        [$admin, $recruiter] = $this->setUpGuild();
        $recruit = $this->makeCharacter('Recrue', $recruiter->getRank(), '-10 days', $recruiter);
        $gone = $this->makeCharacter('Parti', $recruiter->getRank());
        $gone->setIsArchived(true);
        $this->em->flush();
        $uri = sprintf('/characters/%d/update-recruitment', $recruit->getId());

        $this->requestAs($admin, 'PUT', $uri, ['recruiterId' => null]);
        $this->assertSame(400, $this->client->getResponse()->getStatusCode());
        $this->requestAs($admin, 'PUT', $uri, ['recruiterId' => $gone->getId()]);
        $this->assertSame(400, $this->client->getResponse()->getStatusCode());
        $this->requestAs($admin, 'PUT', $uri, ['recruitedAt' => 'pas une date']);
        $this->assertSame(400, $this->client->getResponse()->getStatusCode());

        $this->em->clear();
        $this->assertSame($recruiter->getId(), $this->em->find(Characters::class, $recruit->getId())->getRecruiter()->getId());
    }

    public function testUserCharacterSelfLinkEndpointIsGone(): void
    {
        [, $recruiter] = $this->setUpGuild();
        $member = $this->makeUser('membre', ['ROLE_USER']);
        $this->em->flush();

        $this->requestAs($member, 'PUT', '/user/character', ['characterId' => $recruiter->getId()]);

        $this->assertContains($this->client->getResponse()->getStatusCode(), [404, 405]);
    }

    public function testMuleCreationIsValidatedServerSide(): void
    {
        [$admin, $recruiter] = $this->setUpGuild();
        $gone = $this->makeCharacter('Parti', $recruiter->getRank());
        $gone->setIsArchived(true);
        $this->em->persist((new Blacklist())->setPseudo('Banni')->setAnkamaPseudo('banni#1')->setReason('test'));
        $this->em->flush();
        $valid = ['pseudo' => 'Mulette', 'ankamaPseudo' => 'mule#1', 'class' => 'cra', 'characterId' => $recruiter->getId()];

        foreach ([
            ['pseudo' => '   '] + $valid,
            ['class' => 'paladin'] + $valid,
            ['pseudo' => ' banni '] + $valid,
            ['characterId' => $gone->getId()] + $valid,
        ] as $payload) {
            $this->requestAs($admin, 'POST', '/mules', $payload);
            $this->assertSame(400, $this->client->getResponse()->getStatusCode(), json_encode($payload));
        }

        $this->requestAs($admin, 'POST', '/mules', ['isArchived' => true] + $valid);
        $this->assertSame(201, $this->client->getResponse()->getStatusCode());
        $this->assertFalse((bool) $this->em->getConnection()->fetchOne("SELECT is_archived FROM mules WHERE pseudo = 'Mulette'"));
    }

    public function testMemberCanEditOwnMulesButNotOthers(): void
    {
        [, $recruiter] = $this->setUpGuild();
        $own = $this->makeCharacter('MonPerso', $recruiter->getRank());
        $ownMule = $this->makeMule('MaMule', $own);
        $otherMule = $this->makeMule('AutreMule', $recruiter);
        $this->em->flush();
        $member = $this->makeUser('membre', ['ROLE_USER'], $own);
        $this->em->flush();

        $this->requestAs($member, 'PUT', sprintf('/mules/%d/update-pseudo', $ownMule->getId()), ['pseudo' => 'Renommée']);
        $this->assertResponseIsSuccessful();
        $this->requestAs($member, 'PUT', sprintf('/mules/%d/update-class', $ownMule->getId()), ['class' => 'sram']);
        $this->assertResponseIsSuccessful();
        $this->requestAs($member, 'PUT', sprintf('/mules/%d/update-pseudo', $otherMule->getId()), ['pseudo' => 'Pirate']);
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
        $this->requestAs($member, 'POST', '/mules', ['pseudo' => 'X', 'ankamaPseudo' => 'x#1', 'class' => 'cra', 'characterId' => $own->getId()]);
        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testBlacklistTrimsValuesAndMatchesDespiteSpaces(): void
    {
        [$admin, $recruiter] = $this->setUpGuild();

        $this->requestAs($admin, 'POST', '/blacklist', ['pseudo' => '  Fourbe ', 'ankamaPseudo' => ' fourbe#9 ', 'reason' => ' vol ']);
        $this->assertSame(201, $this->client->getResponse()->getStatusCode());
        $this->assertSame('Fourbe', $this->em->getConnection()->fetchOne("SELECT pseudo FROM blacklist WHERE ankama_pseudo = 'fourbe#9'"));

        $this->requestAs($admin, 'POST', '/blacklist', ['pseudo' => '   ', 'ankamaPseudo' => 'a#1', 'reason' => 'x']);
        $this->assertSame(400, $this->client->getResponse()->getStatusCode());

        $this->requestAs($admin, 'POST', '/characters', ['pseudo' => 'fourbe'] + $this->validPayload($recruiter));
        $this->assertSame(400, $this->client->getResponse()->getStatusCode());
    }

    public function testAdminUserScreenUnlinksAndRefusesAlreadyLinkedCharacter(): void
    {
        [$admin, $recruiter] = $this->setUpGuild();
        $owner = $this->makeUser('meneur', ['ROLE_OWNERS']);
        $other = $this->makeUser('autre', ['ROLE_USER']);
        $this->em->flush();

        // $admin est déjà lié à $recruiter : impossible de le lier aussi à « autre ».
        $this->requestAs($owner, 'PUT', sprintf('/admin/users/%d', $other->getId()), ['characterId' => $recruiter->getId()]);
        $this->assertSame(409, $this->client->getResponse()->getStatusCode());

        // « Aucun personnage » délie vraiment le compte.
        $this->requestAs($owner, 'PUT', sprintf('/admin/users/%d', $admin->getId()), ['characterId' => null]);
        $this->assertResponseIsSuccessful();
        $this->assertNull($this->em->getConnection()->fetchOne('SELECT character_id FROM "user" WHERE id = ?', [$admin->getId()]));

        $this->requestAs($owner, 'PUT', sprintf('/admin/users/%d', $other->getId()), ['roles' => ['ROLE_GOD']]);
        $this->assertSame(400, $this->client->getResponse()->getStatusCode());
    }
}
