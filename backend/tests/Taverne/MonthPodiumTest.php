<?php

namespace App\Tests\Taverne;

use App\Entity\User;
use App\Taverne\ParisDay;
use App\Taverne\Renown\MonthPodium;
use App\Taverne\Renown\RenownLedger;
use App\Taverne\TaverneVocabulary as V;

/**
 * Le podium du mois de l'accueil (spec 10.1, § 9 et § 12), horloge figée :
 * - le 30 novembre à 23 h 59 (Paris), la saison est novembre ; le 1er décembre à 0 h 01, décembre ;
 * - le 1er, sans 3 classés, chaque classement montre le podium de novembre ;
 * - l'Ascension et la Précision basculent chacune de leur côté ;
 * - le cache change de clé avec la saison.
 */
class MonthPodiumTest extends TaverneTestCase
{
    /** @var User[] */
    private array $m = [];
    private int $ref = 1;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Azkar', 'Bardrum', 'Cendre', 'Discret'] as $p) {
            $this->m[$p] = $this->member($p, '-400 days');
        }
        // Novembre : trois membres avec de la Renommée et 10 énigmes chacun (classés partout).
        foreach (['Azkar' => 50, 'Bardrum' => 40, 'Cendre' => 30] as $p => $score) {
            for ($d = 1; $d <= 10; $d++) {
                $this->play($this->m[$p], sprintf('2026-11-%02d', $d), $score);
            }
        }
    }

    private function play(User $u, string $day, int $score): void
    {
        $this->finishedPlay($u, $day, V::DOFUSDLE, V::LEVEL_NORMAL, V::STATUS_WON, 2, 0, $score);
        static::getContainer()->get(RenownLedger::class)->record($u->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, $this->ref++, $score, ParisDay::parse($day));
    }

    private function podium(User $viewer): array
    {
        return static::getContainer()->get(MonthPodium::class)->show($viewer->getId());
    }

    public function testTheSeasonTurnsAtParisMidnightAndTheCacheKeyFollows(): void
    {
        $this->moveClockTo('2026-11-30 22:59:00');   // 23 h 59 à Paris
        $nov = $this->podium($this->m['Discret']);
        $this->assertSame(['2026-11', '2026-11', false], [$nov['season'], $nov['ascension']['season'], $nov['ascension']['fallback']]);
        $this->assertSame(['Azkar', 'Bardrum', 'Cendre'], array_column($nov['ascension']['top3'], 'pseudo'));
        $this->assertSame([null, null], [$nov['me']['ascension'], $nov['me']['precision']], 'Discret n\'a pas joué en novembre');
        $this->assertSame([1, 1], [$this->podium($this->m['Azkar'])['me']['ascension'], $this->podium($this->m['Azkar'])['me']['precision']]);

        $this->moveClockTo('2026-11-30 23:01:00');   // 0 h 01 à Paris, le 1er décembre
        $dec = $this->podium($this->m['Discret']);
        $this->assertSame('2026-12', $dec['season'], 'une nouvelle clé : décembre, pas le cache de novembre');
        $this->assertSame([MonthPodium::cacheKey('2026-11'), MonthPodium::cacheKey('2026-12')], ['home_podium_2026-11', 'home_podium_2026-12']);

        // Le 1er, personne n'a encore joué : le podium de novembre, titré comme tel, des deux côtés.
        $this->assertSame(['2026-11', true], [$dec['ascension']['season'], $dec['ascension']['fallback']]);
        $this->assertSame(['Azkar', 'Bardrum', 'Cendre'], array_column($dec['ascension']['top3'], 'pseudo'));
        $this->assertSame(['2026-11', true], [$dec['precision']['season'], $dec['precision']['fallback']]);
        $this->assertSame([], $dec['champions']['top3'], 'leur podium est en grand : pas de ligne des champions');
        $this->assertSame([null, null], [$dec['me']['ascension'], $dec['me']['precision']]);
    }

    public function testEachLadderSwitchesOnItsOwn(): void
    {
        // Le 1er décembre, minuit a clos novembre : ses champions sont dans season_champion.
        $this->moveClockTo('2026-11-30 23:01:00');
        static::getContainer()->get(\App\Taverne\Season\SeasonService::class)->close('2026-11');
        $this->moveClockTo('2026-12-02 10:00:00');
        // Le 2 décembre : trois membres ont de la Renommée, mais personne n'a encore 10 énigmes.
        foreach (['Discret' => 50, 'Cendre' => 45, 'Bardrum' => 20] as $p => $score) {
            $this->play($this->m[$p], '2026-12-01', $score);
        }
        $p = $this->podium($this->m['Cendre']);
        $this->assertSame(['2026-12', false], [$p['ascension']['season'], $p['ascension']['fallback']]);
        $this->assertSame(['Discret', 'Cendre', 'Bardrum'], array_column($p['ascension']['top3'], 'pseudo'));
        $this->assertSame([50, 1], [$p['ascension']['top3'][0]['renown'], $p['ascension']['top3'][0]['played']]);
        $this->assertSame(['2026-11', true], [$p['precision']['season'], $p['precision']['fallback']], 'la Précision montre encore novembre');
        $this->assertSame(['2026-11', ['Azkar', 'Bardrum', 'Cendre']], [$p['champions']['season'], array_column($p['champions']['top3'], 'pseudo')], 'la ligne des champions de novembre');
        $this->assertSame([2, null], [$p['me']['ascension'], $p['me']['precision']]);
    }

    public function testWithAnEmptyPreviousMonthTheCurrentLeadersShow(): void
    {
        // Janvier : décembre est vide, deux membres ont déjà joué.
        $this->moveClockTo('2027-01-02 10:00:00');
        $this->play($this->m['Discret'], '2027-01-01', 50);
        $this->play($this->m['Cendre'], '2027-01-01', 40);
        $p = $this->podium($this->m['Cendre']);
        $this->assertSame(['2027-01', false, ['Discret', 'Cendre']], [$p['ascension']['season'], $p['ascension']['fallback'], array_column($p['ascension']['top3'], 'pseudo')], 'pas de podium de décembre : les premiers de janvier, avec une place libre');
        $this->assertSame([2, null], [$p['me']['ascension'], $p['me']['precision']]);
    }

    public function testTheApiRouteIsTheMonthPodium(): void
    {
        $this->moveClockTo('2026-12-02 10:00:00');
        $p = $this->requestAs($this->m['Azkar'], 'GET', '/taverne/ladders/podium');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertSame(['season', 'ascension', 'precision', 'champions', 'me'], array_keys($p));
        $this->assertArrayNotHasKey('ranks', $p, 'les rangs des autres membres ne partent pas');
        $this->assertSame('Azkar', $p['ascension']['top3'][0]['pseudo']);
    }
}
