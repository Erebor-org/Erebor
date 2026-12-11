<?php

namespace App\Tests\Dofusdb;

use App\Dofusdb\AchievementRules;
use PHPUnit\Framework\TestCase;

/** Les règles des succès de donjon, sans base ni réseau (spec 08, § 1). */
class AchievementRulesTest extends TestCase
{
    public function testVictoryIsTheNameWithoutParentheses(): void
    {
        $this->assertTrue(AchievementRules::isVictory('Cour du Bouftou Royal'));
        $this->assertFalse(AchievementRules::isVictory('Bouftou Royal (Duo)'));
    }

    public function testShortNameIsTheTextInParenthesesWithACapital(): void
    {
        $this->assertSame('Duo', AchievementRules::shortName('Bouftou Royal (Duo)'));
        $this->assertSame('Forme ultime', AchievementRules::shortName('Zuhul, Gardien de la Source (forme ultime)'));
        $this->assertSame('5 améliorations', AchievementRules::shortName('Zuhul, Gardien de la Source (5 améliorations)'));
    }

    public function testSharedAchievementStaysOnTheShortestList(): void
    {
        $achievements = [
            1 => ['name' => ['fr' => 'Trône (Duo)']],
            2 => ['name' => ['fr' => 'Trône']],
            3 => ['name' => ['fr' => 'Tempête (Duo)']],
        ];
        $kept = AchievementRules::assign([10 => [2, 1], 20 => [1, 2, 3]], $achievements);

        $this->assertSame([10 => [1], 20 => [3]], $kept, 'Victoire retirée partout, le Duo partagé reste sur la liste la plus courte.');
    }

    public function testSeveralBossesPrefixTheBossName(): void
    {
        $names = AchievementRules::displayNames([
            1 => ['name' => ['fr' => 'Tengu Givrefoux (Duo)']],
            2 => ['name' => ['fr' => 'Fuji Givrefoux Nourricière (Duo)']],
            3 => ['name' => ['fr' => 'Tengu Givrefoux (Statue)']],
        ]);

        $this->assertSame([
            1 => 'Tengu Givrefoux · Duo',
            2 => 'Fuji Givrefoux Nourricière · Duo',
            3 => 'Tengu Givrefoux · Statue',
        ], $names);
        $this->assertSame([1 => 'Duo'], AchievementRules::displayNames([1 => ['name' => ['fr' => 'Kardorim (Duo)']]]));
    }

    public function testChallengeParametersAreFilled(): void
    {
        $duo = ['description' => ['fr' => 'Vaincre tous les monstres avec 2 personnages maximum et en moins de {1} tours.'], 'targetMonsterId' => 4051, 'completionCriterion' => 'ST<20'];
        $first = ['description' => ['fr' => '{0} doit être achevé en premier.'], 'targetMonsterId' => 4051, 'completionCriterion' => 'CK#4051,1'];
        $names = [4051 => 'Kardorim'];

        $this->assertSame('Vaincre tous les monstres avec 2 personnages maximum et en moins de 20 tours.',
            AchievementRules::description('Vaincre Kardorim en validant le challenge [challenge,102].', $duo, $names));
        $this->assertSame('Kardorim doit être achevé en premier.', AchievementRules::description('…', $first, $names));
        $this->assertSame('… doit être achevé en premier.', AchievementRules::description('…', $first, []), 'Monstre inconnu : « … ».');
    }

    public function testWithoutChallengeTheTagIsRemoved(): void
    {
        $this->assertSame('Vaincre Kardorim en validant le challenge.', AchievementRules::description('Vaincre Kardorim en validant le challenge [challenge,999].', null, []));
        $this->assertSame(102, AchievementRules::challengeId('… le challenge [challenge,102].'));
        $this->assertNull(AchievementRules::challengeId('Vaincre le Bouftou Royal.'));
    }

    public function testBulletListsBecomeInline(): void
    {
        $this->assertSame(
            'Achever les ennemis avec un des éléments suivants : des poisons, des pièges, des invocations.',
            AchievementRules::inline("Achever les ennemis avec un des éléments suivants :\n• des poisons,\n• des pièges,\n• des invocations.")
        );
        $this->assertSame(
            'Au moins un des compagnons éligibles : Grüt, Gobeuf, Turyé',
            AchievementRules::inline("Au moins un des compagnons éligibles :\n• Grüt\n• Gobeuf\n• Turyé")
        );
        $this->assertSame('Bouger à chaque tour. La fuite partielle fait échouer le challenge.',
            AchievementRules::inline("Bouger à chaque tour.\n\nLa fuite partielle fait échouer le challenge."));
        $this->assertSame('Subir -50 % de dommages.', AchievementRules::inline("Subir\n-50 % de dommages."), '« -50 % » n\'est pas une puce.');
    }
}
