<?php

namespace App\Tests\Taverne;

use App\Taverne\ParisDay;
use App\Taverne\TaverneVocabulary as V;

/**
 * Le tirage du jour (spec 10, § 12 « Tirage ») : une énigme par jeu et par niveau, idempotent ;
 * viviers de Dofusdle Normal et Expert ; pas de répétition dans la fenêtre ; ×2 différent de la
 * veille ; Erebordle ne tire que des principaux actifs, et d'abord ceux jamais sortis.
 */
class DrawTest extends TaverneTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->monster(1, 'Bouftou Royal', V::MONSTER_BOSS);
        $this->monster(2, 'Bandit recherché', V::MONSTER_AVIS);
        $this->monster(3, 'Bouftou', V::MONSTER_MONSTRE);
        $this->monster(4, 'Kwak de Glace', V::MONSTER_QUETE);
        $this->monster(5, 'Archi caché', V::MONSTER_ARCHI, false);
        $this->monster(6, 'Boss disparu', V::MONSTER_BOSS, true, false);
        $this->member('Siisko');
    }

    private function puzzles(string $day): array
    {
        return $this->db->fetchAllAssociative('SELECT game, level, answer_ref, x2 FROM taverne_puzzle WHERE day = ? ORDER BY game, level', [$day]);
    }

    public function testOnePuzzlePerGameAndLevelAndIdempotent(): void
    {
        $created = $this->drawer()->drawDay(ParisDay::parse('2026-12-14'));
        $this->assertCount(3, $created, 'Dofusdle Normal et Expert, Erebordle');
        $this->assertSame([], $this->drawer()->drawDay(ParisDay::parse('2026-12-14')), 'relancé : rien de plus');

        $rows = $this->puzzles('2026-12-14');
        $this->assertSame([[V::DOFUSDLE, V::LEVEL_EXPERT], [V::DOFUSDLE, V::LEVEL_NORMAL], [V::EREBORDLE, V::LEVEL_NORMAL]], array_map(fn ($r) => [$r['game'], $r['level']], $rows));
        $x2 = array_unique(array_map(fn ($r) => $r['game'], array_filter($rows, fn ($r) => $r['x2'])));
        $this->assertCount(1, $x2, 'un seul jeu ×2, sur toutes ses énigmes');
        if ($x2 === [V::DOFUSDLE]) {
            $this->assertSame(2, count(array_filter($rows, fn ($r) => $r['x2'])), 'les deux énigmes de Dofusdle');
        }
    }

    public function testDofusdlePoolsByLevel(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $day = ParisDay::parse('2026-01-01')->modify("+$i days");
            $this->drawer()->drawDay($day);
        }
        $normal = array_map('intval', $this->db->fetchFirstColumn("SELECT DISTINCT answer_ref FROM taverne_puzzle WHERE game = 'DOFUSDLE' AND level = 'NORMAL'"));
        $expert = array_map('intval', $this->db->fetchFirstColumn("SELECT DISTINCT answer_ref FROM taverne_puzzle WHERE game = 'DOFUSDLE' AND level = 'EXPERT'"));
        sort($normal);
        sort($expert);
        $this->assertSame([1], $normal, 'Normal : les boss de donjon seulement (spec 10.1, § 2)');
        $this->assertSame([1], $expert, 'Expert aussi : seuls des boss tombent en énigme (décision du 15 décembre 2026)');
    }

    public function testATargetDrawnAheadUnderOldRulesIsReplacedIfNobodyPlayed(): void
    {
        // Tirées d'avance avec d'anciennes règles : un avis de recherche en Normal et en Expert.
        $this->setPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL, 2, '2026-12-17');
        $this->setPuzzle(V::DOFUSDLE, V::LEVEL_EXPERT, 2, '2026-12-17');
        $this->finishedPlay($this->member('Bardrum'), '2026-12-17', V::DOFUSDLE, V::LEVEL_EXPERT);

        $this->drawer()->drawDay(ParisDay::parse('2026-12-17'));

        $normal = $this->db->fetchAssociative("SELECT answer_ref, data FROM taverne_puzzle WHERE game = 'DOFUSDLE' AND level = 'NORMAL' AND day = '2026-12-17'");
        $this->assertSame(1, (int) $normal['answer_ref'], 'personne n\'a joué : une cible du vivier actuel');
        $data = json_decode((string) $normal['data'], true);
        $this->assertSame([2], $data['retired']);
        $this->assertArrayNotHasKey('resetAt', $data, 'pas de bandeau : rien n\'a été joué');
        $this->assertSame(2, (int) $this->db->fetchOne("SELECT answer_ref FROM taverne_puzzle WHERE game = 'DOFUSDLE' AND level = 'EXPERT' AND day = '2026-12-17'"), 'déjà jouée : elle reste');

        $this->assertSame([], $this->drawer()->drawDay(ParisDay::parse('2026-12-17')), 'relancé : rien de plus');
    }

    public function testNoRepeatInsideTheWindow(): void
    {
        // Le boss 1 et onze boss de plus : 12 cibles possibles en Normal.
        for ($id = 10; $id < 21; $id++) {
            $this->monster($id, 'Boss ' . $id, V::MONSTER_BOSS);
        }
        $drawer = $this->drawer();
        for ($i = 0; $i < 12; $i++) {
            $drawer->drawDay(ParisDay::parse('2026-03-01')->modify("+$i days"));
        }
        $targets = array_map('intval', $this->db->fetchFirstColumn("SELECT answer_ref FROM taverne_puzzle WHERE game = 'DOFUSDLE' AND level = 'NORMAL' ORDER BY day"));
        $this->assertCount(12, array_unique($targets), '12 cibles possibles, 12 jours : aucune répétition');

        // Le vivier épuisé dans la fenêtre : on reprend la plus anciennement tirée.
        $drawer->drawDay(ParisDay::parse('2026-03-13'));
        $this->assertSame($targets[0], (int) $this->db->fetchOne("SELECT answer_ref FROM taverne_puzzle WHERE game = 'DOFUSDLE' AND level = 'NORMAL' AND day = '2026-03-13'"));
    }

    public function testX2IsNeverYesterdaysGame(): void
    {
        $drawer = $this->drawer();
        $previous = null;
        for ($i = 0; $i < 20; $i++) {
            $day = ParisDay::parse('2026-05-01')->modify("+$i days");
            $drawer->drawDay($day);
            $x2 = $this->db->fetchOne('SELECT game FROM taverne_puzzle WHERE day = ? AND x2 LIMIT 1', [ParisDay::format($day)]);
            $this->assertNotFalse($x2);
            $this->assertNotSame($previous, $x2, 'jour ' . ParisDay::format($day));
            $previous = $x2;
        }
    }

    public function testErebordleDrawsActiveMainsAndNeverDrawnFirst(): void
    {
        $archived = $this->makeCharacter('Ancien', $this->rank);
        $archived->setIsArchived(true);
        $this->member('Bardrum');
        $this->member('Murdrab');
        $this->em->flush();
        $active = array_map('intval', $this->db->fetchFirstColumn('SELECT id FROM characters WHERE is_archived = false ORDER BY id'));

        $drawer = $this->drawer();
        for ($i = 0; $i < 3; $i++) {
            $drawer->drawDay(ParisDay::parse('2026-06-01')->modify("+$i days"));
        }
        $drawn = array_map('intval', $this->db->fetchFirstColumn("SELECT answer_ref FROM taverne_puzzle WHERE game = 'EREBORDLE' ORDER BY day"));
        sort($drawn);
        $this->assertSame($active, $drawn, 'les trois principaux actifs, chacun une fois, jamais l\'archivé');
    }
}
