<?php

namespace App\Tests\Taverne;

use App\Taverne\Renown\RenownLedger;
use App\Taverne\ParisDay;
use App\Taverne\TaverneVocabulary as V;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `app:taverne:minuit` et `app:taverne:nuit` (spec 10, § 11) avec l'horloge pilotable : chaque
 * étape une fois par jour de Paris, tirage du jour et du lendemain, clôture des parties de la
 * veille, fin de saison le 1er du mois ; récompenses, rareté et progression la nuit.
 */
class CommandsTest extends TaverneTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->monster(1, 'Bouftou Royal', V::MONSTER_BOSS);
        $this->monster(2, 'Kwak', V::MONSTER_MONSTRE);
        $this->monster(3, 'Sam Sagaz', V::MONSTER_AVIS);
        // Un butin avec icône : l'Avis de recherche ne tire que des recherchés complets (spec 10.1, § 1).
        $this->db->executeStatement("INSERT INTO dofus_item (id, name, icon_id, type_id, level, set_id, is_active, synced_at) VALUES (500, 'Laine de Bouftou', 500, 15, 1, NULL, true, now())");
        $this->db->executeStatement("UPDATE dofus_monster SET drops = '[500]' WHERE id IN (1, 3)");
    }

    private function runCommand(string $command, array $options = []): string
    {
        $tester = new CommandTester((new Application(static::$kernel))->find($command));
        $this->assertSame(0, $tester->execute($options));

        return $tester->getDisplay();
    }

    /** Dofusdle (2), Erebordle, Fragment, Avis : 5 énigmes par jour (10b, étape 2). */
    public function testMidnightDrawsTodayAndTomorrowOnce(): void
    {
        $this->member('Siisko');
        $this->assertStringContainsString('énigmes tirées : 10', $this->runCommand('app:taverne:minuit'));
        $this->assertStringContainsString('énigmes tirées : 0', $this->runCommand('app:taverne:minuit'), 'toutes les 5 minutes : rien de plus');
        $this->assertSame(['2026-12-14', '2026-12-15'], $this->db->fetchFirstColumn('SELECT DISTINCT day FROM taverne_puzzle ORDER BY day'));

        // 00 h 02 à Paris le 15 : les énigmes du 15 sont déjà là, celles du 16 sont tirées.
        $this->moveClockTo('2026-12-14 23:02:00');
        $this->assertStringContainsString('énigmes tirées : 5', $this->runCommand('app:taverne:minuit'));
    }

    public function testMidnightClosesYesterdayAndTheSeasonOnTheFirst(): void
    {
        $user = $this->member('Siisko');
        $this->moveClockTo('2026-11-30 10:00:00');
        $this->plays()->guess($user->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'faux');
        static::getContainer()->get(RenownLedger::class)->record($user->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 99, 300, ParisDay::parse('2026-11-30'));

        $this->moveClockTo('2026-11-30 23:00:30'); // 00 h 00 à Paris le 1er décembre
        $out = $this->runCommand('app:taverne:minuit');
        $this->assertStringContainsString('parties closes : 1', $out);
        $this->assertStringContainsString('saison close : 2026-11', $out);
        $this->assertContains('GARG_1', $this->rewardsOf($user));
        $this->assertSame(V::STATUS_LOST, $this->db->fetchOne('SELECT status FROM taverne_play WHERE user_id = ?', [$user->getId()]));

        $this->assertStringContainsString('saison close : non', $this->runCommand('app:taverne:minuit'), 'une seule fois');
    }

    public function testNightRewardsRarityAndProgressOnce(): void
    {
        $user = $this->member('Siisko', '-200 days');
        $this->makeRank('Gardien', 122);
        $this->em->flush();
        $this->finishedPlay($user, '2026-12-13');
        static::getContainer()->get(RenownLedger::class)->record($user->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 1, 45, ParisDay::parse('2026-12-13'));

        $out = $this->runCommand('app:taverne:nuit');
        $this->assertStringContainsString('raretés recalculées : ' . count(\App\Taverne\Reward\RewardCatalog::all()), $out);
        $this->assertContains('RANG_GARDIEN', $this->rewardsOf($user));
        $row = $this->db->fetchAssociative('SELECT renown_games, days_played, rewards_count FROM member_progress_day WHERE user_id = ? AND day = ?', [$user->getId(), '2026-12-13']);
        $this->assertSame([45, 1, 0], array_map('intval', array_values($row)), 'cumuls de la veille, avant les récompenses de cette nuit');
        $this->assertEquals(100, $this->db->fetchOne("SELECT pct FROM reward_rarity WHERE reward_code = 'RANG_GARDIEN'"));

        $this->assertStringContainsString('déjà fait', $this->runCommand('app:taverne:nuit'));
        $this->assertStringNotContainsString('déjà fait', $this->runCommand('app:taverne:nuit', ['--force' => true]));
    }
}
