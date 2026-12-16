<?php

namespace App\Tests\Taverne;

use App\Taverne\ParisDay;
use App\Taverne\Renown\RenownLedger;
use App\Taverne\Reward\RarityService;
use App\Taverne\Reward\RewardCatalog;
use App\Taverne\Reward\RewardCatalogWriter;
use App\Taverne\Reward\RewardRules;
use App\Taverne\Reward\RewardService;
use App\Taverne\TaverneVocabulary as V;

/**
 * Les récompenses (spec 10, § 12 « Récompenses ») : chaque série à son seuil, idempotence,
 * cachées « ??? », Gardiens de la Source, rareté réelle, catalogue idempotent.
 */
class RewardTest extends TaverneTestCase
{
    private function service(): RewardService
    {
        return static::getContainer()->get(RewardService::class);
    }

    private function ledger(): RenownLedger
    {
        return static::getContainer()->get(RenownLedger::class);
    }

    public function testCatalogIsCompleteAndIdempotent(): void
    {
        $all = RewardCatalog::all();
        // 75 hors événements ; les événements (lot 12) : Fidèle, puis 3 places par saison depuis 2026.
        $this->assertCount(75, array_filter($all, fn ($r) => $r['series'] !== RewardCatalog::EVENEMENTS));
        $seasons = (int) (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('Y') - RewardCatalog::EVENTS_FIRST_SEASON + 1;
        $this->assertCount(1 + 3 * $seasons, array_filter($all, fn ($r) => $r['series'] === RewardCatalog::EVENEMENTS));
        $this->assertSame(count($all), $this->countSql('SELECT count(*) FROM reward'));
        $this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => count($all)], static::getContainer()->get(RewardCatalogWriter::class)->write());
        $this->assertSame([183, 182, 181], [$all['EVT_CHAMPION_2026']['asset'], $all['EVT_PODIUM2_2026']['asset'], $all['EVT_PODIUM3_2026']['asset']]);

