<?php

namespace App\Tests\Taverne;

use App\Entity\Characters;
use App\Taverne\Draw\ArtisanPool;
use App\Taverne\Draw\AvisPool;
use App\Taverne\Draw\DofusdlePool;
use App\Taverne\Draw\Eligibility;
use App\Taverne\Draw\ErebordlePool;
use App\Taverne\Draw\FragmentPool;
use App\Taverne\Draw\PanopliePool;
use App\Taverne\Draw\SortdlePool;
use App\Taverne\Game\DofusdleRules;
use App\Taverne\Game\ErebordleRules;
use App\Taverne\Game\SortdleRules;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Une cible incomplète n'existe pas pour le jeu (spec 10.1, § 1 et § 12) : pour chaque jeu, une
 * cible à qui il manque un champ requis n'est ni tirée, ni suggérée, ni acceptée ; une énigme déjà
 * tirée reste jouable ; le journal compte les écartées ; un membre sans recruteur sort d'Erebordle
 * et y revient quand sa fiche est complétée.
 */
class EligibilityTest extends TaverneTestCase
{
    private function eligibility(): Eligibility
    {
        return static::getContainer()->get(Eligibility::class);
    }

    private function status(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    public function testAnIncompleteMonsterIsNeitherDrawnNorSuggestedNorAccepted(): void
    {
        $player = $this->member('Siisko');
        $this->monster(1, 'Boss complet', V::MONSTER_BOSS);
        $this->monster(2, 'Boss sans zone', V::MONSTER_BOSS, complete: false);
        $this->monster(3, 'Bouftou sans zone', V::MONSTER_MONSTRE, complete: false);
        $c = static::getContainer();

        $this->assertSame([1], $c->get(DofusdlePool::class)->candidates(V::LEVEL_NORMAL));
        $this->assertSame([1], $c->get(DofusdlePool::class)->candidates(V::LEVEL_EXPERT));
        $this->assertSame([Eligibility::REGION, Eligibility::ZONE], $this->eligibility()->missing(V::DOFUSDLE)[2]);

        $found = $this->requestAs($player, 'GET', '/taverne/search/monsters?q=boss&level=NORMAL');
        $this->assertSame(['Boss complet'], array_column($found['items'], 'name'), 'pas proposé en suggestion');

        $puzzle = $this->setPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL, 1);
        try {
            $c->get(DofusdleRules::class)->evaluate($puzzle, 'Boss sans zone');
            $this->fail('un monstre incomplet est refusé');
        } catch (TaverneError $e) {
            $this->assertSame('Ce monstre n\'existe pas dans le bestiaire.', $e->getMessage(), 'comme un nom inconnu');
        }
        $this->requestAs($player, 'POST', '/taverne/dofusdle/daily/guess', ['value' => 'Boss sans zone', 'level' => 'NORMAL']);
        $this->assertSame(400, $this->status());
        $this->assertSame(0, $this->countSql('SELECT count(*) FROM taverne_play'), 'aucun essai compté, aucune partie ouverte');

        // Une énigme déjà tirée reste jouable, même si sa cible est devenue incomplète.
        $drawn = $this->setPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL, 2, '2026-12-13');
        $this->assertTrue($c->get(DofusdleRules::class)->evaluate($drawn, 'Boss sans zone')->correct);
    }

    public function testAMemberWithoutRecruiterLeavesErebordleUntilHisSheetIsComplete(): void
    {
        $player = $this->member('Siisko');
        $loner = $this->makeCharacter('Solitaire', $this->rank);
        $this->em->flush();
        $this->forgetEligibility();
        $c = static::getContainer();

        $this->assertNotContains($loner->getId(), $c->get(ErebordlePool::class)->candidates(V::LEVEL_NORMAL));
        $this->assertSame([Eligibility::RECRUITER], $this->eligibility()->missing(V::EREBORDLE)[$loner->getId()]);
        $this->assertSame([], $this->requestAs($player, 'GET', '/taverne/search/members?q=solit')['items']);
        $puzzle = $this->setPuzzle(V::EREBORDLE, V::LEVEL_NORMAL, $player->getCharacterId());
        try {
            $c->get(ErebordleRules::class)->evaluate($puzzle, 'Solitaire');
            $this->fail('un membre incomplet est refusé');
        } catch (TaverneError $e) {
            $this->assertSame('Ce membre n\'est pas dans le registre.', $e->getMessage());
        }

        // La fiche complétée, il revient dès le tirage suivant.
        $this->db->executeStatement('UPDATE characters SET recruiter_id = ? WHERE id = ?', [$this->founder->getId(), $loner->getId()]);
        $this->forgetEligibility();
        $this->assertContains($loner->getId(), $c->get(ErebordlePool::class)->candidates(V::LEVEL_NORMAL));
        $this->assertSame(['Solitaire'], array_column($this->requestAs($player, 'GET', '/taverne/search/members?q=solit')['items'], 'name'));
        $this->assertFalse($c->get(ErebordleRules::class)->evaluate($puzzle, 'Solitaire')->correct);
    }

    public function testTheOtherGamesKeepOnlyCompleteTargets(): void
    {
        $this->bestiary();
        $this->db->executeStatement("INSERT INTO dofus_item_type (id, name, super_type_id, is_active, synced_at) VALUES (16, 'Chapeau', 10, true, now()), (17, 'Cape', 11, true, now()), (1, 'Amulette', 1, true, now()), (9, 'Anneau', 3, true, now())");
        $this->db->executeStatement("INSERT INTO dofus_item (id, name, icon_id, type_id, level, set_id, is_active, synced_at) VALUES (500, 'Laine', 500, 1, 1, NULL, true, now()), (501, 'Sans icône', 999, 1, 1, NULL, true, now())");

        // Avis : un recherché sans butin avec icône n'est pas sur l'affiche ; un boss n'y est jamais.
        $this->fullMonster(1, 'Bouftou Royal', V::MONSTER_BOSS, 40, 101, 1, [1], [11]);
        $this->fullMonster(2, 'Tofu Royal', V::MONSTER_BOSS, 60, 102, 1, [1], [11]);
        $this->fullMonster(21, 'Sam Sagaz', V::MONSTER_AVIS, 20, 101, 1, [1], [11]);
        $this->fullMonster(22, 'Maître Boulet', V::MONSTER_AVIS, 30, 102, 1, [1], [11]);
        $this->db->executeStatement("UPDATE dofus_monster SET drops = '[500]' WHERE id IN (1, 21)");
        $this->db->executeStatement("UPDATE dofus_monster SET drops = '[501]' WHERE id IN (2, 22)");
        $this->forgetEligibility();
        $this->assertSame([21], static::getContainer()->get(AvisPool::class)->candidates(V::LEVEL_NORMAL));
        $this->assertSame([Eligibility::LOOT], $this->eligibility()->missing(V::AVIS)[22]);
        $this->assertArrayNotHasKey(1, $this->eligibility()->missing(V::AVIS), 'un boss n\'est pas une cible de l\'Avis');

        // Fragment : un boss sans famille n'est pas tiré ; la zone n'est pas requise.
        $this->fullMonster(3, 'Boss sans famille', V::MONSTER_BOSS, 70, 999, 1, [], []);
        $fragment = static::getContainer()->get(FragmentPool::class)->candidates(V::LEVEL_NORMAL);
        $this->assertSame([1, 2], array_values(array_filter($fragment, fn (int $id) => $id > 0)));

        // Sortdle : un sort sans coût en PA est écarté ; « aucun » élément est une vraie valeur.
        $this->db->executeStatement("INSERT INTO dofus_breed (id, name, short_name, spell_ids, is_active, synced_at) VALUES (8, 'Iop', 'Iop', '[]', true, now())");
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO dofus_spell (id, name, icon_id, breed_id, description, is_active, synced_at, ap_cost, min_level, spell_order, elements) VALUES
              (13106, 'Pression', 11830, 8, '', true, now(), 3, 1, 1, '["Terre"]'),
              (13107, 'Bond', 11831, 8, '', true, now(), 4, 10, 6, '[]'),
              (13156, 'Sans PA', 11855, 8, '', true, now(), NULL, 90, 22, '["Terre"]')
            SQL);
        $this->forgetEligibility();
        $this->assertSame([13106, 13107], static::getContainer()->get(SortdlePool::class)->candidates(V::LEVEL_NORMAL));
        $this->assertArrayNotHasKey(13156, static::getContainer()->get(SortdleRules::class)->playable());

        // Panoplie : une seule pièce sans type écarte la panoplie (son emplacement serait faux).
        $this->db->executeStatement("INSERT INTO dofus_item_set (id, name, item_ids, level, is_active, synced_at) VALUES (10, 'Complète', '[]', 150, true, now()), (11, 'Pièce sans type', '[]', 150, true, now())");
        foreach ([[601, 16, 10], [602, 17, 10], [603, 1, 10], [604, 9, 10], [611, 16, 11], [612, 17, 11], [613, 1, 11], [614, null, 11]] as [$id, $type, $set]) {
            $this->db->executeStatement('INSERT INTO dofus_item (id, name, icon_id, type_id, level, set_id, is_active, synced_at) VALUES (?, ?, 500, ?, 150, ?, true, now())', [$id, 'Pièce ' . $id, $type, $set]);
        }
        $this->forgetEligibility();
        $this->assertSame([10], static::getContainer()->get(PanopliePool::class)->candidates(V::LEVEL_NORMAL));
        $this->assertSame([Eligibility::PIECE], $this->eligibility()->missing(V::PANOPLIE)[11]);

        // Chaîne d'artisan : une ressource sans icône écarte toute sa recette (au lieu d'en disparaître).
        $this->db->executeStatement("INSERT INTO dofus_job (id, name, position, is_active, synced_at) VALUES (26, 'Alchimiste', 1, true, now())");
        foreach ([[701, 'Blé'], [702, 'Orge'], [703, 'Houblon'], [704, 'Eau'], [705, 'Sel'], [801, 'Pain'], [802, 'Bière'], [803, 'Potion'], [804, 'Soupe']] as [$id, $name]) {
            $this->db->executeStatement('INSERT INTO dofus_item (id, name, icon_id, type_id, level, set_id, is_active, synced_at) VALUES (?, ?, 500, 1, 10, NULL, true, now())', [$id, $name]);
        }
        foreach ([[801, [[701, 2], [501, 1]]], [802, [[701, 3], [702, 1]]], [803, [[702, 5], [704, 4]]], [804, [[704, 2], [705, 3]]]] as [$id, $ings]) {
            $json = json_encode(array_map(fn ($i) => ['qty' => $i[1], 'itemId' => $i[0]], $ings));
            $this->db->executeStatement('INSERT INTO dofus_recipe (result_id, job_id, ingredients, is_active, synced_at) VALUES (?, 26, CAST(? AS jsonb), true, now())', [$id, $json]);
        }
        $this->forgetEligibility();
        $this->assertSame([Eligibility::INGREDIENT], $this->eligibility()->missing(V::ARTISAN)[801]);
        $this->assertNotContains(801, static::getContainer()->get(ArtisanPool::class)->candidates(V::LEVEL_NORMAL), 'le Pain et sa ressource sans icône');
    }

    public function testTheNightCountsExcludedTargetsAndLeadsSeeTheSheetsToComplete(): void
    {
        $lead = $this->makeUser('meneur', ['ROLE_ADMIN']);
        $this->member('Siisko');
        $loner = $this->makeCharacter('Solitaire', $this->rank);
        $this->em->flush();
        $this->monster(1, 'Boss complet', V::MONSTER_BOSS);
        $this->monster(2, 'Boss sans zone', V::MONSTER_BOSS, complete: false);

        $tester = new CommandTester((new Application(static::$kernel))->find('app:taverne:nuit'));
        $tester->execute([]);
        $out = $tester->getDisplay();
        $this->assertStringContainsString('Dofusdle : 1 écartées sur 2 (région : 1, zone : 1)', $out);
        $this->assertStringContainsString('Erebordle : 1 écartées sur 2 (recruteur : 1)', $out);

        $list = $this->requestAs($lead, 'GET', '/registre/outils/erebordle');
        $this->assertSame([[$loner->getId(), 'Solitaire', ['recruteur']]], array_map(fn (array $m) => [$m['id'], $m['pseudo'], $m['missing']], $list['members']));
        $this->assertSame(1, $this->requestAs($lead, 'GET', '/registre/outils/resume')['erebordle']);

        $this->requestAs($this->member('Lambda'), 'GET', '/registre/outils/erebordle');
        $this->assertSame(403, $this->status(), 'les leads seulement');
    }
}
