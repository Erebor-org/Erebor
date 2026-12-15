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
        // Les types des ressources (l'indice II) : céréales, liquides.
        $this->db->executeStatement("INSERT INTO dofus_item_type (id, name, super_type_id, is_active, synced_at) VALUES (1, 'Objet', 9, true, now()), (58, 'Céréale', 9, true, now()), (59, 'Liquide', 9, true, now())");
        $types = [701 => 58, 702 => 58, 704 => 59];
        foreach ($items as [$id, $name, $level]) {
            $this->db->executeStatement('INSERT INTO dofus_item (id, name, icon_id, type_id, level, set_id, is_active, synced_at) VALUES (?, ?, 500, ?, ?, NULL, true, now())', [$id, $name, $types[$id] ?? 1, $level]);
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

    /** Les réponses masquées ne partent jamais vers le navigateur : ni id, ni nom, ni icône. */
    private function assertNothingHidden(array $board, array $hidden): void
    {
        $json = json_encode($board, JSON_UNESCAPED_UNICODE);
        foreach ($hidden as $id => $name) {
            $this->assertStringNotContainsString('"' . $name . '"', $json, $name . ' est masquée');
            $this->assertStringNotContainsString('"id":' . $id . ',', $json, $name . ' est masquée (id)');
        }
    }

    public function testLinkingTheChain(): void
    {
        $this->setPuzzle(V::ARTISAN, V::LEVEL_NORMAL, 801);
        $daily = $this->requestAs($this->player, 'GET', '/taverne/artisan/daily');
        $this->assertSame([false, true, null], [$daily['started'], $daily['startOnPlay'], $daily['boardData']]);

        $started = $this->requestAs($this->player, 'POST', '/taverne/artisan/daily/start', []);
        $board = $started['boardData'];
        $this->assertSame(['Pain', 'Bière', 'Potion', 'Soupe'], array_column($board['items'], 'name'));
        $this->assertSame(['Paysan', 'Alchimiste', 'Alchimiste', 'Alchimiste'], array_column($board['items'], 'job'));
        $this->assertSame([0, [null, null, null]], [$board['current'], array_column($board['links'], 'found')]);

        // Les deux recettes du maillon en cours : Pain (Blé ×2, Poivre ×1) et Bière (Blé ×3, Orge ×1, Houblon ×2).
        [$pain, $biere] = $board['recipes'];
        $this->assertSame(['Pain', 'Paysan'], [$pain['item']['name'], $pain['item']['job']]);
        $this->assertSame([['hidden' => true, 'kind' => 'common', 'qty' => 2], ['id' => 708, 'name' => 'Poivre', 'qty' => 1]], array_map(fn (array $r) => array_intersect_key($r, array_flip(['hidden', 'kind', 'qty', 'id', 'name'])), $pain['ingredients']), 'le Blé, commun, est une case « ? » avec sa quantité ; le Poivre est visible');
        $this->assertSame([['common', 3], ['later', 1], ['later', 2]], array_map(fn (array $r) => [$r['kind'], $r['qty']], $biere['ingredients']), 'l\'Orge et le Houblon ferment le maillon suivant : masqués aussi');
        $this->assertNothingHidden($started, [701 => 'Blé', 702 => 'Orge', 703 => 'Houblon', 704 => 'Eau']);

        $search = $this->requestAs($this->player, 'GET', '/taverne/search/resources?q=e');
        $this->assertSame(['Eau', 'Blé', 'Orge', 'Poivre', 'Sel'], array_column($search['items'], 'name'), 'les ressources des recettes retenues, pas la Plume de la Rune');

        $this->guess('Plume');
        $this->assertSame(400, $this->status(), 'pas une ressource des recettes retenues');
        $miss = $this->guess('Sel');
        $this->assertSame([1, 'NONE', ['Pain', 'Bière']], [$miss['misses'], $miss['last']['guess']['where'], $miss['last']['guess']['between']], 'dans aucune des deux recettes');
        $this->assertSame('A_ONLY', $this->guess('Poivre')['last']['guess']['where'], 'dans la recette du Pain seulement');
        $this->assertNothingHidden($this->requestAs($this->player, 'GET', '/taverne/artisan/daily'), [701 => 'Blé', 702 => 'Orge', 703 => 'Houblon', 704 => 'Eau']);

        $link = $this->guess('ble');
        $this->assertSame([2, true, 'BOTH', 1, 'Blé'], [$link['misses'], $link['last']['guess']['right'], $link['last']['guess']['where'], $link['boardData']['current'], $link['boardData']['links'][0]['found']['name']], 'un maillon fermé n\'est pas raté');
        // Maillon 2 : Bière (Blé, Orge, Houblon) et Potion (Orge, Houblon, Eau). Le Blé trouvé reste visible.
        [$biere, $potion] = $link['boardData']['recipes'];
        $this->assertSame(['Blé', 'common', 'common'], array_map(fn (array $r) => $r['name'] ?? $r['kind'], $biere['ingredients']));
        $this->assertTrue($biere['ingredients'][0]['found']);
        $this->assertSame(['common', 'common', 'later'], array_map(fn (array $r) => $r['name'] ?? $r['kind'], $potion['ingredients']), 'l\'Eau ferme le 3e maillon');
        $this->assertNothingHidden($link, [702 => 'Orge', 703 => 'Houblon', 704 => 'Eau']);

        $this->assertSame([3, 'A_ONLY'], [$this->guess('Blé')['misses'], $this->requestAs($this->player, 'GET', '/taverne/artisan/daily')['guesses'][3]['guess']['where']], 'le Blé ne relie pas la Bière à la Potion');
        $this->guess(702);
        $r = $this->guess(703);
        $this->assertSame([4, 'A_ONLY'], [$r['misses'], $r['last']['guess']['where']], 'le Houblon était commun au 2e maillon, pas au 3e');
        $this->assertSame('B_ONLY', $this->guess('Sel')['last']['guess']['where'], 'le Sel est dans la recette de la Soupe seulement');
        $win = $this->guess('Eau');
        $this->assertSame([V::STATUS_WON, 25, 'Pain → Soupe'], [$win['status'], $win['score'], $win['answer']['name']]);
        $this->assertSame(['Orge', 'Houblon'], array_column($win['boardData']['links'][1]['common'], 'name'), 'à la fin, toutes les ressources communes');
        $this->assertSame([[], []], array_map(fn (array $r) => array_filter($r['ingredients'], fn (array $i) => $i['hidden'] ?? false), $win['boardData']['recipes']), 'à la fin, plus rien de masqué');
    }

    public function testTheHints(): void
    {
        $rules = static::getContainer()->get(ArtisanRules::class);
        $puzzle = ['id' => 1, 'game' => V::ARTISAN, 'level' => V::LEVEL_NORMAL, 'day' => '2026-12-14', 'answer_ref' => 801, 'data' => [], 'x2' => false];
        $this->assertSame([['Paysan', 'Alchimiste'], ['Alchimiste', 'Alchimiste'], ['Alchimiste', 'Alchimiste']], $rules->hint($puzzle, 1)['links'], 'les métiers des deux objets de chaque maillon');
        $this->assertSame(['Céréale', 'Céréale', 'Liquide'], $rules->hint($puzzle, 2)['links'], 'le type de la ressource, plus les quantités');
        $this->assertSame(['B', 'O', 'E'], $rules->hint($puzzle, 3)['links']);
    }

    /** Mode libre Difficile (spec 10.1, § 5) : toutes les ressources des deux recettes sont masquées. */
    public function testHardFreeRunMasksEveryResource(): void
    {
        $run = $this->requestAs($this->player, 'POST', '/taverne/artisan/free/start', ['difficulty' => 'DIFFICILE']);
        $this->assertSame(201, $this->status());
        $board = $run['boardData'];
        $this->assertTrue($board['hard']);
        foreach ($board['recipes'] as $recipe) {
            foreach ($recipe['ingredients'] as $ing) {
                $this->assertSame(['hidden', 'kind', 'qty'], array_keys($ing), 'seulement la quantité et la place');
                $this->assertSame('hidden', $ing['kind'], 'rien ne dit lesquelles sont communes');
            }
        }
        $this->assertNothingHidden($run, [701 => 'Blé', 702 => 'Orge', 703 => 'Houblon', 704 => 'Eau', 705 => 'Sel', 708 => 'Poivre']);
    }
}
