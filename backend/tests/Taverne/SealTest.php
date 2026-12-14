<?php

namespace App\Tests\Taverne;

use App\Taverne\Seal\SealGuard;
use App\Taverne\TaverneVocabulary as V;

/**
 * Le verrou d'Erebordle (spec 10, § 12 « Verrou ») : scellé pendant la partie du jour en cours,
 * rouvert à la fin, sans effet sur les autres membres ; une partie d'hier ne scelle plus rien ;
 * une course libre scelle 92 s au plus. Les réponses 423 des routes arrivent à l'étape 3.
 */
class SealTest extends TaverneTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->monster(1, 'Bouftou Royal', V::MONSTER_BOSS);
        $this->monster(2, 'Kwak', V::MONSTER_MONSTRE);
    }

    private function guard(): SealGuard
    {
        return new SealGuard($this->db, $this->paris());
    }

    public function testSealedDuringTheDailyGameOnlyForThePlayer(): void
    {
        [$player, $other] = [$this->member('Siisko'), $this->member('Bardrum')];
        $plays = $this->plays();
        $this->assertFalse($this->guard()->isSealed($player->getId()), 'avant la partie');

        $plays->guess($player->getId(), V::EREBORDLE, V::LEVEL_NORMAL, 'faux');
        $this->assertTrue($this->guard()->isSealed($player->getId()), 'pendant la partie');
        $this->assertFalse($this->guard()->isSealed($other->getId()), 'jamais les autres');

        $plays->guess($player->getId(), V::EREBORDLE, V::LEVEL_NORMAL, 'juste');
        $this->assertFalse($this->guard()->isSealed($player->getId()), 'trouvé : rouvert');
    }

    public function testGiveUpAndDofusdleDoNotSeal(): void
    {
        $player = $this->member('Siisko');
        $plays = $this->plays();
        $plays->guess($player->getId(), V::DOFUSDLE, V::LEVEL_NORMAL, 'faux');
        $this->assertFalse($this->guard()->isSealed($player->getId()), 'Dofusdle ne scelle rien');

        $plays->guess($player->getId(), V::EREBORDLE, V::LEVEL_NORMAL, 'faux');
        $this->assertTrue($this->guard()->isSealed($player->getId()), 'un essai commence la partie');
        $plays->giveUp($player->getId(), V::EREBORDLE, V::LEVEL_NORMAL);
        $this->assertFalse($this->guard()->isSealed($player->getId()), 'abandon : rouvert');
    }

    public function testYesterdaysUnfinishedGameNoLongerSeals(): void
    {
        $player = $this->member('Siisko');
        $this->plays()->guess($player->getId(), V::EREBORDLE, V::LEVEL_NORMAL, 'faux');
        $this->moveClockTo('2026-12-14 23:01:00'); // 00 h 01 à Paris, la commande de minuit n'est pas passée
        $this->assertFalse($this->guard()->isSealed($player->getId()));
    }

    public function testFreeRunSealsAtMost92Seconds(): void
    {
        $player = $this->member('Siisko');
        $this->db->executeStatement(
            "INSERT INTO taverne_play (user_id, game, mode, status, guesses, hints_used, score, state, started_at) VALUES (?, 'EREBORDLE', 'FREE', 'EN_COURS', '[]', 0, 0, '{}', ?)",
            [$player->getId(), '2026-12-14 10:00:00+00'],
        );
        $this->moveClockTo('2026-12-14 10:01:31');
        $this->assertTrue($this->guard()->isSealed($player->getId()), '91 s');
        $this->moveClockTo('2026-12-14 10:01:33');
        $this->assertFalse($this->guard()->isSealed($player->getId()), '93 s : la course est finie, même sans fin envoyée');
    }
}
