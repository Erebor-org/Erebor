<?php

namespace App\Tests\Taverne;

use App\Entity\Member\CharacterJob;
use App\Entity\Referential\DofusJob;
use App\Taverne\Game\DofusdleRules;
use App\Taverne\Game\ErebordleRules;
use App\Taverne\Game\Feedback as F;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;

/**
 * Les règles de Dofusdle et d'Erebordle (spec 10, § 12 « Chaque jeu ») : retours des colonnes
 * (vert, orange, rouge, flèches) sur des cas connus, vivier du niveau, indices, et jamais la
 * réponse dans un retour.
 */
class GameRulesTest extends TaverneTestCase
{
    private function dofusdle(): DofusdleRules
    {
        return static::getContainer()->get(DofusdleRules::class);
    }

    private function erebordle(): ErebordleRules
    {
        return static::getContainer()->get(ErebordleRules::class);
    }

    private function monsters(): void
    {
        $this->bestiary();
        // La réponse : Bouftou Royal, boss, niveau 40, Bouftous, Amakna (Champs de Cania, Coin des Bouftous).
        $this->fullMonster(1, 'Bouftou Royal', V::MONSTER_BOSS, 40, 101, 1, [1], [11, 12]);
        $this->fullMonster(2, 'Tofu Royal', V::MONSTER_BOSS, 60, 102, 1, [1, 2], [12, 21]);
        $this->fullMonster(3, 'Dragoeuf Ardoise', V::MONSTER_AVIS, 20, 201, 2, [2], [21]);
        $this->fullMonster(4, 'Bouftou', V::MONSTER_MONSTRE, 10, 101, 1, [1], [11, 12]);
        $this->fullMonster(5, 'Bouftou', V::MONSTER_MONSTRE, 12, 101, 1, [1], [12]); // homonyme
        $this->fullMonster(6, 'Kwak de Glace', V::MONSTER_QUETE, 40, 201, 2, [], []);
    }

    public function testDofusdleColumns(): void
    {
        $this->monsters();
        $puzzle = $this->setPuzzle(V::DOFUSDLE, V::LEVEL_EXPERT, 1);

        $tofu = $this->dofusdle()->evaluate($puzzle, 'tofu royal');
        $this->assertFalse($tofu->correct);
        $this->assertSame(['Amakna', 'Astrub'], $tofu->feedback['region']['value']);
        $this->assertSame(F::PARTIAL, $tofu->feedback['region']['state'], 'une région commune');
        $this->assertSame(F::PARTIAL, $tofu->feedback['zone']['state'], 'une sous-zone commune');
        $this->assertSame([F::BAD, F::DOWN], [$tofu->feedback['level']['state'], $tofu->feedback['level']['arrow']], '60 > 40 : la réponse est plus bas');
        $this->assertSame(F::PARTIAL, $tofu->feedback['family']['state'], 'même super-famille');
        $this->assertSame(['Boss de donjon', F::GOOD], [$tofu->feedback['type']['value'], $tofu->feedback['type']['state']]);

        $dragoeuf = $this->dofusdle()->evaluate($puzzle, 3);
        $this->assertSame([F::BAD, F::BAD, F::UP, F::BAD, F::BAD], [$dragoeuf->feedback['region']['state'], $dragoeuf->feedback['zone']['state'], $dragoeuf->feedback['level']['arrow'], $dragoeuf->feedback['family']['state'], $dragoeuf->feedback['type']['state']]);

        $bouftou = $this->dofusdle()->evaluate($puzzle, 'Bouftou');
        $this->assertSame([F::GOOD, F::GOOD, F::GOOD], [$bouftou->feedback['region']['state'], $bouftou->feedback['zone']['state'], $bouftou->feedback['family']['state']]);
        $this->assertSame(4, $bouftou->guess['id'], 'deux homonymes : le plus petit id');
        $this->assertSame(4, $this->dofusdle()->evaluate($puzzle, 5)->guess['id']);

        $right = $this->dofusdle()->evaluate($puzzle, 'BOUFTOU ROYAL');
        $this->assertTrue($right->correct);

        foreach ([$tofu, $dragoeuf, $bouftou] as $wrong) {
            $json = json_encode([$wrong->guess, $wrong->feedback], JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('Bouftou Royal', $json, 'jamais la réponse dans un retour');
        }
    }

    public function testDofusdleTwinWithTheSameColumnsWins(): void
    {
        $this->monsters();
        // Un jumeau de la réponse : mêmes régions, zones, niveau, famille et type.
        $this->fullMonster(7, 'Bouftou Royal Doré', V::MONSTER_BOSS, 40, 101, 1, [1], [11, 12]);
        $puzzle = $this->setPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL, 1);

        $twin = $this->dofusdle()->evaluate($puzzle, 'Bouftou Royal Doré');
        $this->assertTrue($twin->correct, 'tout vert : gagné (décision du 17 décembre 2026)');
        $this->assertFalse($twin->miss);
        $this->assertTrue($twin->guess['twin']);
        $this->assertSame([F::GOOD], array_values(array_unique(array_map(fn (array $c) => $c['state'], $twin->feedback))));

        $right = $this->dofusdle()->evaluate($puzzle, 'Bouftou Royal');
        $this->assertTrue($right->correct);
        $this->assertArrayNotHasKey('twin', $right->guess, 'la vraie réponse n\'est pas un jumeau');
        $this->assertArrayNotHasKey('twin', $this->dofusdle()->evaluate($puzzle, 'Tofu Royal')->guess);
    }

