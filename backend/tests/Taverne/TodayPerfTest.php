<?php

namespace App\Tests\Taverne;

use App\Taverne\Play\PlayService;
use App\Taverne\Renown\RenownLedger;
use App\Taverne\Reward\RewardService;
use App\Taverne\Scoring;
use App\Taverne\TaverneVocabulary as V;
use App\Taverne\TodayView;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * GET /taverne/today en peu de requêtes (audit des lenteurs, docs/audits/performance-etape0.md) :
 * lectures groupées, tirage du jour tenté au plus une fois toutes les 5 minutes, réponses d'hier
 * gardées jusqu'au lendemain.
 */
final class TodayPerfTest extends TaverneTestCase
{
    public function testPlaysAndPlayerCountsAreReadTogether(): void
    {
        $alice = $this->member('Alice');
        $bob = $this->member('Bob');
        $normal = $this->setPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL, 1);
        $expert = $this->setPuzzle(V::DOFUSDLE, V::LEVEL_EXPERT, 2);
        $this->finishedPlay($alice, '2026-12-14', score: 30);
        $this->finishedPlay($bob, '2026-12-14');
        $this->finishedPlay($bob, '2026-12-14', level: V::LEVEL_EXPERT);

        $plays = $this->plays();
        $mine = $plays->playsOf($alice->getId(), [$normal['id'], $expert['id']]);

        $this->assertSame([$normal['id']], array_keys($mine));
        $this->assertSame(30, $mine[$normal['id']]['score']);
        $counts = $plays->playerCounts([$normal['id'], $expert['id']]);
        $this->assertSame([2, 1], [$counts[$normal['id']], $counts[$expert['id']]]);
        $this->assertSame([], $plays->playsOf($alice->getId(), []));
        $this->assertSame([], $plays->playerCounts([]));
    }

    public function testAMissingPuzzleIsDrawnAtMostOnceEveryFiveMinutes(): void
    {
        $cache = new ArrayAdapter();
        $plays = $this->playsWith($cache);

        // Personne à deviner : l'Erebordle du jour ne peut pas être tiré.
        $this->assertArrayNotHasKey('EREBORDLE/NORMAL', $plays->todayPuzzles());

        // Un membre arrive : le tirage n'est pas retenté tout de suite…
        $this->member('Alice');
        $this->assertArrayNotHasKey('EREBORDLE/NORMAL', $plays->todayPuzzles());

        // … mais au passage suivant (ici, le délai écoulé).
        $cache->clear();
        $this->assertArrayHasKey('EREBORDLE/NORMAL', $plays->todayPuzzles());
    }

    public function testYesterdaysAnswersAreKeptUntilTomorrow(): void
    {
        $alice = $this->member('Alice');
        $this->monster(5, 'Bouftou royal', 'BOSS');
        $this->monster(6, 'Tofu royal', 'BOSS');
        $this->setPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL, 5, '2026-12-13');

        $today = static::getContainer()->get(TodayView::class);
        $first = $this->dofusdleAnswer($today->show($alice->getId()));
        $this->setPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL, 6, '2026-12-13');
        $second = $this->dofusdleAnswer($today->show($alice->getId()));

        $this->assertSame('Bouftou royal', $first);
        $this->assertSame('Bouftou royal', $second, 'Les réponses d\'hier sont lues une fois par jour.');
    }

    private function dofusdleAnswer(array $today): ?string
    {
        foreach ($today['yesterday'] as $y) {
            if ($y['game'] === V::DOFUSDLE && $y['level'] === V::LEVEL_NORMAL) {
                return $y['answer']['name'];
            }
        }

        return null;
    }

    private function playsWith(ArrayAdapter $cache): PlayService
    {
        $c = static::getContainer();

        return new PlayService($this->db, $this->paris(), $this->drawer(), $c->get(Scoring::class), $c->get(RenownLedger::class), $c->get(RewardService::class), [self::fakeRules(V::DOFUSDLE), self::fakeRules(V::EREBORDLE)], $cache);
    }
}
