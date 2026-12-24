<?php

namespace App\Tests\Controller;

use App\Entity\Characters;
use App\Entity\User;
use App\Tests\DatabaseTestCase;

/**
 * GET /registre/outils/resume : chaque compteur n'est renvoyé qu'à qui peut ouvrir l'outil,
 * un simple membre est refusé, et l'appel n'ouvre aucune manche fantôme.
 */
class RegistreToolsSummaryTest extends DatabaseTestCase
{
    private User $owner;
    private User $tableRonde;
    private User $enroleur;
    private User $member;
    private Characters $ghost;

    protected function setUp(): void
    {
        parent::setUp();
        $seniority = $this->makeRank('Néophyte', 1);
        $lead = $this->makeRank('Vieux roi', null, true, true);
        $troubadour = $this->makeRank('Troubadour', null);
        $king = $this->makeCharacter('LeRoi', $lead, '-900 days');
        $this->makeCharacter('Barde', $troubadour, '-400 days');
        $archivedLead = $this->makeCharacter('AncienRoi', $lead, '-900 days');
        $archivedLead->setIsArchived(true);
        $this->ghost = $this->makeCharacter('Fantome', $seniority, '-200 days');
        $this->makeCharacter('Present', $seniority, '-200 days');
        $this->em->flush();

        $this->owner = $this->makeUser('meneur', ['ROLE_OWNERS'], $king);
        $this->tableRonde = $this->makeUser('conseiller', ['ROLE_SUPER_ADMIN']);
        $this->enroleur = $this->makeUser('enroleur', ['ROLE_ADMIN']);
        $this->member = $this->makeUser('membre', ['ROLE_USER']);
        $this->em->flush();
    }

    private function seed(): void
    {
        $this->requestAs($this->owner, 'POST', '/blacklist', ['pseudo' => 'Banni', 'ankamaPseudo' => 'Banni#1', 'reason' => 'Triche']);
        $this->assertResponseStatusCodeSame(201);
        $this->requestAs($this->enroleur, 'POST', "/ghost/characters/{$this->ghost->getId()}/vote", ['reason' => 'Absent depuis trois semaines']);
        $this->assertResponseIsSuccessful();
        $this->requestAs($this->owner, 'POST', '/warnings', [
            'characterId' => $this->ghost->getId(),
            'authorCharacterId' => $this->owner->getCharacterId(),
            'description' => 'Absence prolongée sans prévenir',
        ]);
        $this->assertResponseStatusCodeSame(201);
    }

    public function testOwnerGetsEveryCounter(): void
    {
        $this->seed();
        $summary = $this->requestAs($this->owner, 'GET', '/registre/outils/resume');

        $this->assertResponseIsSuccessful();
        $this->assertSame([
            'portes' => 0,
            'blacklist' => 1,
            'ghosts' => 1,
            'erebordle' => 4, // les principaux actifs sans recruteur : fiches à compléter pour Erebordle
            'warnings' => 1,
            'ranks' => 2, // LeRoi et Barde ; l'ancien roi archivé ne compte pas
            'users' => 4,
        ], $summary);
    }

    public function testTableRondeSeesWarningsButNotOwnerTools(): void
    {
        $this->seed();
        $summary = $this->requestAs($this->tableRonde, 'GET', '/registre/outils/resume');

        $this->assertResponseIsSuccessful();
        $this->assertSame(['portes' => 0, 'blacklist' => 1, 'ghosts' => 1, 'erebordle' => 4, 'warnings' => 1], $summary);
    }

    public function testEnroleurSeesOnlyHisTools(): void
    {
        $summary = $this->requestAs($this->enroleur, 'GET', '/registre/outils/resume');

        $this->assertResponseIsSuccessful();
        $this->assertSame(['portes' => 0, 'blacklist' => 0, 'ghosts' => 0, 'erebordle' => 4], $summary);
    }

    public function testMemberIsRefused(): void
    {
        $this->requestAs($this->member, 'GET', '/registre/outils/resume');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testSummaryOpensNoGhostRound(): void
    {
        $this->requestAs($this->owner, 'GET', '/registre/outils/resume');
        $this->assertResponseIsSuccessful();
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM ghost_round'));
    }
}
