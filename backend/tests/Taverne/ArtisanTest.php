<?php

namespace App\Tests\Taverne;

use App\Entity\User;
use App\Taverne\Draw\ArtisanPool;
use App\Taverne\Game\ArtisanRules;
use App\Taverne\TaverneVocabulary as V;

/**
 * Chaîne d'artisan (10b, étape 5) : quatre objets, trois maillons ; pour chacun, une ressource
 * présente dans les deux recettes voisines, toute ressource commune comptant. Les ressources ne
 * partent qu'une fois trouvées, ou à la fin.
 *
 * Le graphe de test est une ligne : Pain —Blé— Bière —Orge, Houblon— Potion —Eau— Soupe. L'Épée
 * (niveau 150) touche le Pain par le Poivre, mais le jour s'arrête au niveau 100 ; la Rune est de
 * la forgemagie, jamais retenue.
 */
class ArtisanTest extends TaverneTestCase
{
    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO dofus_job (id, name, position, is_active, synced_at) VALUES
              (28, 'Paysan', 1, true, now()), (26, 'Alchimiste', 2, true, now()), (11, 'Forgeron', 3, true, now()), (44, 'Forgemage', 4, true, now())
            SQL);
        $items = [
            [701, 'Blé', 1], [702, 'Orge', 1], [703, 'Houblon', 1], [704, 'Eau', 1], [705, 'Sel', 1], [706, 'Plume', 1], [708, 'Poivre', 1],
            [801, 'Pain', 10], [802, 'Bière', 20], [803, 'Potion', 30], [804, 'Soupe', 40], [806, 'Rune', 50], [809, 'Épée', 150],
        ];
        foreach ($items as [$id, $name, $level]) {
            $this->db->executeStatement('INSERT INTO dofus_item (id, name, icon_id, type_id, level, set_id, is_active, synced_at) VALUES (?, ?, 500, 1, ?, NULL, true, now())', [$id, $name, $level]);
        }
        $recipes = [
            [801, 28, [[701, 2], [708, 1]]],
            [802, 26, [[701, 3], [702, 1], [703, 2]]],
            [803, 26, [[702, 5], [703, 1], [704, 4]]],
            [804, 26, [[704, 2], [705, 3]]],
            [806, 44, [[706, 1], [701, 1]]],
            [809, 11, [[708, 4], [705, 1]]],
        ];
        foreach ($recipes as [$id, $job, $ings]) {
            $json = json_encode(array_map(fn ($i) => ['qty' => $i[1], 'itemId' => $i[0]], $ings));
            $this->db->executeStatement('INSERT INTO dofus_recipe (result_id, job_id, ingredients, is_active, synced_at) VALUES (?, ?, CAST(? AS jsonb), true, now())', [$id, $job, $json]);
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
        return $this->requestAs($this->player, 'POST', '/taverne/artisan/daily/guess', ['value' => $value]);
    }

    public function testChainsAndPool(): void
    {
        $rules = static::getContainer()->get(ArtisanRules::class);
        $this->assertSame([801, 802, 803, 804], $rules->chain(801));
        $this->assertSame([804, 803, 802, 801], $rules->chain(804));
        $this->assertNull($rules->chain(802), 'de la Bière, aucun chemin de quatre objets');
        $this->assertSame([801, 804], static::getContainer()->get(ArtisanPool::class)->candidates(V::LEVEL_NORMAL), 'ni l\'Épée (niveau 150) ni la Rune (forgemagie)');
        $this->assertSame([702, 703], $rules->common(802, 803));
    }

    public function testLinkingTheChain(): void
    {
        $this->setPuzzle(V::ARTISAN, V::LEVEL_NORMAL, 801);
        $daily = $this->requestAs($this->player, 'GET', '/taverne/artisan/daily');
        $this->assertSame([false, true, null], [$daily['started'], $daily['startOnPlay'], $daily['boardData']]);

        $started = $this->requestAs($this->player, 'POST', '/taverne/artisan/daily/start', []);
        $this->assertSame(['Pain', 'Bière', 'Potion', 'Soupe'], array_column($started['boardData']['items'], 'name'));
        $this->assertSame([0, [null, null, null]], [$started['boardData']['current'], array_column($started['boardData']['links'], 'found')]);
        foreach (['Blé', 'Orge', 'Houblon', '"Eau"', 'common'] as $secret) {
            $this->assertStringNotContainsString($secret, $this->raw());
        }

        $search = $this->requestAs($this->player, 'GET', '/taverne/search/resources?q=e');
        $this->assertSame(['Eau', 'Blé', 'Orge', 'Poivre', 'Sel'], array_column($search['items'], 'name'), 'les ressources des recettes retenues, pas la Plume de la Rune');

        $this->guess('Plume');
        $this->assertSame(400, $this->status(), 'pas une ressource des recettes retenues');
        $this->assertSame(1, $this->guess('Sel')['misses']);
        $link = $this->guess('ble');
        $this->assertSame([1, true, 1, 'Blé'], [$link['misses'], $link['last']['guess']['right'], $link['boardData']['current'], $link['boardData']['links'][0]['found']['name']], 'un maillon fermé n\'est pas raté');
        $this->assertSame(2, $this->guess('Blé')['misses'], 'le Blé ne relie pas la Bière à la Potion');
        $this->guess(702);
        $this->assertSame(3, $this->guess(703)['misses'], 'le Houblon était commun au 2e maillon, pas au 3e');
        $win = $this->guess('Eau');
        $this->assertSame([V::STATUS_WON, 35, 'Pain → Soupe'], [$win['status'], $win['score'], $win['answer']['name']]);
        $this->assertSame(['Orge', 'Houblon'], array_column($win['boardData']['links'][1]['common'], 'name'), 'à la fin, toutes les ressources communes');
    }

    public function testTheHints(): void
    {
        $rules = static::getContainer()->get(ArtisanRules::class);
        $puzzle = ['id' => 1, 'game' => V::ARTISAN, 'level' => V::LEVEL_NORMAL, 'day' => '2026-12-14', 'answer_ref' => 801, 'data' => [], 'x2' => false];
        $this->assertSame(['Paysan', 'Alchimiste', 'Alchimiste', 'Alchimiste'], $rules->hint($puzzle, 1)['jobs']);
        $this->assertSame(['×2 et ×3', '×1 et ×5', '×4 et ×2'], $rules->hint($puzzle, 2)['quantities']);
        $this->assertSame(['B', 'O', 'E'], $rules->hint($puzzle, 3)['letters']);
    }
}
