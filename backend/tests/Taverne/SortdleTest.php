<?php

namespace App\Tests\Taverne;

use App\Entity\User;
use App\Taverne\Draw\SortdlePool;
use App\Taverne\Game\SortdleRules;
use App\Taverne\Play\PlayService;
use App\Taverne\TaverneVocabulary as V;

/**
 * Sortdle (10b, étape 3) : l'icône floue d'un sort ; la classe d'abord (chaque classe ratée
 * précise l'icône), puis le nom du sort en 3 essais pour +10. La classe trouvée, la partie est
 * acquise : l'arrêter ou la laisser à minuit la termine gagnée. Ni le sort ni sa classe ne partent
 * avant leur heure.
 */
class SortdleTest extends TaverneTestCase
{
    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO dofus_breed (id, name, short_name, spell_ids, is_active, synced_at) VALUES
              (8, 'Iop', 'Iop', '[]', true, now()), (9, 'Crâ', 'Crâ', '[]', true, now()),
              (11, 'Sacrieur', 'Sacri', '[]', true, now()), (6, 'Ecaflip', 'Eca', '[]', true, now())
            SQL);
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO dofus_spell (id, name, icon_id, breed_id, description, is_active, synced_at, ap_cost, min_level, spell_order, elements) VALUES
              (13106, 'Pression', 11830, 8, '', true, now(), 3, 1, 1, '["Terre"]'),
              (13107, 'Bond', 11831, 8, '', true, now(), 4, 10, 6, '[]'),
              (13156, 'Fureur', 11855, 8, '', true, now(), 3, 90, 22, '["Terre"]'),
              (13108, 'Intimidation', 11831, 8, '', true, now(), 2, 5, 5, '[]'),
              (13200, 'Sans icône', 99999, 8, '', true, now(), 2, 1, 2, '[]'),
              (13300, 'Flèche Magique', 11830, 9, '', true, now(), 3, 1, 1, '["Air"]')
            SQL);
        $this->player = $this->member('Siisko');
    }

    private function status(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    private function raw(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    private function guess(mixed $value): array
    {
        return $this->requestAs($this->player, 'POST', '/taverne/sortdle/daily/guess', ['value' => $value]);
    }

    public function testThePoolHasOnlySpellsWithAnIcon(): void
    {
        $rules = static::getContainer()->get(SortdleRules::class);
        $this->assertSame([13106, 13108, 13107, 13156, 13300], static::getContainer()->get(SortdlePool::class)->candidates(V::LEVEL_NORMAL));
        $this->assertSame([13106, 13108, 13107, 13300], $rules->pool(SortdleRules::EASY_ORDER), 'Facile : les 11 premiers sorts de chaque classe');
    }

    public function testTheClassThenTheSpellForTheBonus(): void
    {
        $this->setPuzzle(V::SORTDLE, V::LEVEL_NORMAL, 13106);
        $daily = $this->requestAs($this->player, 'GET', '/taverne/sortdle/daily');
        $this->assertSame([false, true, null], [$daily['started'], $daily['startOnPlay'], $daily['board']]);
        $this->assertStringNotContainsString('Pression', $this->raw());

        $started = $this->requestAs($this->player, 'POST', '/taverne/sortdle/daily/start', []);
        $this->assertSame('class', $started['boardData']['step']);
        $this->assertSame(['Ecaflip', 'Iop', 'Crâ', 'Sacrieur'], array_column($started['boardData']['classes'], 'name'), 'la grille des classes, par id');
        $this->assertArrayNotHasKey('spells', $started['boardData'], 'pas de liste de sorts avant la classe');
        $this->requestAs($this->player, 'GET', $started['board']);
        $this->assertSame([200, 'image/png'], [$this->status(), $this->client->getResponse()->headers->get('Content-Type')]);
        $blurred = $this->raw();
        $this->assertStringNotContainsString('Pression', $this->raw());

        $this->guess('Pression');
        $this->assertSame(400, $this->status(), 'd\'abord la classe');
        foreach (['Crâ', 11, 6] as $i => $class) {
            $r = $this->guess($class);
            $this->assertSame([$i + 1, false, V::STATUS_PLAYING], [$r['misses'], $r['last']['guess']['right'], $r['status']]);
        }
        $this->guess(9);
        $this->assertSame(400, $this->status(), 'déjà proposée');
        $this->requestAs($this->player, 'GET', $r['board']);
        $this->assertNotSame($blurred, $this->raw(), 'l\'icône se précise');
        $this->assertStringNotContainsString('Pression', $this->raw());

        $found = $this->guess('iop');
        $this->assertSame([3, true, V::STATUS_PLAYING, 'spell', 3], [$found['misses'], $found['last']['guess']['right'], $found['status'], $found['boardData']['step'], $found['boardData']['bonusLeft']], 'la classe trouvée n\'est pas un essai raté');
        $this->assertSame(['Bond', 'Fureur', 'Intimidation', 'Pression'], array_column($found['boardData']['spells'], 'name'), 'les sorts de la classe, par ordre alphabétique, sans icône');
        $this->assertStringNotContainsString('sort_', $this->raw());

        $this->guess('Flèche Magique');
        $this->assertSame(400, $this->status(), 'un sort d\'une autre classe');
        $wrong = $this->guess('Bond');
        $this->assertSame([3, V::STATUS_PLAYING, 2], [$wrong['misses'], $wrong['status'], $wrong['boardData']['bonusLeft']], 'un essai bonus n\'est jamais raté');

        $win = $this->guess('Pression');
        $this->assertSame([V::STATUS_WON, 45, 'Pression', 'Iop'], [$win['status'], $win['score'], $win['answer']['name'], $win['answer']['class']], '3 classes ratées : 35, + 10 de bonus');
    }

    public function testTheBonusCannotExceedTheMaximum(): void
    {
        $this->setPuzzle(V::SORTDLE, V::LEVEL_NORMAL, 13106);
        $this->requestAs($this->player, 'POST', '/taverne/sortdle/daily/start', []);
        $this->guess(8);
        $win = $this->guess(13106);
        $this->assertSame([V::STATUS_WON, 50], [$win['status'], $win['score']]);
    }

    public function testThreeWrongSpellsEndTheGameWonWithoutBonus(): void
    {
        $this->setPuzzle(V::SORTDLE, V::LEVEL_NORMAL, 13156);
        $this->requestAs($this->player, 'POST', '/taverne/sortdle/daily/start', []);
        $this->guess('Crâ');
        $this->guess('Iop');
        $this->guess('Bond');
        $this->guess('Pression');
        $this->guess('Bond');
        $this->assertSame(400, $this->status(), 'déjà proposé');
        $this->guess('Sans icône');
        $this->assertSame(400, $this->status(), 'hors du vivier : pas d\'icône');
        $end = $this->guess('Intimidation');
        $this->assertSame([V::STATUS_WON, 45, 'Fureur'], [$end['status'], $end['score'], $end['answer']['name']], 'la classe reste trouvée : 50 − 5, sans bonus');
    }

    public function testStoppingOrMidnightKeepsAFoundClass(): void
    {
        $this->setPuzzle(V::SORTDLE, V::LEVEL_NORMAL, 13106);
        $this->requestAs($this->player, 'POST', '/taverne/sortdle/daily/start', []);
        $this->guess('Iop');
        $stop = $this->requestAs($this->player, 'POST', '/taverne/sortdle/daily/give-up', []);
        $this->assertSame([V::STATUS_WON, 50], [$stop['status'], $stop['score']], '« Garder mes points »');

        $other = $this->member('Lune');
        $this->requestAs($other, 'POST', '/taverne/sortdle/daily/start', []);
        $this->requestAs($other, 'POST', '/taverne/sortdle/daily/guess', ['value' => 'Crâ']);
        $this->requestAs($other, 'POST', '/taverne/sortdle/daily/guess', ['value' => 'Iop']);
        $late = $this->member('Brume');
        $this->requestAs($late, 'POST', '/taverne/sortdle/daily/start', []);
        $this->requestAs($late, 'POST', '/taverne/sortdle/daily/guess', ['value' => 'Crâ']);

        static::getContainer()->get(PlayService::class)->closeBefore(new \DateTimeImmutable('2026-12-15'));
        $rows = $this->db->fetchAllKeyValue('SELECT user_id, status || \':\' || score FROM taverne_play WHERE game = ? AND user_id IN (?, ?)', [V::SORTDLE, $other->getId(), $late->getId()]);
        $this->assertSame(V::STATUS_WON . ':45', $rows[$other->getId()], 'classe trouvée : gagnée à minuit');
        $this->assertSame(V::STATUS_LOST . ':0', $rows[$late->getId()]);
    }

    public function testTheHints(): void
    {
        $rules = static::getContainer()->get(SortdleRules::class);
        $puzzle = ['id' => 1, 'game' => V::SORTDLE, 'level' => V::LEVEL_NORMAL, 'day' => '2026-12-14', 'answer_ref' => 13107, 'data' => [], 'x2' => false];
        $this->assertSame(
            [['element', 'Aucun : le sort ne frappe pas'], ['ap', '4 PA'], ['letter', 'B']],
            array_map(fn ($n) => [$rules->hint($puzzle, $n)['kind'], $rules->hint($puzzle, $n)['value']], [1, 2, 3]),
        );
        $this->assertSame('Terre', $rules->hint(['answer_ref' => 13106] + $puzzle, 1)['value']);

        $miss = ['guess' => ['id' => 9, 'step' => 'class', 'right' => false], 'feedback' => [], 'correct' => false, 'miss' => true];
        $this->assertSame(['blur', 0, 15], [$rules->boardImage($puzzle, [], false)['effect'], ...array_values($rules->boardImage($puzzle, [], false)['params'])]);
        $this->assertSame(2, $rules->boardImage($puzzle, [$miss, $miss], false)['params']['step']);
        $found = ['guess' => ['id' => 8, 'step' => 'class', 'right' => true], 'feedback' => [], 'correct' => false, 'miss' => false];
        $this->assertSame(15, $rules->boardImage($puzzle, [$miss, $found], false)['params']['step'], 'nette dès la classe trouvée');
    }

    /**
     * Mode libre (étape 6) : Facile ne tire que les 11 premiers sorts ; la classe trouvée suffit
     * (+1, sort suivant) ; Expert sert l'icône déformée.
     */
    public function testFreeRuns(): void
    {
        $this->requestAs($this->player, 'POST', '/taverne/sortdle/free/start', ['difficulty' => 'NORMAL']);
        $this->assertSame(400, $this->status(), 'Sortdle : Facile, Difficile ou Expert');

        $run = $this->requestAs($this->player, 'POST', '/taverne/sortdle/free/start', ['difficulty' => 'FACILE']);
        $this->assertSame(201, $this->status());
        $target = (int) json_decode((string) $this->db->fetchOne('SELECT state FROM taverne_play WHERE id = ?', [$run['id']]), true)['target'];
        $this->assertContains($target, [13106, 13108, 13107, 13300], 'Facile : jamais Fureur (22e sort)');
        $this->assertSame('class', $run['boardData']['step']);

        $breed = $target === 13300 ? 9 : 8;
        $r = $this->requestAs($this->player, 'POST', "/taverne/free/{$run['id']}/guess", ['value' => $breed === 8 ? 11 : 8]);
        $this->assertSame([0, 1], [$r['score'], $r['round']], 'une classe ratée');
        $r = $this->requestAs($this->player, 'POST', "/taverne/free/{$run['id']}/guess", ['value' => $breed]);
        $this->assertTrue($r['last']['correct'], 'la classe suffit en mode libre');
        $this->assertSame([1, 2, []], [$r['score'], $r['round'], $r['guesses']]);
        $this->assertSame($this->db->fetchOne('SELECT name FROM dofus_spell WHERE id = ?', [$target]), $r['answer']['name']);
        $this->requestAs($this->player, 'POST', "/taverne/free/{$run['id']}/end");
        $ladder = $this->requestAs($this->player, 'GET', '/taverne/ladders/LIBRE?game=SORTDLE&difficulty=FACILE');
        $this->assertSame([1, 1], [$ladder['total'], $ladder['me']['points']], 'un classement par jeu et difficulté');
        $this->requestAs($this->player, 'GET', '/taverne/ladders/LIBRE?game=SORTDLE&difficulty=NORMAL');
        $this->assertSame(400, $this->status());

        $expert = $this->requestAs($this->player, 'POST', '/taverne/sortdle/free/start', ['difficulty' => 'EXPERT']);
        $rules = static::getContainer()->get(SortdleRules::class);
        $play = static::getContainer()->get(\App\Taverne\Play\FreeRunService::class)->own($this->player->getId(), $expert['id']);
        $spec = $rules->boardImage(static::getContainer()->get(\App\Taverne\Play\FreeRunService::class)->puzzle($play), [], false);
        $this->assertSame('distort', $spec['effect'], 'Expert : déformée, sans se préciser');
        $this->requestAs($this->player, 'GET', $expert['board']);
        $this->assertSame(200, $this->status());
        $this->assertSame('image/png', $this->client->getResponse()->headers->get('Content-Type'));
    }
}
