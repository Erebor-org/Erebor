<?php

namespace App\Tests\Taverne;

use App\Entity\User;
use App\Taverne\Draw\PanopliePool;
use App\Taverne\Game\PanoplieRules;
use App\Taverne\TaverneVocabulary as V;

/**
 * Panoplie (10b, étape 4) : le nom d'une panoplie et ses emplacements ; chaque pièce trouvée
 * remplit le sien, seules les mauvaises pièces sont des essais ratés. Les pièces ne partent
 * qu'une fois trouvées, ou à la fin de la partie.
 */
class PanoplieTest extends TaverneTestCase
{
    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO dofus_item_type (id, name, super_type_id, is_active, synced_at) VALUES
              (16, 'Chapeau', 10, true, now()), (17, 'Cape', 11, true, now()), (1, 'Amulette', 1, true, now()),
              (9, 'Anneau', 3, true, now()), (199, 'Costume', 25, true, now())
            SQL);
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO dofus_item_set (id, name, item_ids, level, is_active, synced_at) VALUES
              (10, 'Panoplie du Test', '[601, 602, 603, 604]', 150, true, now()),
              (11, 'Panoplie Voisine', '[611, 612, 613, 614]', 120, true, now()),
              (12, 'Apparat du Test', '[621, 622, 623, 624]', 150, true, now()),
              (13, 'Panoplie Débutante', '[631, 632, 633, 634]', 50, true, now()),
              (14, 'Panoplie Sans Icône', '[641, 642, 643, 644]', 150, true, now())
            SQL);
        $rows = [
            [603, 'Bague Héra', 9, 140, 10], [601, 'Coiffe Testeuse', 16, 150, 10], [604, 'Amulette Zéro', 1, 145, 10], [602, 'Cape Lyne', 17, 150, 10],
            [611, 'Coiffe Voisine', 16, 120, 11], [612, 'Cape Voisine', 17, 120, 11], [613, 'Anneau Voisin', 9, 120, 11], [614, 'Amulette Voisine', 1, 120, 11],
            [621, 'Costume Testeur', 199, 150, 12], [622, 'Coiffe d\'apparat', 199, 150, 12], [623, 'Cape d\'apparat', 199, 150, 12], [624, 'Ailes d\'apparat', 199, 150, 12],
            [631, 'Coiffe Débutante', 16, 50, 13], [632, 'Cape Débutante', 17, 50, 13], [633, 'Anneau Débutant', 9, 50, 13], [634, 'Amulette Débutante', 1, 50, 13],
            [641, 'Coiffe Sans Icône', 16, 150, 14], [642, 'Cape Sans Icône', 17, 150, 14], [643, 'Anneau Sans Icône', 9, 150, 14], [644, 'Amulette Sans Icône', 1, 150, 14],
        ];
        foreach ($rows as [$id, $name, $type, $level, $set]) {
            $this->db->executeStatement(
                'INSERT INTO dofus_item (id, name, icon_id, type_id, level, set_id, is_active, synced_at) VALUES (?, ?, ?, ?, ?, ?, true, now())',
                [$id, $name, $id === 644 ? 999 : 500, $type, $level, $set],
            );
        }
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
        return $this->requestAs($this->player, 'POST', '/taverne/panoplie/daily/guess', ['value' => $value]);
    }

    public function testThePool(): void
    {
        $this->assertSame([10, 11], static::getContainer()->get(PanopliePool::class)->candidates(V::LEVEL_NORMAL), 'niveau 100 à 200, ni apparat, ni icône manquante');
    }

    public function testFindingEveryPiece(): void
    {
        $this->setPuzzle(V::PANOPLIE, V::LEVEL_NORMAL, 10);
        $daily = $this->requestAs($this->player, 'GET', '/taverne/panoplie/daily');
        $this->assertSame([false, true, null], [$daily['started'], $daily['startOnPlay'], $daily['boardData']]);

        $started = $this->requestAs($this->player, 'POST', '/taverne/panoplie/daily/start', []);
        $this->assertSame(['set' => 'Panoplie du Test', 'total' => 4, 'found' => 0, 'slots' => [null, null, null, null]], $started['boardData'], 'le nom et les emplacements vides');
        foreach (['Coiffe Testeuse', 'Cape Lyne', 'Bague Héra', 'Amulette Zéro', '"601"', '"type":"Chapeau"'] as $secret) {
            $this->assertStringNotContainsString($secret, $this->raw());
        }

        $search = $this->requestAs($this->player, 'GET', '/taverne/search/items?q=cape');
        $this->assertSame(['Cape Débutante', 'Cape Lyne', 'Cape Sans Icône', 'Cape Voisine'], array_column($search['items'], 'name'), 'les pièces de panoplie, sans l\'apparat');
        $this->assertSame('Cape', $search['items'][1]['sub']);
        $this->assertStringStartsWith('/dofus/images/items/500.webp', $search['items'][1]['image']);

        $this->guess('Costume Testeur');
        $this->assertSame(400, $this->status(), 'l\'apparat n\'est pas une pièce');
        $miss = $this->guess('Coiffe Voisine');
        $this->assertSame([1, false, 0], [$miss['misses'], $miss['last']['guess']['right'], $miss['boardData']['found']]);

        $hit = $this->guess('cape lyne');
        $this->assertSame([1, true, V::STATUS_PLAYING, 1], [$hit['misses'], $hit['last']['guess']['right'], $hit['status'], $hit['boardData']['found']], 'une pièce trouvée n\'est pas ratée');
        $this->assertSame([null, 'Cape Lyne', null, null], array_map(fn ($s) => $s['name'] ?? null, $hit['boardData']['slots']), 'chapeau, cape, amulette, anneau');
        $this->assertStringNotContainsString('Coiffe Testeuse', $this->raw());
        $this->guess('CAPE LYNE');
        $this->assertSame(400, $this->status(), 'déjà proposée');

        $this->guess('Coiffe Testeuse');
        $this->guess('Bague Héra');
        $win = $this->guess('Amulette Zéro');
        $this->assertSame([V::STATUS_WON, 45, 'Panoplie du Test'], [$win['status'], $win['score'], $win['answer']['name']], '1 essai raté : 50 − 5');
        $this->assertSame(['Coiffe Testeuse', 'Cape Lyne', 'Amulette Zéro', 'Bague Héra'], array_column($win['answer']['pieces'], 'name'));
    }

    public function testTheMissingPiecesShowAtTheEnd(): void
    {
        $this->setPuzzle(V::PANOPLIE, V::LEVEL_NORMAL, 10);
        $this->requestAs($this->player, 'POST', '/taverne/panoplie/daily/start', []);
        $this->guess('Coiffe Testeuse');
        $this->requestAs($this->player, 'POST', '/taverne/panoplie/daily/give-up', []);
        $end = $this->requestAs($this->player, 'GET', '/taverne/panoplie/daily');
        $this->assertSame([V::STATUS_GAVE_UP, 0], [$end['status'], $end['score']]);
        $this->assertSame([false, true, true, true], array_column($end['boardData']['slots'], 'missed'));
    }

    public function testTheHints(): void
    {
        $rules = static::getContainer()->get(PanoplieRules::class);
        $puzzle = ['id' => 1, 'game' => V::PANOPLIE, 'level' => V::LEVEL_NORMAL, 'day' => '2026-12-14', 'answer_ref' => 10, 'data' => [], 'x2' => false];
        $this->assertSame('Panoplie de niveau 150, pièces du niveau 140 à 150', $rules->hint($puzzle, 1)['value']);
        $this->assertSame(['Chapeau', 'Cape', 'Amulette', 'Anneau'], $rules->hint($puzzle, 2)['slots']);
        $this->assertSame(['C', 'C', 'A', 'B'], $rules->hint($puzzle, 3)['letters']);
    }

    /** Mode libre (étape 6) : chaque pièce trouvée compte +1 ; la dernière passe à la panoplie suivante. */
    public function testFreeRunCountsEveryPiece(): void
    {
        $run = $this->requestAs($this->player, 'POST', '/taverne/panoplie/free/start', ['difficulty' => 'NORMAL']);
        $this->assertSame(201, $this->status());
        $set = (int) json_decode((string) $this->db->fetchOne('SELECT state FROM taverne_play WHERE id = ?', [$run['id']]), true)['target'];
        $pieces = $set === 10 ? ['Coiffe Testeuse', 'Cape Lyne', 'Bague Héra', 'Amulette Zéro'] : ['Coiffe Voisine', 'Cape Voisine', 'Anneau Voisin', 'Amulette Voisine'];
        $wrong = $set === 10 ? 'Coiffe Voisine' : 'Coiffe Testeuse';
        $id = $run['id'];

        $r = $this->requestAs($this->player, 'POST', "/taverne/free/$id/guess", ['value' => $pieces[0]]);
        $this->assertSame([1, 1, 1], [$r['score'], $r['round'], $r['boardData']['found']]);
        $r = $this->requestAs($this->player, 'POST', "/taverne/free/$id/guess", ['value' => $wrong]);
        $this->assertSame([1, 1], [$r['score'], $r['misses']]);
        $this->requestAs($this->player, 'POST', "/taverne/free/$id/guess", ['value' => $pieces[1]]);
        $this->requestAs($this->player, 'POST', "/taverne/free/$id/guess", ['value' => $pieces[2]]);
        $r = $this->requestAs($this->player, 'POST', "/taverne/free/$id/guess", ['value' => $pieces[3]]);
        $this->assertTrue($r['last']['correct']);
        $this->assertSame([4, 2, 5], [$r['score'], $r['round'], $r['tries']], 'quatre pièces, une erreur');
        $this->assertNotSame($set, (int) json_decode((string) $this->db->fetchOne('SELECT state FROM taverne_play WHERE id = ?', [$id]), true)['target']);
    }
}
