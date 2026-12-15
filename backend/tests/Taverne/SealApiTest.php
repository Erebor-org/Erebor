<?php

namespace App\Tests\Taverne;

use App\Entity\User;
use App\Taverne\TaverneVocabulary as V;

/**
 * Le verrou d'Erebordle par l'API (spec 10, § 12 « Verrou Erebordle ») : 423 `sealed` sur chaque
 * route listée au plan pendant la partie, droits de la table ronde compris ; rien pour un autre
 * membre ; l'autocomplétion d'Erebordle reste ouverte ; accès rétabli à la fin.
 */
class SealApiTest extends TaverneTestCase
{
    /** Une route GET existante par préfixe scellé (plan de l'étape 0, § 3.9). */
    private const SEALED = [
        '/characters/', '/characters/lookup', '/characters/recruiters', '/characters/lead', '/api/characters',
        '/members/{id}/help-profile', '/members/{id}/profile', '/members/{id}/taverne',
        '/statistics', '/dashboard/home', '/dashboard/activity', '/recruitment/dashboard', '/ghost/current', '/mules',
        '/warnings', '/admin/users', '/admin/special-ranks', '/directory/counts', '/help-requests', '/me/help-requests',
        '/notifications', '/taverne/ladders/JEUX', '/roues/membres',
    ];

    private User $player;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->player = $this->member('Siisko');
        $this->db->executeStatement('UPDATE "user" SET roles = ? WHERE id = ?', [json_encode(['ROLE_OWNERS']), $this->player->getId()]);
        $this->em->refresh($this->player);
        $this->other = $this->member('Bardrum');
        $this->setPuzzle(V::EREBORDLE, V::LEVEL_NORMAL, $this->other->getCharacterId());
    }

    private function path(string $p): string
    {
        return str_replace('{id}', (string) $this->other->getCharacterId(), $p);
    }

    private function status(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    public function testEveryListedRouteIsSealedDuringTheGameAndOnlyForThePlayer(): void
    {
        $this->requestAs($this->player, 'POST', '/taverne/erebordle/daily/guess', ['value' => 'Siisko']);
        $this->assertSame(200, $this->status());

        foreach (self::SEALED as $p) {
            $body = $this->requestAs($this->player, 'GET', $this->path($p));
            $this->assertSame(423, $this->status(), $p);
            $this->assertSame(['error' => 'sealed', 'message' => 'Les registres sont scellés le temps de ta partie.'], $body, $p);
        }

        $profile = $this->requestAs($this->player, 'GET', '/user/profile');
        $this->assertSame(200, $this->status(), json_encode($profile));
        $this->assertTrue($profile['sealed']);
        $today = $this->requestAs($this->player, 'GET', '/taverne/today');
        $this->assertSame(200, $this->status(), json_encode($today));
        $this->assertTrue($today['sealed']);
        $this->requestAs($this->player, 'GET', '/taverne/search/members?q=bar');
        $this->assertSame(200, $this->status(), 'l\'autocomplétion d\'Erebordle reste ouverte');
        foreach (['/ranks', '/referentials/jobs', '/rewards', '/me/appearance'] as $open) {
            $this->requestAs($this->player, 'GET', $open);
            $this->assertNotSame(423, $this->status(), $open);
        }

        foreach (['/characters/', '/dashboard/home', '/taverne/ladders/JEUX', '/members/' . $this->player->getCharacterId() . '/profile'] as $p) {
            $this->requestAs($this->other, 'GET', $p);
            $this->assertNotSame(423, $this->status(), 'un autre membre : ' . $p);
        }
        $this->assertFalse($this->requestAs($this->other, 'GET', '/user/profile')['sealed']);
    }

    public function testTheSealFallsAtTheEndOfTheGame(): void
    {
        $this->requestAs($this->player, 'POST', '/taverne/erebordle/daily/hint');
        $this->assertSame(409, $this->status(), 'pas d\'indice avant 4 essais ratés');
        $this->requestAs($this->player, 'GET', '/characters/');
        $this->assertSame(200, $this->status(), 'un indice refusé ne commence rien');

        $this->requestAs($this->player, 'POST', '/taverne/erebordle/daily/guess', ['value' => 'Siisko']);
        $this->requestAs($this->player, 'GET', '/characters/');
        $this->assertSame(423, $this->status(), 'un essai commence la partie');

        $this->requestAs($this->player, 'POST', '/taverne/erebordle/daily/give-up');
        foreach (['/characters/', '/dashboard/home', '/notifications', '/taverne/ladders/JEUX'] as $p) {
            $this->requestAs($this->player, 'GET', $p);
            $this->assertSame(200, $this->status(), $p);
        }
        $this->assertFalse($this->requestAs($this->player, 'GET', '/user/profile')['sealed']);
    }

    public function testAFreeRunSealsFor92SecondsAtMost(): void
    {
        $this->requestAs($this->player, 'POST', '/taverne/erebordle/free/start', ['difficulty' => 'NORMAL']);
        $this->assertSame(201, $this->status());
        $this->requestAs($this->player, 'GET', '/characters/');
        $this->assertSame(423, $this->status());

        $this->moveClockTo('2026-12-14 10:01:33');
        $this->requestAs($this->player, 'GET', '/characters/');
        $this->assertSame(200, $this->status(), 'course finie, même sans fin envoyée');
    }
}
