<?php

namespace App\Tests\Controller;

use App\Entity\GhostRound;
use App\Entity\GhostVote;
use App\Entity\GuildEvent;
use App\Entity\Member\CharacterJob;
use App\Entity\Member\PlayedCharacterProfile;
use App\Entity\Member\PlayedCharacterStuff;
use App\Entity\Referential\DofusJob;
use App\Entity\Warning;
use App\Tests\DatabaseTestCase;

/**
 * Le changement de main supprime l'ancien personnage : tout ce qui y est rattaché doit être
 * transféré avant, sinon les ON DELETE CASCADE / SET NULL effacent l'historique.
 */
class SwitchMainTest extends DatabaseTestCase
{
    public function testSwitchTransfersTheWholeHistoryToTheNewMain(): void
    {
        $classic = $this->makeRank('Sentinelle', 61); // pas un rang recruteur
        $oldMain = $this->makeCharacter('AncienMain', $classic, '-200 days');
        $mule = $this->makeMule('FuturMain', $oldMain);
        $otherMule = $this->makeMule('AutreMule', $oldMain);
        $recruit = $this->makeCharacter('Recrue', $classic, '-10 days', $oldMain);
        $this->em->flush();

        $owner = $this->makeUser('proprio', ['ROLE_ADMIN'], $oldMain);
        $voter = $this->makeUser('votant', ['ROLE_ADMIN']);
        $targetWarning = (new Warning())->setCharacter($oldMain)->setDescription('visé');
        $authoredWarning = (new Warning())->setCharacter($recruit)->setDescription('rédigé')->setAuthorCharacter($oldMain);
        $round = (new GhostRound())->setOpenedAt(new \DateTime())->setThreshold(3);
        $vote = (new GhostVote())->setRound($round)->setCharacter($oldMain)->setVoter($voter);
        foreach ([$targetWarning, $authoredWarning, $round, $vote] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();

        $oldMain->setRank($this->makeRank('Gardien', 122)); // un événement rattaché à l'ancien main
        $this->em->flush();
        $oldId = $oldMain->getId();

        $response = $this->requestAs($owner, 'POST', "/characters/$oldId/switch-with-mule/{$mule->getId()}");
        $this->assertResponseIsSuccessful();
        $newId = $response['newMain']['id'];

        $db = $this->em->getConnection();
        $this->assertFalse($db->fetchOne('SELECT 1 FROM characters WHERE id = ?', [$oldId]));
        $this->assertSame($newId, $db->fetchOne('SELECT recruiter_id FROM characters WHERE id = ?', [$recruit->getId()]),
            'les recrues suivent même si l\'ancien main n\'a pas de rang recruteur');
        $this->assertSame($newId, $db->fetchOne('SELECT character_id FROM warnings WHERE id = ?', [$targetWarning->getId()]));
        $this->assertSame($newId, $db->fetchOne('SELECT author_character_id FROM warnings WHERE id = ?', [$authoredWarning->getId()]));
        $this->assertSame($newId, $db->fetchOne('SELECT character_id FROM ghost_vote WHERE id = ?', [$vote->getId()]));
        $this->assertSame($newId, $db->fetchOne('SELECT character_id FROM "user" WHERE id = ?', [$owner->getId()]));
        $this->assertSame($newId, $db->fetchOne('SELECT main_character_id FROM mules WHERE id = ?', [$otherMule->getId()]));

        $rankEvent = $this->events(GuildEvent::RANK_CHANGED)[0];
        $this->assertSame($newId, $rankEvent['character_id'], 'le journal suit le membre');

        // Un seul événement pour le switch, pas de bruit (suppression, nouvelle mule…).
        $types = array_column($this->events(), 'type');
        $this->assertSame([GuildEvent::RANK_CHANGED, GuildEvent::MAIN_SWITCHED], $types);
        $switch = $this->events(GuildEvent::MAIN_SWITCHED)[0];
        $this->assertSame('AncienMain', $switch['payload']['oldMain']);
        $this->assertSame('FuturMain', $switch['payload']['newMain']);
        $this->assertSame($owner->getId(), $switch['actor_user_id']);

        // L'ancien main devenu mule n'est pas une « nouvelle mule ».
        $newMuleCreatedAt = $db->fetchOne('SELECT created_at FROM mules WHERE id = ?', [$response['newMule']['id']]);
        $this->assertSame($oldMain->getRecruitedAt()->format('Y-m-d'), substr($newMuleCreatedAt, 0, 10));
    }

    public function testSwitchOfAnArchivedMemberKeepsTheOriginalDepartureDate(): void
    {
        $rank = $this->makeRank('Néophyte', 1);
        $oldMain = $this->makeCharacter('Parti', $rank, '-100 days');
        $mule = $this->makeMule('SaMule', $oldMain);
        $this->em->flush();
        $oldMain->setIsArchived(true);
        $mule->setIsArchived(true);
        $this->em->flush();
        $departure = new \DateTime('2026-03-01 12:00:00');
        $this->em->getConnection()->executeStatement(
            'UPDATE characters SET archived_at = :d WHERE id = :id; ',
            ['d' => $departure->format('Y-m-d H:i:s'), 'id' => $oldMain->getId()]
        );
        $this->em->getConnection()->executeStatement('UPDATE mules SET archived_at = NULL WHERE id = ?', [$mule->getId()]);
        $this->em->clear();
        $admin = $this->makeUser('admin', ['ROLE_ADMIN']);
        $this->em->flush();

        $response = $this->requestAs($admin, 'POST', "/characters/{$oldMain->getId()}/switch-with-mule/{$mule->getId()}");
        $this->assertResponseIsSuccessful();

        $db = $this->em->getConnection();
        $this->assertSame('2026-03-01 12:00:00', $db->fetchOne('SELECT archived_at FROM characters WHERE id = ?', [$response['newMain']['id']]));
        $this->assertSame('2026-03-01 12:00:00', $db->fetchOne('SELECT archived_at FROM mules WHERE id = ?', [$response['newMule']['id']]));
    }

    /** Lots 08 et 08.1 : niveau, éléments, stuffs et métiers suivent chaque personnage dans l'échange. */
    public function testSwitchMovesTheHelpProfileWithEachCharacter(): void
    {
        $rank = $this->makeRank('Néophyte', 1);
        $oldMain = $this->makeCharacter('Iop', $rank, '-100 days');
        $mule = $this->makeMule('Eni', $oldMain);
        $untouched = $this->makeMule('Sram', $oldMain);
        $this->em->flush();
        $alchimiste = (new DofusJob(26))->setName('Alchimiste');
        $bricoleur = (new DofusJob(65))->setName('Bricoleur');
        $this->em->persist($alchimiste);
        $this->em->persist($bricoleur);
        $oldMainProfile = PlayedCharacterProfile::forCharacter($oldMain)->setLevel(200)->setElements(['FEU']);
        $oldMainProfile->setFeaturedUrl('https://d-bk.net/fr/d/iop');
        $oldMainProfile->addStuff((new PlayedCharacterStuff($oldMainProfile, 'XP sagesse', 'https://d-bk.net/fr/d/iop-xp'))->setPosition(1));
        $this->em->persist($oldMainProfile);
        $this->em->persist(PlayedCharacterProfile::forMule($mule)->setLevel(150)->setFeaturedUrl('https://www.dofusbook.net/fr/eni'));
        $this->em->persist(new CharacterJob($oldMain, null, $bricoleur, 200));
        $this->em->persist(new CharacterJob(null, $mule, $alchimiste, 100));
        $this->em->persist(new CharacterJob(null, $mule, $bricoleur, 40));
        $this->em->persist(new CharacterJob(null, $untouched, $alchimiste, 10));
        $admin = $this->makeUser('admin', ['ROLE_ADMIN']);
        $this->em->flush();

        $response = $this->requestAs($admin, 'POST', "/characters/{$oldMain->getId()}/switch-with-mule/{$mule->getId()}");
        $this->assertResponseIsSuccessful();
        $newMainId = $response['newMain']['id'];
        $newMuleId = $response['newMule']['id'];

        $db = $this->em->getConnection();
        $this->assertSame(
            [['character_id' => $newMainId, 'mule_id' => null, 'level' => 150], ['character_id' => null, 'mule_id' => $newMuleId, 'level' => 200]],
            $db->fetchAllAssociative('SELECT character_id, mule_id, level FROM played_character_profile ORDER BY level')
        );
        $stuffsOf = fn (string $column, int $id) => $db->fetchAllAssociative(
            "SELECT s.label, s.url, s.is_featured FROM played_character_stuff s JOIN played_character_profile p ON p.id = s.profile_id WHERE p.$column = ? ORDER BY s.position",
            [$id]
        );
        $this->assertSame([['label' => 'Mon stuff', 'url' => 'https://www.dofusbook.net/fr/eni', 'is_featured' => true]], $stuffsOf('character_id', $newMainId));
        $this->assertSame([
            ['label' => 'Mon stuff', 'url' => 'https://d-bk.net/fr/d/iop', 'is_featured' => true],
            ['label' => 'XP sagesse', 'url' => 'https://d-bk.net/fr/d/iop-xp', 'is_featured' => false],
        ], $stuffsOf('mule_id', $newMuleId));
        $this->assertSame(3, (int) $db->fetchOne('SELECT COUNT(*) FROM played_character_stuff'), 'aucun stuff perdu');
        $this->assertSame([[26, 100], [65, 40]], array_map(fn ($r) => [$r['job_id'], $r['level']],
            $db->fetchAllAssociative('SELECT job_id, level FROM character_job WHERE character_id = ? ORDER BY job_id', [$newMainId])));
        $this->assertSame([[65, 200]], array_map(fn ($r) => [$r['job_id'], $r['level']],
            $db->fetchAllAssociative('SELECT job_id, level FROM character_job WHERE mule_id = ?', [$newMuleId])));
        $this->assertSame(10, $db->fetchOne('SELECT level FROM character_job WHERE mule_id = ?', [$untouched->getId()]), 'les autres mules gardent leurs métiers');
        $this->assertSame(4, (int) $db->fetchOne('SELECT COUNT(*) FROM character_job'), 'rien n\'est perdu');
    }
}
