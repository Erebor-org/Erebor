<?php

namespace App\Tests\Taverne;

use App\Entity\User;
use App\Taverne\ParisDay;
use App\Taverne\Renown\RenownLedger;
use App\Taverne\Season\ChampionService;
use App\Taverne\Season\SeasonService;
use App\Taverne\TaverneMidnight;
use App\Taverne\TaverneVocabulary as V;

/**
 * Les champions du mois (spec 10.1, § 11 et § 12), horloge figée : seuls les 3 premiers de
 * l'Ascension de novembre sont champions, jamais le n°1 de la Précision ; leur couronne se voit du
 * 1er au 31 décembre, plus le 1er janvier ; une ligne de palmarès et une ligne de Panthéon par
 * saison close ; la cloche ne prévient que les trois ; la clôture rejouée ne double rien.
 */
class ChampionsTest extends TaverneTestCase
{
    /** @var User[] */
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->moveClockTo('2026-11-20 10:00:00');
        foreach (['Azkar', 'Bardrum', 'Cendre', 'Dune', 'Elfe'] as $p) {
            $this->m[$p] = $this->member($p, '-400 days');
        }
        $ledger = static::getContainer()->get(RenownLedger::class);
        $ref = 1;
        foreach (['Azkar' => 1200, 'Bardrum' => 800, 'Cendre' => 500, 'Dune' => 100] as $p => $points) {
            $ledger->record($this->m[$p]->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, $ref++, $points, ParisDay::parse('2026-11-10'));
        }
        // Elfe : 10 énigmes parfaites en novembre, sans Renommée enregistrée : n°1 de la Précision,
        // absent de l'Ascension. La Précision ne fait pas de champion.
        for ($d = 1; $d <= 10; $d++) {
            $this->finishedPlay($this->m['Elfe'], sprintf('2026-11-%02d', $d), V::DOFUSDLE, V::LEVEL_NORMAL, V::STATUS_WON, 1, 0, 50);
        }
        // Le 1er décembre à 0 h 01 (Paris) : minuit clôt novembre.
        $this->moveClockTo('2026-11-30 23:01:00');
        static::getContainer()->get(TaverneMidnight::class)->run();
    }

    private function crown(string $p): ?array
    {
        return static::getContainer()->get(ChampionService::class)->crownOf($this->m[$p]->getCharacterId());
    }

    public function testOnlyTheAscensionPodiumIsCrownedForTheWholeNextMonth(): void
    {
        $this->assertSame(['rank' => 1, 'season' => '2026-11'], $this->crown('Azkar'));
        $this->assertSame(['rank' => 2, 'season' => '2026-11'], $this->crown('Bardrum'));
        $this->assertSame(['rank' => 3, 'season' => '2026-11'], $this->crown('Cendre'));
        $this->assertNull($this->crown('Dune'), '4ᵉ : pas de couronne');
        $this->assertNull($this->crown('Elfe'), 'le n°1 de la Précision n\'est jamais champion');

        $this->moveClockTo('2026-12-31 22:59:00');   // 31 décembre, 23 h 59 à Paris
        $this->assertSame(1, $this->crown('Azkar')['rank'] ?? null, 'encore couronné le 31 décembre');

        $this->moveClockTo('2026-12-31 23:01:00');   // 1er janvier, 0 h 01 à Paris
        $this->assertNull($this->crown('Azkar'), 'plus de couronne le 1er janvier');
    }

    public function testTheCrownTravelsWithTheMemberInTheApi(): void
    {
        $this->moveClockTo('2026-12-02 10:00:00');
        $list = array_column($this->requestAs($this->m['Dune'], 'GET', '/characters/'), 'crown', 'pseudo');
        $this->assertSame(['rank' => 1, 'season' => '2026-11'], $list['Azkar']);
        $this->assertNull($list['Elfe']);

        $ladder = $this->requestAs($this->m['Dune'], 'GET', '/taverne/ladders/jeux?mode=ascension&period=TOUJOURS');
        $this->assertSame(['rank' => 2, 'season' => '2026-11'], array_column($ladder['items'], 'crown', 'pseudo')['Bardrum']);
    }

    public function testPalmaresPantheonAndBell(): void
    {
        $this->moveClockTo('2026-12-02 10:00:00');
        $tab = $this->requestAs($this->m['Dune'], 'GET', '/members/' . $this->m['Azkar']->getCharacterId() . '/taverne');
        $this->assertCount(1, $tab['palmares']);
        $this->assertSame(['2026-11', 1, 1200], [$tab['palmares'][0]['season'], $tab['palmares'][0]['rank'], $tab['palmares'][0]['renown']]);
        $this->assertMatchesRegularExpression('/^Champion(ne)? de novembre 2026$/u', $tab['palmares'][0]['label']);
        $this->assertSame([], $this->requestAs($this->m['Dune'], 'GET', '/members/' . $this->m['Elfe']->getCharacterId() . '/taverne')['palmares']);

        $pantheon = $this->requestAs($this->m['Dune'], 'GET', '/taverne/ladders/pantheon');
        $this->assertSame(['2026-12', '2027-01-01'], [$pantheon['current']['season'], $pantheon['current']['decidesOn']]);
        $this->assertCount(1, $pantheon['seasons']);
        $this->assertSame(['Azkar', 'Bardrum', 'Cendre'], array_column($pantheon['seasons'][0]['champions'], 'pseudo'));
        $this->assertSame([3, 1], [$pantheon['distinct'], $pantheon['mostCrowned']['count']]);

        $bells = $this->db->fetchFirstColumn("SELECT user_id FROM member_notification WHERE type = 'CHAMPION' ORDER BY user_id");
        $this->assertEqualsCanonicalizing([$this->m['Azkar']->getId(), $this->m['Bardrum']->getId(), $this->m['Cendre']->getId()], array_map('intval', $bells), 'la cloche : les trois, et eux seuls');
        $text = json_decode((string) $this->db->fetchOne("SELECT payload FROM member_notification WHERE type = 'CHAMPION' AND user_id = ?", [$this->m['Cendre']->getId()]), true)['text'];
        $this->assertSame('Tu finis 3ᵉ de l\'Ascension en novembre : l\'ornement Gargandyas #3 et la couronne sont à toi jusqu\'au 31 décembre.', $text);
    }

    public function testAReplayedClosingDoublesNothing(): void
    {
        static::getContainer()->get(SeasonService::class)->close('2026-11');
        $this->moveClockTo('2026-11-30 23:06:00');
        static::getContainer()->get(TaverneMidnight::class)->run();

        $this->assertSame(3, $this->countSql("SELECT count(*) FROM season_champion WHERE season = '2026-11'"));
        $this->assertSame(3, $this->countSql("SELECT count(*) FROM member_reward WHERE reward_code LIKE 'GARG_%' AND season = '2026-11'"));
        $this->assertSame(3, $this->countSql("SELECT count(*) FROM member_notification WHERE type = 'CHAMPION'"));
    }
}