    public function testDofusdleNormalOnlyAcceptsBosses(): void
    {
        $this->monsters();
        $puzzle = $this->setPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL, 1);
        $this->assertFalse($this->dofusdle()->evaluate($puzzle, 'Tofu Royal')->correct, 'un boss : accepté');
        $expert = $this->setPuzzle(V::DOFUSDLE, V::LEVEL_EXPERT, 1);
        $this->assertFalse($this->dofusdle()->evaluate($expert, 'Dragoeuf Ardoise')->correct, 'un avis de recherche : accepté en Expert');
        foreach (['Dragoeuf Ardoise', 'Bouftou'] as $outside) {
            try {
                $this->dofusdle()->evaluate($puzzle, $outside);
                $this->fail($outside . ' hors du vivier Normal');
            } catch (TaverneError $e) {
                $this->assertSame('invalid', $e->error);
                $this->assertStringContainsString('boss de donjon', $e->getMessage());
            }
        }
        $this->expectExceptionObject(TaverneError::invalid('Ce monstre n\'existe pas dans le bestiaire.'));
        $this->dofusdle()->evaluate($puzzle, 'Wa Wobot');
    }

    public function testDofusdleHints(): void
    {
        $this->monsters();
        $puzzle = $this->setPuzzle(V::DOFUSDLE, V::LEVEL_EXPERT, 1);
        $rules = $this->dofusdle();
        $this->assertSame(['letter', 'zone', 'silhouette'], array_map(fn ($n) => $rules->hint($puzzle, $n)['kind'], [1, 2, 3]), 'première lettre, zone, puis silhouette');
        $this->assertSame('B', $rules->hint($puzzle, 1)['value']);
        $this->assertSame(['Champs de Cania', 'Coin des Bouftous'], $rules->hint($puzzle, 2)['value']);
        $this->assertArrayNotHasKey('image', $rules->hint($puzzle, 3), 'l\'adresse vient du jeton, jamais du pack');
        $this->assertSame('images/monsters/1.webp', $rules->silhouetteSource($puzzle));

        $kwak = $this->setPuzzle(V::DOFUSDLE, V::LEVEL_EXPERT, 6, '2026-12-15');
        $this->assertSame('Ce monstre n\'a pas de zone connue.', $rules->hint($kwak, 2)['empty']);
    }

    public function testErebordleColumns(): void
    {
        $neophyte = $this->rank;
        $gardien = $this->makeRank('Gardien', 122);
        $conseiller = $this->makeRank('Conseiller', null, true, true);
        $this->em->flush();
        $recruiter = $this->makeCharacter('Siisko', $gardien, '-400 days', $this->founder);
        $answer = $this->makeCharacter('Bardrum', $gardien, '2026-06-10', $recruiter);
        $guess = $this->makeCharacter('Murdrab', $neophyte, '2026-03-02', $this->founder);
        $lead = $this->makeCharacter('Lyra', $conseiller, '2026-09-20', $recruiter);
        $guess->setClass('cra');
        $this->makeMule('Mule1', $answer);
        $this->makeMule('Mule2', $answer);
        $this->makeMule('Mule3', $guess);
        $this->em->flush();
        $alchimie = (new DofusJob(26))->setName('Alchimiste')->setCategory(DofusJob::RECOLTE);
        $paysan = (new DofusJob(28))->setName('Paysan')->setCategory(DofusJob::RECOLTE);
        $this->em->persist($alchimie);
        $this->em->persist($paysan);
        foreach ([[$answer, $alchimie], [$answer, $paysan], [$guess, $paysan], [$lead, $alchimie], [$lead, $paysan]] as [$c, $j]) {
            $this->em->persist(new CharacterJob($c, null, $j, 100));
        }
        $this->em->flush();
        $puzzle = $this->setPuzzle(V::EREBORDLE, V::LEVEL_NORMAL, $answer->getId());

        $r = $this->erebordle()->evaluate($puzzle, 'murdrab');
        $this->assertFalse($r->correct);
        $this->assertSame(['cra', F::BAD], [$r->feedback['class']['value'], $r->feedback['class']['state']]);
        $this->assertSame(['Néophyte', F::BAD, F::UP], array_values($r->feedback['rank']), 'Gardien est au-dessus de Néophyte');
        $this->assertSame(['mars 2026', F::BAD, F::UP], array_values($r->feedback['arrival']), 'arrivée plus tard');
        $this->assertSame(['Fondateur', F::BAD], [$r->feedback['recruiter']['value'], $r->feedback['recruiter']['state']]);
        $this->assertSame(['Paysan'], $r->feedback['jobs']['value']);
        $this->assertSame(F::PARTIAL, $r->feedback['jobs']['state']);
        $this->assertSame([1, F::BAD, F::UP], array_values($r->feedback['mules']));
        $this->assertSame(['id', 'pseudo', 'class', 'breedId', 'sex'], array_keys($r->guess));

        $l = $this->erebordle()->evaluate($puzzle, $lead->getId());
        $this->assertSame([F::BAD, null], [$l->feedback['rank']['state'], $l->feedback['rank']['arrow']], 'un rang de fonction : pas de flèche');
        $this->assertSame([F::BAD, F::DOWN], [$l->feedback['arrival']['state'], $l->feedback['arrival']['arrow']]);
        $this->assertSame(['Siisko', F::GOOD], [$l->feedback['recruiter']['value'], $l->feedback['recruiter']['state']]);
        $this->assertSame(F::GOOD, $l->feedback['jobs']['state']);
        $this->assertSame(F::GOOD, $this->erebordle()->evaluate($puzzle, 'Siisko')->feedback['rank']['state']);

        $this->assertTrue($this->erebordle()->evaluate($puzzle, 'BARDRUM')->correct);
        $this->assertSame(['kind' => 'class', 'label' => 'Classe', 'value' => 'iop', 'breedId' => 8], $this->erebordle()->hint($puzzle, 1));
        $this->assertSame('Siisko', $this->erebordle()->hint($puzzle, 2)['value']);
        $this->assertSame('B', $this->erebordle()->hint($puzzle, 3)['value']);
        $this->assertStringNotContainsString('Bardrum', json_encode([$r->guess, $r->feedback, $l->guess, $l->feedback]));
    }

    public function testErebordleRefusesArchivedOrUnknownMembers(): void
    {
        $answer = $this->makeCharacter('Bardrum', $this->rank);
        $old = $this->makeCharacter('Ancien', $this->rank);
        $old->setIsArchived(true);
        $this->em->flush();
        $puzzle = $this->setPuzzle(V::EREBORDLE, V::LEVEL_NORMAL, $answer->getId());
        foreach (['Ancien', $old->getId(), 'Personne', '', null, ['x']] as $value) {
            try {
                $this->erebordle()->evaluate($puzzle, $value);
                $this->fail(json_encode($value) . ' refusé');
            } catch (TaverneError $e) {
                $this->assertSame('invalid', $e->error);
            }
        }
    }
}
