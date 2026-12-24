<?php

namespace App\Tests\Controller;

use App\Entity\GuildEvent;
use App\Entity\Warning;
use App\Tests\DatabaseTestCase;

/**
 * Étape 3 du registre : contrôle des pseudos (lookup et 409), restauration de mule,
 * avertissement ouvert à la table ronde, chronique d'un membre et nouveaux événements du journal.
 */
class RegistreApiTest extends DatabaseTestCase
{
    /** @return array<string, mixed> */
    private function guild(): array
    {
        $neophyte = $this->makeRank('Néophyte', 1);
        $explorateur = $this->makeRank('Explorateur', 14);
        $gardien = $this->makeRank('Gardien', 90);
        $lead = $this->makeRank('Main du roi', null, lead: true, recruiter: true);
        $roi = $this->makeCharacter('Roi', $lead, '-900 days');
        $actif = $this->makeCharacter('Actif', $explorateur, '-40 days', $roi);
        $mule = $this->makeMule('MuleActive', $actif);
        $ancien = $this->makeCharacter('Ancien', $neophyte, '-300 days', $roi);
        $ancien->setIsArchived(true);
        $this->em->flush();

        return [
            'ranks' => compact('neophyte', 'explorateur', 'gardien', 'lead'),
            'roi' => $roi, 'actif' => $actif, 'mule' => $mule, 'ancien' => $ancien,
            'member' => $this->makeUser('membre', ['ROLE_USER'], $actif),
            'admin' => $this->makeUser('enroleur', ['ROLE_ADMIN']),
            'table' => $this->makeUser('table', ['ROLE_SUPER_ADMIN'], $roi),
        ];
    }

