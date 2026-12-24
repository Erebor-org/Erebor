<?php

namespace App\Tests\Taverne;

use App\Entity\User;
use App\Taverne\Image\ImageToken;
use App\Taverne\TaverneVocabulary as V;

/**
 * Les routes du jour (spec 10, § 8 et § 12) : le jour, une partie complète de Dofusdle par l'API,
 * la silhouette par jeton, l'autocomplétion limitée au vivier, et ce qui est refusé (membre
 * inactif, jeu absent, essais trop rapides). La réponse du jour ne part jamais avant la fin.
 */
class TaverneApiTest extends TaverneTestCase
{
    private User $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bestiary();
        $this->fullMonster(1, 'Bouftou Royal', V::MONSTER_BOSS, 40, 101, 1, [1], [11, 12], 99001);
        $this->fullMonster(2, 'Tofu Royal', V::MONSTER_BOSS, 60, 102, 1, [1, 2], [12, 21]);
        $this->fullMonster(3, 'Dragoeuf Ardoise', V::MONSTER_BOSS, 20, 201, 2, [2], [21]);
        $this->fullMonster(4, 'Bouftou', V::MONSTER_MONSTRE, 10, 101, 1, [1], [11, 12]);
        $this->fullMonster(5, 'Wa Wabbit', V::MONSTER_BOSS, 80, 102, 1, [2], [21]);
        $this->fullMonster(6, 'Kardorim', V::MONSTER_BOSS, 30, 201, 2, [2], [21]);
        $this->fullMonster(7, 'Bandit recherché', V::MONSTER_AVIS, 30, 201, 2, [2], [21]);
        // Huit boss de plus, pour aller jusqu'à 12 essais ratés (le 3e indice).
        foreach (range(1, 8) as $i) {
            $this->fullMonster(10 + $i, 'Boss d\'essai ' . $i, V::MONSTER_BOSS, 50 + $i, 102, 1, [2], [21]);
        }
        $this->player = $this->member('Siisko');
        $this->setPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL, 1, '2026-12-14', true);
        $this->setPuzzle(V::DOFUSDLE, V::LEVEL_EXPERT, 4);
        $this->setPuzzle(V::EREBORDLE, V::LEVEL_NORMAL, $this->player->getCharacterId());
    }

    private function status(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    private function raw(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    public function testTodayListsTheSevenGamesWithoutAnswers(): void
    {
        $today = $this->requestAs($this->player, 'GET', '/taverne/today');
        $this->assertSame(200, $this->status());
        $this->assertSame('2026-12-14', $today['day']);
        $this->assertCount(7, $today['games']);
        $available = array_values(array_filter($today['games'], fn ($g) => $g['available']));
        $this->assertSame(['DOFUSDLE', 'SORTDLE', 'FRAGMENT', 'PANOPLIE', 'ARTISAN', 'EREBORDLE', 'AVIS'], array_column($available, 'game'));
        $this->assertSame(['NORMAL', 'EXPERT'], array_column($available[0]['puzzles'], 'level'));
        $this->assertTrue($available[0]['x2']);
        $dofusdle = $available[0]['puzzles'];
        $this->assertSame([[true, null, 100], [false, null, 75]], array_map(fn ($p) => [$p['x2'], $p['renown'], $p['maxRenown']], $dofusdle), 'Renommée maximale, ×2 compris');
        $this->assertSame([false, null, 50], [$available[5]['puzzles'][0]['x2'], $available[5]['puzzles'][0]['renown'], $available[5]['puzzles'][0]['maxRenown']]);
        $this->assertFalse($today['sealed']);
        $this->assertSame(0, $today['renownToday']);
        $this->assertNotNull($today['nextReward']);
        foreach (['Bouftou Royal', '99001', '"answer_ref"'] as $secret) {
            $this->assertStringNotContainsString($secret, $this->raw());
        }
    }

    public function testOnlyTheMeneurResetsADailyPuzzle(): void
    {
        $won = $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/guess', ['value' => 'Bouftou Royal', 'level' => 'NORMAL']);
        $this->assertSame(V::STATUS_WON, $won['status']);
        $renown = $this->countSql('SELECT coalesce(sum(points), 0) FROM renown_entry WHERE user_id = ?', [$this->player->getId()]);
        $this->assertGreaterThan(0, $renown);

        $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/reset', ['level' => 'NORMAL']);
        $this->assertSame(403, $this->status(), 'un membre sans le rôle Meneur');

        $meneur = $this->member('Meneur');
        $meneur->setRoles(['ROLE_USER', 'ROLE_OWNERS']);
        $this->em->flush();
        $r = $this->requestAs($meneur, 'POST', '/taverne/dofusdle/daily/reset', ['level' => 'NORMAL']);
        $this->assertSame(200, $this->status(), $this->raw());
        $this->assertSame([1, null, false], [$r['erased'], $r['status'], $r['started']]);
        $this->assertNotNull($r['resetAt']);
        $this->assertStringNotContainsString('Bouftou Royal', $this->raw(), 'ni l\'ancienne ni la nouvelle réponse');

        $first = (int) $this->db->fetchOne("SELECT answer_ref FROM taverne_puzzle WHERE game = 'DOFUSDLE' AND level = 'NORMAL' AND day = '2026-12-14'");
        $this->assertNotSame(1, $first, 'une nouvelle cible');
        $this->assertSame(V::MONSTER_BOSS, $this->db->fetchOne('SELECT type FROM dofus_monster WHERE id = ?', [$first]));
        $this->assertTrue((bool) $this->db->fetchOne("SELECT x2 FROM taverne_puzzle WHERE game = 'DOFUSDLE' AND level = 'NORMAL' AND day = '2026-12-14'"), 'le ×2 reste');
        $this->assertSame(0, $this->countSql("SELECT count(*) FROM taverne_play WHERE game = 'DOFUSDLE' AND difficulty = 'NORMAL'"), 'les parties de l\'ancienne énigme sont effacées');
        $this->assertSame($renown, $this->countSql('SELECT coalesce(sum(points), 0) FROM renown_entry WHERE user_id = ?', [$this->player->getId()]), 'la Renommée gagnée reste acquise');

        $again = $this->requestAs($this->player, 'GET', '/taverne/dofusdle/daily?level=NORMAL');
        $this->assertSame([false, null], [$again['started'], $again['status']], 'le joueur rejoue');
        $this->assertSame(1, $this->countSql("SELECT count(*) FROM taverne_puzzle WHERE game = 'EREBORDLE' AND answer_ref = ?", [$this->player->getCharacterId()]), 'les autres jeux ne bougent pas');

        $this->requestAs($meneur, 'POST', '/taverne/dofusdle/daily/reset', ['level' => 'NORMAL']);
        $second = (int) $this->db->fetchOne("SELECT answer_ref FROM taverne_puzzle WHERE game = 'DOFUSDLE' AND level = 'NORMAL' AND day = '2026-12-14'");
        $this->assertNotContains($second, [1, $first], 'jamais une cible déjà retirée ce jour-là');

        $this->requestAs($meneur, 'POST', '/taverne/fragment/daily/reset', ['level' => 'EXPERT']);
        $this->assertSame(400, $this->status(), 'un niveau que ce jeu n\'a pas');
    }

    public function testAFullDofusdleGameThroughTheApi(): void
    {
        $daily = $this->requestAs($this->player, 'GET', '/taverne/dofusdle/daily?level=NORMAL');
        $this->assertSame([null, false, 15, 3, [4, 8, 12], 50, null], [$daily['status'], $daily['started'], $daily['maxGuesses'], $daily['hintCount'], $daily['hintUnlocks'], $daily['maxScore'], $daily['answer']]);

        $this->assertNull($daily['board'], 'Dofusdle n\'a pas de plateau en image');
        $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/start', ['level' => 'NORMAL']);
        $this->assertSame(400, $this->status(), 'Dofusdle démarre au premier essai, pas à « Jouer »');
        $this->assertFalse($this->requestAs($this->player, 'GET', '/taverne/dofusdle/daily?level=NORMAL')['started']);

        $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/hint', ['level' => 'NORMAL']);
        $this->assertSame([409, 'hint_locked'], [$this->status(), json_decode($this->raw(), true)['error']]);

        $r = $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/guess', ['value' => 'Tofu Royal', 'level' => 'NORMAL']);
        $this->assertSame(200, $this->status());
        $this->assertSame(V::STATUS_PLAYING, $r['status']);
        $this->assertSame('Tofu Royal', $r['last']['guess']['name']);
        $this->assertSame('PARTIAL', $r['last']['feedback']['region']['state']);

        $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/guess', ['value' => 'Tofu Royal', 'level' => 'NORMAL']);
        $this->assertSame([400, 'Déjà proposé.'], [$this->status(), json_decode($this->raw(), true)['message']]);

        $miss = function (array $names): void {
            foreach ($names as $name) {
                $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/guess', ['value' => $name, 'level' => 'NORMAL']);
                $this->assertSame(200, $this->status(), $name);
            }
        };
        // Première lettre (4 essais ratés), zone exacte (8), silhouette (12).
        $miss(['Dragoeuf Ardoise', 'Wa Wabbit', 'Kardorim']);
        $h = $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/hint', ['level' => 'NORMAL']);
        $this->assertSame(['letter', 'B'], [$h['hints'][0]['kind'], $h['hints'][0]['value']]);
        $miss(['Boss d\'essai 1', 'Boss d\'essai 2', 'Boss d\'essai 3', 'Boss d\'essai 4']);
        $h = $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/hint', ['level' => 'NORMAL']);
        $this->assertSame('zone', $h['hints'][1]['kind']);
        $miss(['Boss d\'essai 5', 'Boss d\'essai 6', 'Boss d\'essai 7', 'Boss d\'essai 8']);
        $h = $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/hint', ['level' => 'NORMAL']);
        $this->assertSame('silhouette', $h['hints'][2]['kind']);
        $image = $h['hints'][2]['image'];
        $this->assertMatchesRegularExpression('#^/taverne/dofusdle/image/[A-Za-z0-9_\-.]+$#', $image);
        foreach (['Bouftou Royal', '99001', '/dofus/images/monsters'] as $secret) {
            $this->assertStringNotContainsString($secret, json_encode($h['hints']), 'ni nom ni fichier');
        }
        $this->assertStringNotContainsString('Bouftou Royal', $this->raw());

        $this->requestAs($this->player, 'GET', $image);
        $this->assertSame(200, $this->status());
        $this->assertSame('image/png', $this->client->getResponse()->headers->get('Content-Type'));
        $this->assertStringStartsWith("\x89PNG", $this->raw());
        $this->assertNull($this->client->getResponse()->headers->get('Content-Disposition'));

        $win = $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/guess', ['value' => 1, 'level' => 'NORMAL']);
        $this->assertSame([V::STATUS_WON, 10, 20], [$win['status'], $win['score'], $win['renown']], '13e essai : le plancher, 10 ; indices gratuits ; ×2');
        $this->assertSame('Bouftou Royal', $win['answer']['name'], 'la réponse, une fois la partie finie');

        $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/guess', ['value' => 'Bouftou', 'level' => 'NORMAL']);
        $this->assertSame(409, $this->status());

        // L'Expert est une autre partie, toujours ouverte.
        $expert = $this->requestAs($this->player, 'GET', '/taverne/dofusdle/daily?level=EXPERT');
        $this->assertSame([null, 75, [4, 8, 12]], [$expert['status'], $expert['maxScore'], $expert['hintUnlocks']]);
        $today = $this->requestAs($this->player, 'GET', '/taverne/today');
        $this->assertSame(20, $today['renownToday']);
        $this->assertSame([20, 100], [$today['games'][0]['puzzles'][0]['renown'], $today['games'][0]['puzzles'][0]['maxRenown']], 'Normal trouvé : 10 × 2 sur 100');
        $this->assertNull($today['games'][0]['puzzles'][1]['renown'], 'Expert pas joué');
        $this->assertSame('Siisko', $today['dayLadder']['podium'][0]['pseudo']);
    }

    public function testNormalRefusesMonstersOutsideItsPool(): void
    {
        foreach (['Bouftou', 'Bandit recherché'] as $outside) {
            $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/guess', ['value' => $outside, 'level' => 'NORMAL']);
            $this->assertSame(400, $this->status());
            $this->assertSame(['invalid', 'En Normal, seuls les boss de donjon sont en jeu.'], [json_decode($this->raw(), true)['error'], json_decode($this->raw(), true)['message']]);
        }
        $this->assertSame(0, $this->countSql('SELECT count(*) FROM taverne_play'));

        // Un avis de recherche est accepté en Expert (spec 10.1, § 2).
        $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/guess', ['value' => 'Bandit recherché', 'level' => 'EXPERT']);
        $this->assertSame(200, $this->status());
    }

    public function testImageTokensAreBoundToTheMemberThePlayAndTheHint(): void
    {
        $other = $this->member('Bardrum');
        $tokens = static::getContainer()->get(ImageToken::class);
        $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/guess', ['value' => 'Tofu Royal', 'level' => 'NORMAL']);
        $playId = (int) $this->db->fetchOne('SELECT id FROM taverne_play WHERE user_id = ?', [$this->player->getId()]);

        $this->requestAs($this->player, 'GET', '/taverne/dofusdle/image/' . $tokens->sign($this->player->getId(), $playId, 'silhouette'));
        $this->assertSame(404, $this->status(), 'pas d\'indice pris : pas de silhouette');

        // Les deux premiers indices (lettre, zone) ne donnent pas la silhouette ; le troisième, si.
        $this->db->executeStatement('UPDATE taverne_play SET hints_used = 2 WHERE id = ?', [$playId]);
        $token = $tokens->sign($this->player->getId(), $playId, 'silhouette');
        $this->requestAs($this->player, 'GET', '/taverne/dofusdle/image/' . $token);
        $this->assertSame(404, $this->status(), 'lettre et zone prises : toujours pas de silhouette');
        $this->db->executeStatement('UPDATE taverne_play SET hints_used = 3 WHERE id = ?', [$playId]);
        $this->requestAs($this->player, 'GET', '/taverne/dofusdle/image/' . $token);
        $this->assertSame(200, $this->status(), 'silhouette prise');

        $this->requestAs($other, 'GET', '/taverne/dofusdle/image/' . $token);
        $this->assertSame(404, $this->status(), 'le jeton d\'un autre membre');
        $this->requestAs($this->player, 'GET', '/taverne/dofusdle/image/' . substr($token, 0, -2) . 'xx');
        $this->assertSame(404, $this->status(), 'jeton modifié');

        $this->moveClockTo('2026-12-14 10:11:00');
        $this->requestAs($this->player, 'GET', '/taverne/dofusdle/image/' . $token);
        $this->assertSame(404, $this->status(), 'jeton expiré (10 minutes)');
    }

    public function testSearchIsLimitedToThePoolAndMembersShowClassArrivalAndRecruiter(): void
    {
        $normal = $this->requestAs($this->player, 'GET', '/taverne/search/monsters?q=bouf&level=NORMAL');
        $this->assertSame(['Bouftou Royal'], array_column($normal['items'], 'name'));
        $expert = $this->requestAs($this->player, 'GET', '/taverne/search/monsters?q=BOUF&level=EXPERT');
        $this->assertSame(['Bouftou', 'Bouftou Royal'], array_column($expert['items'], 'name'));

        $this->db->executeStatement("INSERT INTO dofus_breed (id, name, short_name, spell_ids, is_active, synced_at) VALUES (8, 'Iop', 'Iop', '[]', true, now())");
        $elodie = $this->member('Élodie', '2024-03-15');
        $members = $this->requestAs($this->player, 'GET', '/taverne/search/members?q=elo');
        // Classe, sexe, mois d'arrivée et recruteur (spec 10.1, § 3), et rien d'autre.
        $this->assertSame([[
            'id' => $elodie->getCharacterId(),
            'name' => 'Élodie',
            'breedId' => 8,
            'sex' => $members['items'][0]['sex'],
            'className' => 'Iop',
            'arrival' => 'mars 2024',
            'recruiter' => 'Fondateur',
        ]], $members['items']);
        $this->assertContains($members['items'][0]['sex'], [0, 1]);
    }

    public function testInactiveMembersAndUnknownGamesAreRefused(): void
    {
        // Un rôle de gestion : sans personnage, un simple compte est arrêté avant (MemberAccessListener).
        $nobody = $this->makeUser('sanspersonnage', ['ROLE_ADMIN']);
        $this->em->flush();
        $this->requestAs($nobody, 'GET', '/taverne/today');
        $this->assertSame([403, 'inactive'], [$this->status(), json_decode($this->raw(), true)['error']]);

        $this->requestAs($this->player, 'GET', '/taverne/sortdle/daily');
        $this->assertSame(404, $this->status(), 'les jeux de la 10b');
        $this->requestAs($this->player, 'GET', '/taverne/wordle/daily');
        $this->assertSame(404, $this->status());
    }

    public function testGuessesAreRateLimited(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/guess', ['value' => 'Inconnu', 'level' => 'NORMAL']);
        }
        $this->assertSame(400, $this->status());
        $this->requestAs($this->player, 'POST', '/taverne/dofusdle/daily/guess', ['value' => 'Inconnu', 'level' => 'NORMAL']);
        $this->assertSame(429, $this->status());
    }
}
