<?php

namespace App\Tests\Taverne;

use App\Entity\User;
use App\Taverne\Draw\AvisPool;
use App\Taverne\Draw\FragmentPool;
use App\Taverne\Draw\PuzzleDrawer;
use App\Taverne\Game\FragmentRules;
use App\Taverne\TaverneVocabulary as V;

/**
 * Avis de recherche et Fragment (10b, étape 2) : les deux démarrent à « Jouer » ; l'affiche
 * montre zone et niveau, puis famille, butin et silhouette ; le cadre de Fragment s'élargit à
 * chaque essai raté et vise un boss ou une classe. L'Avis ne connaît que les monstres recherchés
 * (énigme, recherche et essais : décision du 16 décembre 2026). La réponse ne part qu'à la fin.
 */
class AvisFragmentTest extends TaverneTestCase
{
    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bestiary();
        $this->fullMonster(1, 'Bouftou Royal', V::MONSTER_BOSS, 40, 101, 1, [1], [11, 12], 99001);
        $this->fullMonster(2, 'Tofu Royal', V::MONSTER_BOSS, 60, 102, 1, [1, 2], [12, 21]);
        $this->fullMonster(3, 'Dragoeuf Ardoise', V::MONSTER_AVIS, 20, 201, 2, [2], [21], 99001);
        $this->fullMonster(4, 'Bouftou', V::MONSTER_MONSTRE, 10, 101, 1, [1], [11, 12]);
        $this->fullMonster(5, 'Sam Sagaz', V::MONSTER_AVIS, 20, 201, 2, [2], [21]);
        $this->db->executeStatement("UPDATE dofus_monster SET drops = '[500, 501]' WHERE id = 3");
        $this->db->executeStatement("UPDATE dofus_monster SET drops = '[500]' WHERE id = 5");
        // Un butin avec icône : sans lui, un monstre n'est pas complet pour l'affiche (spec 10.1, § 1).
        $this->db->executeStatement("UPDATE dofus_monster SET drops = '[500]' WHERE id IN (1, 2)");
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO dofus_item (id, name, icon_id, type_id, level, set_id, is_active, synced_at)
            VALUES (500, 'Écaille d''Ardoise', 500, 15, 20, NULL, true, now()), (501, 'Sans icône', 999, 15, 20, NULL, true, now())
            SQL);
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO dofus_breed (id, name, short_name, spell_ids, is_active, synced_at)
            VALUES (8, 'Iop', 'Iop', '[]', true, now()), (9, 'Crâ', 'Crâ', '[]', true, now())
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

    /** Des essais ratés écrits directement (pour ouvrir les indices sans 8 monstres de plus). */
    private function misses(string $game, int $n): void
    {
        $list = json_encode(array_map(fn ($i) => ['guess' => ['id' => 1000 + $i, 'name' => 'x'], 'feedback' => [], 'correct' => false, 'miss' => true], range(1, $n)));
        $this->db->executeStatement('UPDATE taverne_play SET guesses = CAST(? AS jsonb) WHERE game = ? AND user_id = ?', [$list, $game, $this->player->getId()]);
    }

    public function testPoolsOfBothGames(): void
    {
        $c = static::getContainer();
        $fragment = $c->get(FragmentPool::class)->candidates(V::LEVEL_NORMAL);
        $this->assertContains(-8, $fragment, 'le Iop a son illustration');
        $this->assertNotContains(-9, $fragment, 'le Crâ n\'en a pas dans le pack de test');
        $this->assertSame([1, 2], array_values(array_filter($fragment, fn ($id) => $id > 0)), 'les boss seulement');

        $this->fullMonster(7, 'Boss sans zone', V::MONSTER_BOSS, 70, 102, 1, [], []);
        $this->fullMonster(8, 'Recherché sans zone', V::MONSTER_AVIS, 70, 201, 2, [], []);
        $this->db->executeStatement("UPDATE dofus_monster SET drops = '[500]' WHERE id = 8");
        $this->forgetEligibility();
        $this->assertSame([3, 5], $c->get(AvisPool::class)->candidates(V::LEVEL_NORMAL), 'les recherchés avec une zone seulement, jamais un boss (décision du 16 décembre 2026)');
        $this->assertContains(7, $c->get(FragmentPool::class)->candidates(V::LEVEL_NORMAL), 'Fragment n\'a pas besoin de zone');
    }

    public function testABossDrawnForTheAvisIsReplacedEvenOncePlayed(): void
    {
        // Tirée avant le 16 décembre : un boss, introuvable puisque l'Avis n'accepte que des recherchés.
        $this->setPuzzle(V::AVIS, V::LEVEL_NORMAL, 1);
        $this->finishedPlay($this->member('Bardrum'), '2026-12-14', V::AVIS, V::LEVEL_NORMAL, V::STATUS_LOST);

        $daily = $this->requestAs($this->player, 'GET', '/taverne/avis/daily');
        $this->assertSame(200, $this->status());
        $row = $this->db->fetchAssociative("SELECT answer_ref, data FROM taverne_puzzle WHERE game = 'AVIS' AND day = '2026-12-14'");
        $this->assertContains((int) $row['answer_ref'], [3, 5], 'un recherché à la place (décision du 17 décembre 2026)');
        $data = json_decode((string) $row['data'], true);
        $this->assertSame([[1], null], [$data['retired'], $data['resetBy']]);
        $this->assertSame(0, $this->countSql("SELECT count(*) FROM taverne_play WHERE game = 'AVIS'"), 'les parties impossibles à gagner sont effacées');
        $this->assertTrue($daily['resetAuto']);
        $this->assertNotNull($daily['resetAt']);
        $this->assertStringNotContainsString('Bouftou Royal', $this->raw(), 'jamais l\'ancienne cible');

        // Une fois remplacée, plus rien ne bouge (ni à l'ouverture, ni à minuit).
        $this->requestAs($this->player, 'POST', '/taverne/avis/daily/start', []);
        $drawer = static::getContainer()->get(PuzzleDrawer::class);
        $this->assertFalse($drawer->enforce(V::AVIS, V::LEVEL_NORMAL, $this->paris()->today()));
        $drawer->drawDay($this->paris()->today());
        $this->assertSame((int) $row['answer_ref'], (int) $this->db->fetchOne("SELECT answer_ref FROM taverne_puzzle WHERE game = 'AVIS' AND day = '2026-12-14'"));
        $this->assertSame(1, $this->countSql("SELECT count(*) FROM taverne_play WHERE game = 'AVIS'"));
    }

    public function testMidnightReplacesABossDrawnForTheAvis(): void
    {
        $this->setPuzzle(V::AVIS, V::LEVEL_NORMAL, 2, '2026-12-15');
        $this->finishedPlay($this->player, '2026-12-15', V::AVIS, V::LEVEL_NORMAL, V::STATUS_LOST);
        static::getContainer()->get(PuzzleDrawer::class)->drawDay(\App\Taverne\ParisDay::parse('2026-12-15'));
        $this->assertContains((int) $this->db->fetchOne("SELECT answer_ref FROM taverne_puzzle WHERE game = 'AVIS' AND day = '2026-12-15'"), [3, 5]);
    }

    public function testAWantedPosterThroughTheApi(): void
    {
        $this->setPuzzle(V::AVIS, V::LEVEL_NORMAL, 3);
        $daily = $this->requestAs($this->player, 'GET', '/taverne/avis/daily');
        $this->assertSame([false, true, null, 3, [4, 8, 12]], [$daily['started'], $daily['startOnPlay'], $daily['boardData'], $daily['hintCount'], $daily['hintUnlocks']], 'l\'affiche ne se montre qu\'après « Jouer »');

        $started = $this->requestAs($this->player, 'POST', '/taverne/avis/daily/start', []);
        $this->assertSame(200, $this->status());
        $this->assertSame([true, V::STATUS_PLAYING], [$started['started'], $started['status']]);
        $this->assertSame(['zones' => ['Cité d\'Astrub'], 'moreZones' => 0, 'level' => 20], $started['boardData'], 'l\'affiche : zone et niveau dès le départ');
        $this->assertNull($started['board'], 'pas d\'image de plateau');
        $this->assertStringNotContainsString('Dragoeuf', $this->raw());

        foreach (['Bouftou' => 'un monstre ordinaire', 'Tofu Royal' => 'un boss'] as $name => $what) {
            $this->requestAs($this->player, 'POST', '/taverne/avis/daily/guess', ['value' => $name]);
            $this->assertSame([400, 'L\'affiche ne recherche que des monstres recherchés.'], [$this->status(), json_decode($this->raw(), true)['message']], $what . ' n\'est pas recherché');
        }
        $search = $this->requestAs($this->player, 'GET', '/taverne/search/wanted?q=a');
        $this->assertSame(['Dragoeuf Ardoise', 'Sam Sagaz'], array_column($search['items'], 'name'), 'la recherche de l\'Avis : les recherchés seulement, pas Tofu Royal ni Bouftou Royal');
        $r = $this->requestAs($this->player, 'POST', '/taverne/avis/daily/guess', ['value' => 'Sam Sagaz']);
        $this->assertSame([1, false, V::STATUS_PLAYING], [$r['misses'], $r['last']['correct'], $r['status']]);

        $this->misses(V::AVIS, 8);
        $this->requestAs($this->player, 'POST', '/taverne/avis/daily/hint', []);
        $h = $this->requestAs($this->player, 'POST', '/taverne/avis/daily/hint', []);
        $this->assertSame(['family', 'Dragoeufs'], [$h['hints'][0]['kind'], $h['hints'][0]['value']]);
        $this->assertSame(['item', 'Écaille d\'Ardoise'], [$h['hints'][1]['kind'], $h['hints'][1]['value']], 'le seul objet du butin qui a une icône');
        $this->assertStringStartsWith('/dofus/images/items/500.webp', $h['hints'][1]['image']);
        $this->assertStringNotContainsString('Dragoeuf Ardoise', $this->raw());

        $win = $this->requestAs($this->player, 'POST', '/taverne/avis/daily/guess', ['value' => 'Dragoeuf Ardoise']);
        $this->assertSame([V::STATUS_WON, 10, 'Dragoeuf Ardoise'], [$win['status'], $win['score'], $win['answer']['name']], '8 essais ratés : 50 − 40');
    }

    public function testAFragmentOfAClassThroughTheApi(): void
    {
        $this->setPuzzle(V::FRAGMENT, V::LEVEL_NORMAL, -8);
        $this->requestAs($this->player, 'GET', '/taverne/fragment/daily');
        $this->assertStringNotContainsString('Iop', $this->raw());

        $started = $this->requestAs($this->player, 'POST', '/taverne/fragment/daily/start', []);
        $this->assertMatchesRegularExpression('#^/taverne/fragment/image/[A-Za-z0-9_\-.]+\?n=0$#', $started['board']);
        $this->requestAs($this->player, 'GET', $started['board']);
        $this->assertSame([200, 'image/png'], [$this->status(), $this->client->getResponse()->headers->get('Content-Type')]);
        $this->assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $first = $this->raw();
        $this->assertSame(120, imagesx(imagecreatefromstring($first)), 'un cadre de 40 px (10 % de 400) agrandi 3 fois');

        $search = $this->requestAs($this->player, 'GET', '/taverne/search/fragment?q=io');
        $this->assertSame([['id' => -8, 'name' => 'Iop']], $search['items'], 'les classes, sans image');
        $this->requestAs($this->player, 'GET', '/taverne/search/fragment?q=bou');
        $this->assertStringNotContainsString('image', $this->raw(), 'aucune vignette dans la recherche de Fragment');

        $this->requestAs($this->player, 'POST', '/taverne/fragment/daily/guess', ['value' => 'Dragoeuf Ardoise']);
        $this->assertSame(400, $this->status(), 'un recherché n\'est pas un boss');
        $miss = $this->requestAs($this->player, 'POST', '/taverne/fragment/daily/guess', ['value' => 'Bouftou Royal']);
        $this->assertStringEndsWith('?n=1', $miss['board']);
        $this->requestAs($this->player, 'GET', $miss['board']);
        $this->assertNotSame($first, $this->raw(), 'le cadre s\'est élargi');

        $win = $this->requestAs($this->player, 'POST', '/taverne/fragment/daily/guess', ['value' => -8]);
        $this->assertSame([V::STATUS_WON, 45, 'Iop', 'Classe'], [$win['status'], $win['score'], $win['answer']['name'], $win['answer']['type']]);
        $this->requestAs($this->player, 'GET', $win['board']);
        $this->assertSame(200, $this->status(), 'l\'image entière, une fois la partie finie');
    }

    public function testTheFrameWidensAndStaysOnTheSamePoint(): void
    {
        $rules = static::getContainer()->get(FragmentRules::class);
        $puzzle = ['id' => 1, 'game' => V::FRAGMENT, 'level' => V::LEVEL_NORMAL, 'day' => '2026-12-14', 'answer_ref' => 1, 'data' => [], 'x2' => false];
        $miss = ['guess' => ['id' => 2], 'feedback' => [], 'correct' => false, 'miss' => true];
        $start = $rules->boardImage($puzzle, [], false);
        $later = $rules->boardImage($puzzle, array_fill(0, 15, $miss), false);
        $this->assertSame(['images/monsters/99001.webp', 'crop', FragmentRules::START_MONSTER], [$start['path'], $start['effect'], $start['params']['size']]);
        $this->assertSame(1.0, (float) $later['params']['size'], 'au 15e essai raté : l\'image entière');
        $this->assertSame($start['params']['seed'], $later['params']['seed'], 'le même point d\'un essai à l\'autre');
        $this->assertSame(1.0, $rules->boardImage($puzzle, [], true)['params']['size']);

        $this->assertSame(['family', 'Bouftous'], [$rules->hint($puzzle, 1)['kind'], $rules->hint($puzzle, 1)['value']]);
        $iop = ['answer_ref' => -8] + $puzzle;
        $this->assertSame(['Famille', 'Première lettre', 'Silhouette'], array_map(fn ($n) => $rules->hint($iop, $n)['label'], [1, 2, 3]), 'les mêmes libellés pour un boss et une classe');
        $this->assertSame('I', $rules->hint($iop, 2)['value']);
        $this->assertSame('images/classes/symbols/transparent/logo_8.webp', $rules->silhouetteSource($iop));
    }

    /** Fragment en mode libre Expert (étape 6) : la silhouette seule, et la longueur du nom pour dernier indice. */
    public function testFragmentExpertShowsTheSilhouetteOnly(): void
    {
        $rules = static::getContainer()->get(\App\Taverne\Game\FragmentRules::class);
        $puzzle = ['id' => 0, 'game' => V::FRAGMENT, 'level' => V::LEVEL_EXPERT, 'day' => '2026-12-14', 'answer_ref' => 1, 'data' => [], 'x2' => false, 'free' => true];
        $this->assertSame(['path' => 'images/monsters/99001.webp', 'effect' => 'silhouette', 'params' => []], $rules->boardImage($puzzle, [], false));
        $this->assertSame(['length', '12 lettres'], [$rules->hint($puzzle, 3)['kind'], $rules->hint($puzzle, 3)['value']], 'Bouftou Royal');
        $this->assertSame('crop', $rules->boardImage(['free' => true, 'level' => V::LEVEL_NORMAL] + $puzzle, [], false)['effect']);

        $run = $this->requestAs($this->player, 'POST', '/taverne/fragment/free/start', ['difficulty' => 'EXPERT']);
        $this->assertSame(201, $this->status());
        // La cible tirée peut être une classe sans logo dans les fixtures : on la fixe au Bouftou Royal.
        $this->db->executeStatement("UPDATE taverne_play SET state = jsonb_set(state, '{target}', '1') WHERE id = ?", [$run['id']]);
        $this->requestAs($this->player, 'GET', $run['board']);
        $this->assertSame(200, $this->status());
    }
}
