<?php

namespace App\Tests\Taverne;

use App\Entity\User;
use App\Taverne\TaverneVocabulary as V;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Le mode libre (spec 10, § 12 « Mode libre ») : chrono tenu par le serveur, indices à 5 s,
 * tolérance de 2 s, score et records (départagés au nombre d'essais, puis à la durée), aucune
 * Renommée, jamais l'énigme du jour en cible.
 */
class FreeRunTest extends TaverneTestCase
{
    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bestiary();
        $this->fullMonster(1, 'Bouftou Royal', V::MONSTER_BOSS, 40, 101, 1, [1], [11, 12], 99001);
        $this->fullMonster(2, 'Tofu Royal', V::MONSTER_BOSS, 60, 102, 1, [1, 2], [12, 21]);
        $this->fullMonster(3, 'Dragoeuf Ardoise', V::MONSTER_AVIS, 20, 201, 2, [2], [21]);
        $this->fullMonster(5, 'Craqueleur Légendaire', V::MONSTER_BOSS, 80, 201, 2, [2], [21]);
        $this->fullMonster(6, 'Wa Wabbit', V::MONSTER_BOSS, 100, 102, 1, [1], [11]);
        $this->player = $this->member('Siisko');
        // L'énigme du jour : Bouftou Royal. Il ne sort jamais en course libre aujourd'hui.
        $this->setPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL, 1);
        $this->setPuzzle(V::DOFUSDLE, V::LEVEL_EXPERT, 2);
    }

    private function status(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    private function target(int $playId): int
    {
        return (int) json_decode((string) $this->db->fetchOne('SELECT state FROM taverne_play WHERE id = ?', [$playId]), true)['target'];
    }

    private function name(int $id): string
    {
        return (string) $this->db->fetchOne('SELECT name FROM dofus_monster WHERE id = ?', [$id]);
    }

    public function testAServerTimedRun(): void
    {
        $run = $this->requestAs($this->player, 'POST', '/taverne/dofusdle/free/start', ['difficulty' => 'NORMAL']);
        $this->assertSame(201, $this->status());
        $this->assertSame([V::STATUS_PLAYING, 0, 1, 90000], [$run['status'], $run['score'], $run['round'], $run['remainingMs']]);
        $this->assertArrayNotHasKey('state', $run);
        $id = $run['id'];
        $first = $this->target($id);
        $this->assertNotSame(1, $first, 'jamais la réponse du jour');
        $this->assertStringNotContainsString($this->name($first), (string) $this->client->getResponse()->getContent());

        $this->assertContains($first, [3, 5, 6], 'ni l\'une ni l\'autre réponse du jour de Dofusdle');
        $wrong = $first === 3 ? 5 : 3;
        $r = $this->requestAs($this->player, 'POST', "/taverne/free/$id/guess", ['value' => $wrong]);
        $this->assertFalse($r['last']['correct']);
        $this->assertNull($r['answer']);
        $this->assertCount(1, $r['guesses']);

        $this->moveClockTo('2026-12-14 10:00:20');
        $h = $this->requestAs($this->player, 'POST', "/taverne/free/$id/hint");
        $this->assertSame(1, $h['hintsUsed']);
        $this->assertSame(65000, $h['remainingMs'], '90 − 20 − 5 (indice)');

        $r = $this->requestAs($this->player, 'POST', "/taverne/free/$id/guess", ['value' => $first]);
        $this->assertTrue($r['last']['correct']);
        $this->assertSame($this->name($first), $r['answer']['name']);
        $this->assertSame([1, 2, [], 0], [$r['score'], $r['round'], $r['guesses'], $r['hintsUsed']]);
        $this->assertNotSame($first, $this->target($id), 'cible suivante');

        // 85 s de chrono (90 − 5), +2 s de tolérance : à 10 h 01 min 28 s, c'est fini.
        $this->moveClockTo('2026-12-14 10:01:28');
        $this->requestAs($this->player, 'POST', "/taverne/free/$id/guess", ['value' => 6]);
        $this->assertSame(409, $this->status());
        $this->assertSame('expired', json_decode((string) $this->client->getResponse()->getContent(), true)['error']);
        $done = $this->requestAs($this->player, 'GET', "/taverne/free/$id");
        $this->assertSame([V::STATUS_LOST, 1, 85000], [$done['status'], $done['score'], $done['durationMs']]);
        $this->assertSame(0, $this->countSql('SELECT count(*) FROM renown_entry'), 'aucune Renommée');
    }

    public function testRecordsMakeTheFreeLadder(): void
    {
        $other = $this->member('Bardrum');
        foreach ([[$this->player, 1, '10:00:30'], [$other, 1, '10:00:10']] as [$user, $correct, $endAt]) {
            $this->moveClockTo('2026-12-14 10:00:00');
            $run = $this->requestAs($user, 'POST', '/taverne/dofusdle/free/start', ['difficulty' => 'NORMAL']);
            for ($i = 0; $i < $correct; $i++) {
                $this->requestAs($user, 'POST', "/taverne/free/{$run['id']}/guess", ['value' => $this->target($run['id'])]);
            }
            $this->moveClockTo('2026-12-14 ' . $endAt);
            $end = $this->requestAs($user, 'POST', "/taverne/free/{$run['id']}/end");
            $this->assertSame(V::STATUS_GAVE_UP, $end['status']);
        }

        $ladder = $this->requestAs($this->player, 'GET', '/taverne/ladders/LIBRE?game=DOFUSDLE&difficulty=NORMAL');
        $this->assertSame(['Bardrum', 'Siisko'], array_column($ladder['items'], 'pseudo'), 'à score et essais égaux, la partie la plus courte');
        $this->assertSame([10000, 30000], array_column($ladder['items'], 'durationMs'));
        $this->assertSame(2, $ladder['me']['rank']);
        $this->assertContains('HF_PUITS_REVE', $this->rewardsOf($this->player), 'top 10 d\'un mode libre');
        $this->assertContains('HF_PUITS_CAUCHEMARDESQUE', $this->rewardsOf($other), 'le record');
    }

    public function testAtEqualScoreFewerTriesBeatAFasterRun(): void
    {
        $other = $this->member('Bardrum');
        foreach ([[$this->player, 0, '10:00:40'], [$other, 1, '10:00:10']] as [$user, $misses, $endAt]) {
            $this->moveClockTo('2026-12-14 10:00:00');
            $run = $this->requestAs($user, 'POST', '/taverne/dofusdle/free/start', ['difficulty' => 'NORMAL']);
            $target = $this->target($run['id']);
            for ($i = 0; $i < $misses; $i++) {
                $this->requestAs($user, 'POST', "/taverne/free/{$run['id']}/guess", ['value' => $target === 3 ? 5 : 3]);
            }
            $r = $this->requestAs($user, 'POST', "/taverne/free/{$run['id']}/guess", ['value' => $target]);
            $this->assertSame($misses + 1, $r['tries']);
            $this->moveClockTo('2026-12-14 ' . $endAt);
            $this->requestAs($user, 'POST', "/taverne/free/{$run['id']}/end");
        }

        $ladder = $this->requestAs($this->player, 'GET', '/taverne/ladders/LIBRE?game=DOFUSDLE&difficulty=NORMAL');
        $this->assertSame(['Siisko', 'Bardrum'], array_column($ladder['items'], 'pseudo'), 'à score égal, le moins d\'essais, même plus lent');
        $this->assertSame([1, 2], array_column($ladder['items'], 'tries'));
    }

    public function testRunsAreOwnedAndExpiredOnesAreSwept(): void
    {
        $run = $this->requestAs($this->player, 'POST', '/taverne/dofusdle/free/start', ['difficulty' => 'EXPERT']);
        $other = $this->member('Bardrum');
        $this->requestAs($other, 'POST', "/taverne/free/{$run['id']}/guess", ['value' => 2]);
        $this->assertSame(404, $this->status(), 'la course d\'un autre');

        $this->requestAs($this->player, 'POST', '/taverne/dofusdle/free/start', ['difficulty' => 'FACILE']);
        $this->assertSame(400, $this->status());

        $second = $this->requestAs($this->player, 'POST', '/taverne/dofusdle/free/start', ['difficulty' => 'NORMAL']);
        $this->assertSame(V::STATUS_GAVE_UP, $this->db->fetchOne('SELECT status FROM taverne_play WHERE id = ?', [$run['id']]), 'une seule course ouverte à la fois');

        $this->moveClockTo('2026-12-14 10:05:00');
        $minuit = new CommandTester((new Application(static::$kernel))->find('app:taverne:minuit'));
        $this->assertSame(0, $minuit->execute([]));
        $this->assertSame(V::STATUS_LOST, $this->db->fetchOne('SELECT status FROM taverne_play WHERE id = ?', [$second['id']]), 'close par le passage de minuit');
    }
}