    private function status(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    private function newMember(string $pseudo, int $recruiterId, array $mules = []): array
    {
        return [
            'pseudo' => $pseudo, 'ankamaPseudo' => $pseudo . '#1', 'class' => 'iop',
            'recruiterId' => $recruiterId, 'recruitedAt' => (new \DateTime('-3 days'))->format('Y-m-d'),
            'mules' => $mules,
        ];
    }

    // ── lookup ────────────────────────────────────────────────────────────

    public function testLookupIsReservedToRecruiters(): void
    {
        $g = $this->guild();
        $this->em->flush();

        $this->requestAs($g['member'], 'GET', '/characters/lookup?pseudo=Actif');
        $this->assertSame(403, $this->status());
    }

    public function testLookupTellsActiveArchivedMuleAndUnknown(): void
    {
        $g = $this->guild();
        $this->em->flush();

        $found = $this->requestAs($g['admin'], 'GET', '/characters/lookup?pseudo=' . urlencode('  actif '));
        $this->assertSame(200, $this->status());
        $this->assertSame(['active', 'character', $g['actif']->getId(), 'Explorateur'], [$found['status'], $found['kind'], $found['id'], $found['rank']]);

        $found = $this->requestAs($g['admin'], 'GET', '/characters/lookup?pseudo=ANCIEN');
        $this->assertSame(['archived', 'character', $g['ancien']->getId()], [$found['status'], $found['kind'], $found['id']]);

        $found = $this->requestAs($g['admin'], 'GET', '/characters/lookup?pseudo=muleactive');
        $this->assertSame(['active', 'mule', $g['actif']->getId(), 'Actif'], [$found['status'], $found['kind'], $found['mainId'], $found['mainPseudo']]);

        $found = $this->requestAs($g['admin'], 'GET', '/characters/lookup?pseudo=Inconnu');
        $this->assertSame('unknown', $found['status']);

        $this->requestAs($g['admin'], 'GET', '/characters/lookup');
        $this->assertSame(400, $this->status());
    }

    // ── pseudo unique (409) ───────────────────────────────────────────────

    public function testCreatingAMemberWithATakenPseudoIsRefused(): void
    {
        $g = $this->guild();
        $this->em->flush();
        $roi = $g['roi']->getId();

        $body = $this->requestAs($g['admin'], 'POST', '/characters', $this->newMember('actif', $roi));
        $this->assertSame(409, $this->status());
        $this->assertSame('active', $body['conflict']['status']);

        $body = $this->requestAs($g['admin'], 'POST', '/characters', $this->newMember('Ancien', $roi));
        $this->assertSame(409, $this->status());
        $this->assertSame('archived', $body['conflict']['status']);

        // la mule déclarée porte le pseudo d'une mule existante
        $this->requestAs($g['admin'], 'POST', '/characters', $this->newMember('Nouveau', $roi, [
            ['pseudo' => 'MuleActive', 'ankamaPseudo' => 'Nouveau#1', 'class' => 'cra'],
        ]));
        $this->assertSame(409, $this->status());

        // deux fois le même pseudo dans la même inscription
        $this->requestAs($g['admin'], 'POST', '/characters', $this->newMember('Nouveau', $roi, [
            ['pseudo' => 'nouveau', 'ankamaPseudo' => 'Nouveau#1', 'class' => 'cra'],
        ]));
        $this->assertSame(400, $this->status());

        $this->requestAs($g['admin'], 'POST', '/characters', $this->newMember('Nouveau', $roi, [
            ['pseudo' => 'NouvelleMule', 'ankamaPseudo' => 'Nouveau#1', 'class' => 'cra'],
        ]));
        $this->assertSame(200, $this->status());
    }

    public function testAddingAMuleWithATakenPseudoIsRefused(): void
    {
        $g = $this->guild();
        $this->em->flush();

        $this->requestAs($g['admin'], 'POST', '/mules', [
            'pseudo' => 'Roi', 'ankamaPseudo' => 'Actif#1', 'class' => 'cra', 'characterId' => $g['actif']->getId(),
        ]);
        $this->assertSame(409, $this->status());
    }

    public function testRenamingToATakenPseudoIsRefusedButNotToOneself(): void
    {
        $g = $this->guild();
        $this->em->flush();
        $actif = $g['actif']->getId();

        $this->requestAs($g['admin'], 'PUT', "/characters/$actif/update-pseudo", ['pseudo' => 'MuleActive']);
        $this->assertSame(409, $this->status());
        $this->requestAs($g['admin'], 'PUT', "/characters/$actif/update-pseudo", ['pseudo' => 'ACTIF']);
        $this->assertSame(200, $this->status());

        $mule = $g['mule']->getId();
        $this->requestAs($g['admin'], 'PUT', "/mules/$mule/update-pseudo", ['pseudo' => 'Roi']);
        $this->assertSame(409, $this->status());
        $this->requestAs($g['admin'], 'PUT', "/mules/$mule/update-pseudo", ['pseudo' => 'MuleRenommee']);
        $this->assertSame(200, $this->status());
    }

    // ── restauration d'une mule ───────────────────────────────────────────

    public function testArchivedMuleCanBeRestoredUnlessItsMainIsArchived(): void
    {
        $g = $this->guild();
        $g['mule']->setIsArchived(true);
        $oldMule = $this->makeMule('MuleAncienne', $g['ancien']);
        $oldMule->setIsArchived(true);
        $this->em->flush();

        $this->requestAs($g['admin'], 'PUT', '/mules/' . $g['mule']->getId() . '/unarchive');
        $this->assertSame(200, $this->status());
        $this->assertFalse((bool) $this->em->getConnection()->fetchOne('SELECT is_archived FROM mules WHERE id = ?', [$g['mule']->getId()]));
        $this->assertCount(1, $this->events(GuildEvent::MULE_RETURNED));

        $this->requestAs($g['admin'], 'PUT', '/mules/' . $oldMule->getId() . '/unarchive');
        $this->assertSame(400, $this->status());

        $this->requestAs($g['admin'], 'PUT', '/mules/999999/unarchive');
        $this->assertSame(404, $this->status());
    }

    // ── avertissement depuis la fiche ─────────────────────────────────────

    public function testTheRoundTableCanWarnWithALeadAuthor(): void
    {
        $g = $this->guild();
        $this->em->flush();
        $body = ['characterId' => $g['actif']->getId(), 'authorCharacterId' => $g['roi']->getId(), 'description' => 'Absent du percepteur'];

        $this->requestAs($g['admin'], 'POST', '/warnings', $body);
        $this->assertSame(403, $this->status(), 'un Enrôleur ne peut pas avertir');

        $this->requestAs($g['table'], 'POST', '/warnings', $body);
        $this->assertSame(201, $this->status());

        $this->requestAs($g['table'], 'POST', '/warnings', ['authorCharacterId' => $g['actif']->getId()] + $body);
        $this->assertSame(400, $this->status(), 'l\'auteur doit porter un rang lead');
    }

    // ── chronique ─────────────────────────────────────────────────────────

    public function testChronicleOfAMemberWithoutEventsHasArrivalAndPromotions(): void
    {
        $g = $this->guild();
        $this->em->flush();

        $chronicle = $this->requestAs($g['member'], 'GET', '/characters/' . $g['actif']->getId() . '/chronicle');
        $this->assertSame(200, $this->status());
        // la plus récente d'abord : Explorateur (14 j) puis l'arrivée ; Gardien (90 j) pas encore atteint
        $this->assertSame(['promoted', 'joined'], array_column($chronicle, 'type'));
        $this->assertSame('Atteint le palier Explorateur.', $chronicle[0]['text']);
        $this->assertSame('Roi', $chronicle[1]['actor']);
        $this->assertStringContainsString('recruté par Roi', $chronicle[1]['text']);
    }

    public function testChronicleShowsMulesButNotMulesThatLeftWithTheirMain(): void
    {
        $g = $this->guild();
        $this->makeMule('NouvelleMule', $g['actif']);
        $this->em->flush();
        $g['mule']->setIsArchived(true);
        $this->em->flush();

        $types = array_column($this->requestAs($g['member'], 'GET', '/characters/' . $g['actif']->getId() . '/chronicle'), 'type');
        $this->assertContains('mule_added', $types);
        $this->assertContains('mule_left', $types);

        $this->em->clear();
        $actif = $this->em->find(\App\Entity\Characters::class, $g['actif']->getId());
        $actif->setIsArchived(true);
        foreach ($actif->getMules() as $m) {
            $m->setIsArchived(true);
        }
        $this->em->flush();

        // Lue par l'enrôleur : le membre vient d'être archivé, il n'a plus accès (correctif des accès).
        $types = array_column($this->requestAs($g['admin'], 'GET', '/characters/' . $actif->getId() . '/chronicle'), 'type');
        $this->assertSame(1, count(array_keys($types, 'mule_left')), 'la mule partie avec son principal ne fait pas de ligne');
        $this->assertContains('left', $types);
    }

    public function testChronicleOfAnArchivedThenReturnedMember(): void
    {
        $g = $this->guild();
        $this->em->flush();
        $id = $g['ancien']->getId();

        $this->requestAs($g['admin'], 'PUT', "/characters/$id/unarchive");
        $this->assertSame(200, $this->status());

        $types = array_column($this->requestAs($g['member'], 'GET', "/characters/$id/chronicle"), 'type');
        $this->assertSame('returned', $types[0]);
        $this->assertContains('joined', $types);
    }

    public function testWarningsAndGhostReportsAreOnlyInTheRoundTableChronicle(): void
    {
        $g = $this->guild();
        $warning = (new Warning())->setCharacter($g['actif'])->setDescription('Absent du percepteur')->setAuthorCharacter($g['roi']);
        $this->em->persist($warning);
        $this->em->flush();
        $id = $g['actif']->getId();

        $member = array_column($this->requestAs($g['member'], 'GET', "/characters/$id/chronicle"), 'type');
        $this->assertNotContains('warning', $member);

        $admin = array_column($this->requestAs($g['admin'], 'GET', "/characters/$id/chronicle"), 'type');
        $this->assertNotContains('warning', $admin);

        $table = $this->requestAs($g['table'], 'GET', "/characters/$id/chronicle");
        $this->assertContains('warning', array_column($table, 'type'));
        $this->assertSame('Roi', $table[array_search('warning', array_column($table, 'type'), true)]['actor']);

        $this->requestAs($g['member'], 'GET', '/characters/999999/chronicle');
        $this->assertSame(404, $this->status());
    }

    // ── nouveaux événements du journal ────────────────────────────────────

    public function testRenameClassAndRecruitmentCorrectionsAreRecorded(): void
    {
        $g = $this->guild();
        $this->em->flush();
        $actif = $g['actif']->getId();
        $mule = $g['mule']->getId();

        $this->requestAs($g['admin'], 'PUT', "/characters/$actif/update-pseudo", ['pseudo' => 'Renomme']);
        $this->requestAs($g['admin'], 'PUT', "/characters/$actif/update-class", ['class' => 'sram']);
        $this->requestAs($g['admin'], 'PUT', "/mules/$mule/update-class", ['class' => 'eniripsa']);
        $sameDay = $g['actif']->getRecruitedAt()->format('Y-m-d');
        $this->requestAs($g['admin'], 'PUT', "/characters/$actif/update-recruitment", ['recruitedAt' => $sameDay]);
        $this->assertCount(0, $this->events(GuildEvent::RECRUITMENT_CORRECTED), 'même jour : rien à journaliser');
        $this->requestAs($g['admin'], 'PUT', "/characters/$actif/update-recruitment", ['recruitedAt' => (new \DateTime('-60 days'))->format('Y-m-d')]);

        $renamed = $this->events(GuildEvent::RENAMED);
        $this->assertCount(1, $renamed);
        $this->assertEquals(['from' => 'Actif', 'to' => 'Renomme'], $renamed[0]['payload']); // jsonb ne garde pas l'ordre des clés

        $classes = $this->events(GuildEvent::CLASS_CHANGED);
        $this->assertCount(2, $classes);
        $this->assertSame('sram', $classes[0]['payload']['to']);
        $this->assertSame('MuleActive', $classes[1]['mule_pseudo']);

        $corrected = $this->events(GuildEvent::RECRUITMENT_CORRECTED);
        $this->assertCount(1, $corrected);
        $this->assertSame($sameDay, $corrected[0]['payload']['date']['from']);

        $texts = array_column($this->requestAs($g['member'], 'GET', "/characters/$actif/chronicle"), 'text');
        $this->assertContains('Change de nom : Actif → Renomme.', $texts);
        $this->assertContains('La mule MuleActive change de classe : Cra → Eniripsa.', $texts);
    }
}
