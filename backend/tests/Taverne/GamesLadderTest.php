<?php

namespace App\Tests\Taverne;

use App\Entity\User;
use App\Taverne\ParisDay;
use App\Taverne\Renown\GamesLadder;
use App\Taverne\Renown\RenownLedger;
use App\Taverne\TaverneVocabulary as V;

/**
 * Les deux classements des jeux (spec 10.1, § 8 et § 12), sur un jeu de données calculé à la main
 * (saison de décembre 2026, horloge le 14 décembre) :
 *
 * | membre | énigmes E | trouvées T | points P | possibles Pmax | Renommée (×2 compris) |
 * |---|---|---|---|---|---|
 * | Azkar  | 12 (dont 2 Dofusdle Expert) | 12 | 650 | 650 | 650 |
 * | Bardrum | 10 | 5 | 300 | 500 | 600 (300 + 300 de ×2) |
 * | Cendre | 4 | 4 | 200 | 200 | 200 |
 *
 * Guilde : ΣP = 1 150, ΣPmax = 1 350, ΣE = 26 ; C = 10, donc C·m·a = 10 × 1 150 / 26 et
 * C·a = 10 × 1 350 / 26. Précision = (26·P + 11 500) ÷ (26·Pmax + 13 500) :
 * Azkar 28 400 / 30 400 = 0,9342 ; Bardrum 19 300 / 26 500 = 0,7283 ; Cendre 16 700 / 18 700
 * = 0,8930, mais 4 énigmes < 10 : non classé.
 */
