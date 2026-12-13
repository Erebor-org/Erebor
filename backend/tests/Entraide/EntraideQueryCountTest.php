<?php

namespace App\Tests\Entraide;

use App\Entity\User;
use Symfony\Bridge\Doctrine\DataCollector\DoctrineDataCollector;

/**
 * Spec 09, § 7 : aucune vue ne fait de requête par membre ni par demande. Même nombre de
 * requêtes SQL avec 2 ou 6 demandes (tableau) et avec 2 ou 6 membres (annuaire).
 */
class EntraideQueryCountTest extends EntraideApiTestCase
{
    public function testBoardAndDirectoryDoNotGrowWithTheData(): void
    {
        $viewer = $this->member('Siisko');
        $authors = [];
        foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $pseudo) {
            $authors[] = $this->member('Membre' . $pseudo);
        }
        $this->dungeonStatus($viewer, self::VORTEX, 'CARRY');
        $this->dungeonRequest($authors[0], ['achievementIds' => [self::SUCCES_VORTEX], 'tags' => ['SUCCES']]);
        $this->dungeonRequest($authors[1]);
        foreach (array_slice($authors, 0, 2) as $a) {
            $this->dungeonStatus($a, self::VORTEX, 'CHERCHE');
        }
        $this->requestAs($viewer, 'GET', '/help-requests'); // le premier profil compte aussi les requêtes de préparation du test
        $small = [$this->queries($viewer, '/help-requests'), $this->queries($viewer, '/directory/dungeons/' . self::VORTEX), $this->queries($viewer, '/directory/can-help')];

        foreach (array_slice($authors, 2) as $a) {
            $this->em->getConnection()->insert('help_request', [
                'author_id' => $a->getId(), 'author_character_id' => $a->getCharacterId(), 'type' => 'DONJON', 'dungeon_id' => self::VORTEX,
                'slots' => 3, 'min_level' => 0, 'acceptance' => 'AUTO', 'voice' => 'false', 'when_mode' => 'ASAP', 'status' => 'OUVERTE',
                'expires_at' => '2026-12-21 10:00:00+00', 'created_at' => '2026-12-14 10:00:00+00', 'updated_at' => '2026-12-14 10:00:00+00',
            ]);
            $this->dungeonStatus($a, self::VORTEX, 'CHERCHE');
        }
        $large = [$this->queries($viewer, '/help-requests'), $this->queries($viewer, '/directory/dungeons/' . self::VORTEX), $this->queries($viewer, '/directory/can-help')];

        $this->assertSame($small, $large, 'Tableau, annuaire, Je peux aider : nombre de requêtes SQL.');
    }

    private function queries(User $viewer, string $uri): int
    {
        $this->client->enableProfiler();
        $this->requestAs($viewer, 'GET', $uri);
        $this->assertStatus(200);
        /** @var DoctrineDataCollector $collector */
        $collector = $this->client->getProfile()->getCollector('db');

        return $collector->getQueryCount();
    }
}