        $this->assertSame([500, 1500, 3000, 5000, 8000, 15000, 25000, 40000, 60000, 90000], array_map(fn ($r) => $r['condition']['min'], array_values(array_filter($all, fn ($r) => $r['series'] === RewardCatalog::SCORE))));
        $this->assertSame('Héroïne de guilde', $all['ENTRAIDE_4']['f']);
        $this->assertTrue($all['HF_SIX_DOFUS']['hidden']);
        // Les rangs : un titre et un ornement chacun (lot 11), tous différents et absents des autres séries.
        $this->assertSame(80, $all['RANG_LEGENDE']['asset']);
        $this->assertSame(1, $all['RANG_NEOPHYTE']['asset']);
        $rankAssets = array_column(array_filter($all, fn ($r) => $r['series'] === RewardCatalog::RANG), 'asset');
        $this->assertCount(8, array_unique($rankAssets));
        $others = array_column(array_filter($all, fn ($r) => $r['series'] !== RewardCatalog::RANG), 'asset');
        $this->assertSame([], array_values(array_intersect($rankAssets, $others)), 'un ornement de rang ne récompense rien d\'autre');
        // Omega (15) : 5 Communs, 5 Rares, 4 Épiques, 1 Légendaire ; Songeur (13) : 4, 5, 3, 1.
        $omega = array_count_values(array_map(fn ($r) => $r['rarity'], array_filter($all, fn ($r) => $r['series'] === RewardCatalog::OMEGA)));
        $this->assertSame([V::COMMUN => 5, V::RARE => 5, V::EPIQUE => 4, V::LEGENDAIRE => 1], $omega);
        $songeur = array_count_values(array_map(fn ($r) => $r['rarity'], array_filter($all, fn ($r) => $r['series'] === RewardCatalog::SONGEUR)));
        $this->assertSame([V::COMMUN => 4, V::RARE => 5, V::EPIQUE => 3, V::LEGENDAIRE => 1], $songeur);
    }

    public function testScoreSeriesAtItsThresholds(): void
    {
        $user = $this->member('Siisko', '-1 day');
        $this->ledger()->record($user->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 1, 499, ParisDay::parse('2026-12-10'));
        $this->ledger()->record($user->getId(), V::LADDER_HELP, V::SOURCE_OUTING, 1, 5000, ParisDay::parse('2026-12-10'));
        $this->service()->evaluate([$user->getId()]);
        $this->assertNotContains('SCORE_1', $this->rewardsOf($user), '499 : pas encore, et l\'entraide ne compte pas');

        $this->ledger()->record($user->getId(), V::LADDER_GAMES, V::SOURCE_X2, 1, 1001, ParisDay::parse('2026-12-10'));
        $new = $this->service()->evaluate([$user->getId()]);
        $this->assertSame(['SCORE_1', 'SCORE_2'], array_values(array_filter(array_column($new, 'code'), fn ($c) => str_starts_with($c, 'SCORE'))));
        $this->assertSame([], array_values(array_filter(array_column($this->service()->evaluate([$user->getId()]), 'code'), fn ($c) => str_starts_with($c, 'SCORE'))), 'idempotent');
    }

    public function testDaysPlayedStreakDraconirosAndHelpOutings(): void
    {
        $user = $this->member('Siisko', '-1 day');
        foreach (['2026-11-01', '2026-11-02', '2026-11-03', '2026-11-05'] as $day) {
            $this->finishedPlay($user, $day, V::EREBORDLE, V::LEVEL_NORMAL, V::STATUS_LOST, 10, 0, 0);
        }
        $stats = static::getContainer()->get(RewardRules::class)->stats([$user->getId()])[$user->getId()];
        $this->assertSame([4, 3], [$stats['daysPlayed'], $stats['bestStreak']], 'une partie perdue est un jour joué');

        $this->service()->evaluate([$user->getId()]);
        $this->assertContains('SONGEUR_1', $this->rewardsOf($user), '3 jours d\'affilée');
        $this->assertNotContains('SONGEUR_2', $this->rewardsOf($user));
        $this->assertNotContains('HF_DRACONIROS', $this->rewardsOf($user));

        $this->finishedPlay($user, '2026-11-06', V::DOFUSDLE, V::LEVEL_EXPERT, V::STATUS_WON, 1, 0, 75);
        $this->ledger()->record($user->getId(), V::LADDER_HELP, V::SOURCE_OUTING, 9, 30, ParisDay::parse('2026-11-06'));
        $this->service()->evaluate([$user->getId()]);
        $this->assertContains('HF_DRACONIROS', $this->rewardsOf($user), 'Dofusdle Expert au premier essai');
        $this->assertContains('ENTRAIDE_1', $this->rewardsOf($user));
        $this->assertContains('HF_GARDIEN_0', $this->rewardsOf($user), 'un haut fait : Gardien de la Source #0');
        $this->assertNotContains('HF_GARDIEN_1', $this->rewardsOf($user));
    }

    public function testOmegaAndRankTitles(): void
    {
        $user = $this->member('Siisko', '-130 days');
        $this->makeRank('Explorateur', 14);
        $this->makeRank('Gardien', 122);
        $this->makeRank('Vétéran', 365);
        $this->em->flush();
        for ($i = 0; $i < 25; $i++) {
            $this->finishedPlay($user, ParisDay::format(ParisDay::parse('2026-10-01')->modify(sprintf('+%d days', 2 * $i))));
        }
        $this->service()->evaluate([$user->getId()]);
        $owned = $this->rewardsOf($user);
        $this->assertContains('OMEGA_1', $owned, '25 jours joués');
        $this->assertNotContains('SONGEUR_1', $owned, 'un jour sur deux : pas de série');
        $this->assertContains('RANG_GARDIEN', $owned, '130 jours d\'ancienneté');
        $this->assertNotContains('RANG_VETERAN', $owned);
    }

    public function testNoRewardFromRulesThatWaitForLaterLots(): void
    {
        $user = $this->member('Siisko', '-1 day');
        $this->service()->evaluate([$user->getId()]);
        $owned = $this->rewardsOf($user);
        foreach (['GARG_1', 'KOLI_LEGENDE', 'HF_ELIOCALYPSE', 'SAISON_NOWEL', 'KOLI_BRONZE'] as $code) {
            $this->assertNotContains($code, $owned);
        }
    }

    public function testRealRarityCountsActiveMembersOnly(): void
    {
        $users = array_map(fn ($p) => $this->member($p, '-1 day'), ['Un', 'Deux', 'Trois', 'Quatre']);
        $service = $this->service();
        $service->grant($users[0]->getId(), 'HF_DRACONIROS');
        $service->grant($users[1]->getId(), 'HF_DRACONIROS');
        $this->em->getRepository(\App\Entity\Characters::class)->findOneBy(['pseudo' => 'Deux'])->setIsArchived(true);
        $this->em->flush();

        static::getContainer()->get(RarityService::class)->recompute();
        $row = $this->db->fetchAssociative("SELECT owners, active_members, pct FROM reward_rarity WHERE reward_code = 'HF_DRACONIROS'");
        $this->assertSame([1, 3], [(int) $row['owners'], (int) $row['active_members']]);
        $this->assertEqualsWithDelta(33.33, (float) $row['pct'], 0.01);
        $this->assertSame(count(RewardCatalog::all()), $this->countSql('SELECT count(*) FROM reward_rarity'));

        $this->assertSame('33 %', RarityService::label(33.33));
        $this->assertSame('moins de 1 %', RarityService::label(0.4));
        $this->assertSame('0 %', RarityService::label(0));
    }

    public function testBestStreak(): void
    {
        $this->assertSame(0, RewardRules::bestStreak([]));
        $this->assertSame(3, RewardRules::bestStreak(['2026-03-28', '2026-03-29', '2026-03-30', '2026-04-02']), 'à travers le changement d\'heure');
    }

    public function testCurrentStreak(): void
    {
        $days = ['2026-12-01', '2026-12-10', '2026-12-11', '2026-12-12'];
        $this->assertSame(3, RewardRules::currentStreak($days, new \DateTimeImmutable('2026-12-13')), 'pas encore joué aujourd\'hui : la série tient');
        $this->assertSame(4, RewardRules::currentStreak([...$days, '2026-12-13'], new \DateTimeImmutable('2026-12-13')));
        $this->assertSame(0, RewardRules::currentStreak($days, new \DateTimeImmutable('2026-12-14')), 'un jour manqué : la série retombe');
        $this->assertSame(0, RewardRules::currentStreak([], new \DateTimeImmutable('2026-12-14')));
    }
}
