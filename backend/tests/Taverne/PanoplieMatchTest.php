<?php

namespace App\Tests\Taverne;

use App\Entity\User;
use App\Taverne\Game\Feedback;
use App\Taverne\Game\ItemMatcher;
use App\Taverne\TaverneVocabulary as V;

/**
 * Panoplie, la saisie libre et tolérante (spec 10.1, § 4 et § 12) : casse, accents, apostrophes ;
 * 1, 2 et 3 fautes selon la longueur ; égalité entre deux objets → pas d'essai compté ; objet hors
 * panoplie → essai raté ; rien → pas d'essai compté ; aucune liste dans les réponses ; une limite
 * contre le sondage.
 */
class PanoplieMatchTest extends TaverneTestCase
{
    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO dofus_item_type (id, name, super_type_id, is_active, synced_at) VALUES
              (16, 'Chapeau', 10, true, now()), (17, 'Cape', 11, true, now()), (1, 'Amulette', 1, true, now()), (9, 'Anneau', 3, true, now())
            SQL);
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO dofus_item_set (id, name, item_ids, level, is_active, synced_at) VALUES
              (30, 'Panoplie du Jour', '[]', 150, true, now()), (31, 'Panoplie Voisine', '[]', 150, true, now())
            SQL);
        $rows = [
            // La panoplie du jour.
            [301, 'Gelano', 9, 30], [302, 'Coiffe du Tofu', 16, 30], [303, 'Amulette du Bouftou Royal', 1, 30], [304, 'Anneau Rouge', 9, 30], [305, 'Cape d\'Hiver', 17, 30],
            // D'autres pièces : deux capes à égale distance de « cape loire », un anneau voisin de l'Anneau Rouge.
            [311, 'Cape Noire', 17, 31], [312, 'Cape Moire', 17, 31], [313, 'Anneau Bouge', 9, 31], [314, 'Coiffe Voisine', 16, 31],
        ];
        foreach ($rows as [$id, $name, $type, $set]) {
            $this->db->executeStatement('INSERT INTO dofus_item (id, name, icon_id, type_id, level, set_id, is_active, synced_at) VALUES (?, ?, 500, ?, 150, ?, true, now())', [$id, $name, $type, $set]);
        }
        $this->player = $this->member('Siisko');
        $this->setPuzzle(V::PANOPLIE, V::LEVEL_NORMAL, 30);
        $this->requestAs($this->player, 'POST', '/taverne/panoplie/daily/start', []);
    }

    private function guess(string $value): array
    {
        return $this->requestAs($this->player, 'POST', '/taverne/panoplie/daily/guess', ['value' => $value]);
    }

    private function status(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    private function misses(): int
    {
        return (int) $this->db->fetchOne("SELECT coalesce(jsonb_array_length(guesses), 0) FROM taverne_play WHERE game = 'PANOPLIE'");
    }

    public function testNormalisationAndDistance(): void
    {
        $this->assertSame('amulette du bouftou royal', Feedback::loose("  AMULETTE-du  Bouftou   Royal "));
        $this->assertSame('cape d hiver', Feedback::loose('Cape d’Hiver'));
        $this->assertSame([1, 1, 2, 2, 3], [ItemMatcher::tolerance(5), ItemMatcher::tolerance(8), ItemMatcher::tolerance(9), ItemMatcher::tolerance(16), ItemMatcher::tolerance(17)]);
        $d = fn (string $a, string $b) => ItemMatcher::distance(mb_str_split($a), mb_str_split($b), 5);
        $this->assertSame(1, $d('bouftou', 'boufotu'), 'deux lettres inversées : une faute');
        $this->assertSame(1, $d('boufbotes', 'boufbottes'));
        $this->assertSame(2, $d('amulete du boufto', 'amulette du bouftou'));
    }

    public function testCaseAccentsApostrophesAndToleratedTypos(): void
    {
        $r = $this->guess('cape d hiver');
        $this->assertSame([true, 'Cape d\'Hiver', 0], [$r['last']['guess']['right'], $r['last']['guess']['name'], $r['last']['guess']['fixes']], 'apostrophe et casse ignorées ; le vrai nom s\'affiche');
        $this->assertSame('cape d hiver', $r['last']['guess']['typed']);

        $r = $this->guess('gelno');
        $this->assertSame([true, 'Gelano', 1], [$r['last']['guess']['right'], $r['last']['guess']['name'], $r['last']['guess']['fixes']], '5 lettres : une faute permise');
        $r = $this->guess('COIFE DU TOF');
        $this->assertSame([true, 'Coiffe du Tofu', 2], [$r['last']['guess']['right'], $r['last']['guess']['name'], $r['last']['guess']['fixes']], '12 lettres : deux fautes');
        $r = $this->guess('amulete du boufto royl');
        $this->assertSame([true, 'Amulette du Bouftou Royal', 3], [$r['last']['guess']['right'], $r['last']['guess']['name'], $r['last']['guess']['fixes']], 'au-delà de 16 : trois fautes');
        $this->assertSame(0, $r['misses']);
    }

    public function testTooFarIsNothingAndCountsNoTry(): void
    {
        foreach (['glno' => 'Gelano à deux fautes, sur 4 lettres', 'chapo' => 'rien'] as $typed => $why) {
            $r = $this->guess($typed);
            $this->assertSame([400, sprintf('Aucun objet ne ressemble à « %s ».', $typed)], [$this->status(), $r['message']], $why);
        }
        $this->assertSame(0, $this->misses(), 'aucun essai compté');
    }

    public function testATieIsAmbiguousButTheSetComesFirst(): void
    {
        $r = $this->guess('cape loire');
        $this->assertSame([400, 'Plusieurs objets ressemblent à « cape loire » : précise.'], [$this->status(), $r['message']]);
        $this->assertSame(0, $this->misses(), 'pas d\'essai compté');

        $r = $this->guess('anneau souge');
        $this->assertSame([true, 'Anneau Rouge'], [$r['last']['guess']['right'], $r['last']['guess']['name']], 'à égalité, la pièce de la panoplie passe devant');
    }

    public function testAnotherItemIsAMissAndNoListLeaves(): void
    {
        $r = $this->guess('coiffe voisine');
        $this->assertSame([false, 'Coiffe Voisine', 1], [$r['last']['guess']['right'], $r['last']['guess']['name'], $r['misses']], 'objet reconnu hors panoplie : essai raté');
        $raw = (string) $this->client->getResponse()->getContent();
        foreach (['Gelano', 'Cape Noire', 'Cape Moire', 'Anneau Bouge', 'Coiffe du Tofu'] as $other) {
            $this->assertStringNotContainsString($other, $raw, 'aucune liste de candidats');
        }
        $this->guess('cape loire');
        $this->assertStringNotContainsString('Cape Noire', (string) $this->client->getResponse()->getContent());
    }

    public function testProbingIsRateLimited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->guess('xyzzy ' . $i);
            $this->assertSame(400, $this->status());
        }
        $r = $this->guess('xyzzy encore');
        $this->assertSame([429, 'too_many_requests'], [$this->status(), $r['error']]);
        $this->guess('Gelano');
        $this->assertSame(429, $this->status(), 'on attend une minute avant de reproposer');
        $this->assertSame(0, $this->misses());

        // Une minute plus tard (la limite suit l'horloge du système : on vide son compteur).
        static::getContainer()->get('cache.discord_rate_limiter_test')->clear();
        $r = $this->guess('Gelano');
        $this->assertSame(200, $this->status());
        $this->assertTrue($r['last']['guess']['right']);
    }
}