class GamesLadderTest extends TaverneTestCase
{
    private User $azkar;
    private User $bardrum;
    private User $cendre;
    private User $lurker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->azkar = $this->member('Azkar');
        $this->bardrum = $this->member('Bardrum');
        $this->cendre = $this->member('Cendre');
        $this->lurker = $this->member('Discret');
        $ledger = static::getContainer()->get(RenownLedger::class);
        $ref = 1;
        $play = function (User $u, string $day, string $level, string $status, int $score, bool $x2 = false) use ($ledger, &$ref): void {
            $this->finishedPlay($u, $day, V::DOFUSDLE, $level, $status, 2, 0, $score);
            $ledger->record($u->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, $ref, $score, ParisDay::parse($day));
            if ($x2) {
                $ledger->record($u->getId(), V::LADDER_GAMES, V::SOURCE_X2, $ref, $score, ParisDay::parse($day));
            }
            ++$ref;
        };
        for ($d = 1; $d <= 10; $d++) {
            $play($this->azkar, sprintf('2026-12-%02d', $d), V::LEVEL_NORMAL, V::STATUS_WON, 50);
            $play($this->bardrum, sprintf('2026-12-%02d', $d), V::LEVEL_NORMAL, $d <= 5 ? V::STATUS_WON : V::STATUS_LOST, 30, x2: true);
        }
        $play($this->azkar, '2026-12-01', V::LEVEL_EXPERT, V::STATUS_WON, 75);
        $play($this->azkar, '2026-12-02', V::LEVEL_EXPERT, V::STATUS_WON, 75);
        for ($d = 1; $d <= 4; $d++) {
            $play($this->cendre, sprintf('2026-12-%02d', $d), V::LEVEL_NORMAL, V::STATUS_WON, 50);
        }
        // En novembre : hors de la saison, compté « depuis toujours ».
        $play($this->cendre, '2026-11-20', V::LEVEL_NORMAL, V::STATUS_WON, 50);
        // Une partie en cours ne compte pas.
        $this->finishedPlay($this->azkar, '2026-12-14', V::DOFUSDLE, V::LEVEL_NORMAL, V::STATUS_PLAYING, 1, 0, 0);
    }

    public function testPrecisionByHand(): void
    {
        $s = static::getContainer()->get(GamesLadder::class)->standings('2026-12');
        $a = $s[$this->azkar->getId()];
        $this->assertSame([12, 12, 650, 650, 650], [$a['played'], $a['found'], $a['points'], $a['pointsMax'], $a['renown']], 'Dofusdle Expert sur 75 ; la partie en cours ne compte pas');
        $this->assertEqualsWithDelta(28400 / 30400, $a['precision'], 1e-9);
        $b = $s[$this->bardrum->getId()];
        $this->assertSame([10, 5, 300, 500, 600], [$b['played'], $b['found'], $b['points'], $b['pointsMax'], $b['renown']], 'le ×2 compte dans la Renommée, jamais dans les points');
        $this->assertEqualsWithDelta(19300 / 26500, $b['precision'], 1e-9);
        $c = $s[$this->cendre->getId()];
        $this->assertEqualsWithDelta(16700 / 18700, $c['precision'], 1e-9);

        $this->assertSame([[1, 1], [2, 2], [3, null]], [[$a['ascension'], $a['precisionRank']], [$b['ascension'], $b['precisionRank']], [$c['ascension'], $c['precisionRank']]], 'Cendre : 4 énigmes, pas classée en Précision');
        $this->assertSame([true, true, false], [$a['ranked'], $b['ranked'], $c['ranked']]);
        $this->assertArrayNotHasKey($this->lurker->getId(), $s, 'sans partie ni Renommée, absent du classement');
    }

    public function testTheSmoothingLetsFewGamesNotWinByLuck(): void
    {
        // Sans lissage, Cendre (4 sur 4 : 100 %) passerait devant tout le monde.
        $this->assertLessThan(28400 / 30400, GamesLadder::precision(200, 200, 1150, 1350, 26, 10));
        $this->assertNull(GamesLadder::precision(0, 0, 0, 0, 0, 10), 'aucune énigme dans la guilde');
    }

    public function testTheApiGivesBothLaddersAndTheOtherRank(): void
    {
        $asc = $this->requestAs($this->lurker, 'GET', '/taverne/ladders/jeux?mode=ascension');
        $this->assertSame(['ascension', 'SAISON', '2026-12', true, 10, 10, '2027-01-01'], [$asc['mode'], $asc['period'], $asc['season'], $asc['precisionAvailable'], $asc['precisionMin'], $asc['precisionPrior'], $asc['seasonEndsAt']]);
        $this->assertSame([['Azkar', 1, 1], ['Bardrum', 2, 2], ['Cendre', 3, null]], array_map(fn (array $r) => [$r['pseudo'], $r['rank'], $r['otherRank']], $asc['items']));
        $this->assertSame(['Azkar', 'Bardrum', 'Cendre'], array_column($asc['podium'], 'pseudo'));
        $this->assertSame([null, null, 0, 0, false], [$asc['me']['rank'], $asc['me']['otherRank'], $asc['me']['renown'], $asc['me']['played'], $asc['me']['ranked']], '« Mon classement » toujours présent');

        $pre = $this->requestAs($this->lurker, 'GET', '/taverne/ladders/jeux?mode=precision');
        $this->assertSame([['Azkar', 1, 1, 0.9342, true], ['Bardrum', 2, 2, 0.7283, true], ['Cendre', null, 3, 0.893, false]], array_map(fn (array $r) => [$r['pseudo'], $r['rank'], $r['otherRank'], $r['precision'], $r['ranked']], $pre['items']), 'les non classés en bas');
        $this->assertSame(['Azkar', 'Bardrum'], array_column($pre['podium'], 'pseudo'), 'le podium : les classés seulement');
        $this->assertSame(2, $pre['total']);

        $all = $this->requestAs($this->lurker, 'GET', '/taverne/ladders/jeux?mode=ascension&period=TOUJOURS');
        $this->assertSame(250, array_column($all['items'], 'renown', 'pseudo')['Cendre'], 'novembre compris');

        $day = $this->requestAs($this->azkar, 'GET', '/taverne/ladders/jeux?mode=precision&period=JOUR');
        $this->assertSame([false, [], null], [$day['precisionAvailable'], $day['items'], $day['me']['precision']], 'Aujourd\'hui : pas de Précision');

        $this->requestAs($this->lurker, 'GET', '/taverne/ladders/jeux?mode=brut');
        $this->assertSame(400, $this->client->getResponse()->getStatusCode());
    }
}
