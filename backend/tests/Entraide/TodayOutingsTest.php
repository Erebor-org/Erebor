<?php

namespace App\Tests\Entraide;

/**
 * Les sorties du jour de l'accueil (spec 10.1, § 9 et § 12) : seulement les demandes datées
 * d'aujourd'hui, heure de Paris (autour de minuit), ouvertes ou complètes, les miennes comprises,
 * avec l'heure de Paris et le drapeau « ce soir » calculés par le serveur.
 */
class TodayOutingsTest extends EntraideTestCase
{
    public function testOnlyTodayInParisMineIncluded(): void
    {
        // Les demandes se créent la veille au soir (21 h à Paris) : une date doit être à venir.
        $this->moveTo('2026-12-13 20:00:00');
        $me = $this->member('Siisko');
        $other = $this->member('Bardrum');
        // Le 14 décembre à Paris : 00 h 10 (le 13 à 23 h 10 UTC), 21 h, et 23 h 50.
        $early = $this->datedRequest($other, '2026-12-14 00:10');
        $mine = $this->datedRequest($me, '2026-12-14 21:00');
        $late = $this->datedRequest($other, '2026-12-14 23:50');
        // Hors du jour : la veille à 23 h 50, le lendemain à 00 h 10, et « dès que possible ».
        $this->datedRequest($other, '2026-12-13 23:50');
        $this->datedRequest($other, '2026-12-15 00:10');
        $this->dungeonRequest($other);

        $this->moveTo('2026-12-13 23:20:00');   // 00 h 20 à Paris, le 14
        $items = $this->requestAs($me, 'GET', '/help-requests?when=TODAY&includeMine=1')['items'];
        $this->assertSame([$early->getId(), $mine->getId(), $late->getId()], array_column($items, 'id'), 'le jour de Paris, par heure, la mienne comprise');
        $this->assertSame(['00:10', '21:00', '23:50'], array_column(array_column($items, 'when'), 'time'));
        $this->assertSame([false, true, true], array_column(array_column($items, 'when'), 'evening'), 'ce soir : à partir de 18 h');
        $this->assertSame([false, true, false], array_column($items, 'mine'));
        $this->assertNull($items[1]['match'], 'pas de « ça te correspond » sur ma propre demande');

        $without = $this->requestAs($me, 'GET', '/help-requests?when=TODAY')['items'];
        $this->assertSame([$early->getId(), $late->getId()], array_column($without, 'id'), 'sans includeMine, le tableau reste comme avant');
    }

    private function moveTo(string $utc): void
    {
        static::mockTime($utc . ' UTC');
    }
}
