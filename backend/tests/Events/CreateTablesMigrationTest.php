<?php

namespace App\Tests\Events;

use App\Tests\DatabaseTestCase;
use Psr\Log\NullLogger;

/**
 * Lot 12, étape 1b : la migration de création est idempotente. La base de test est déjà créée
 * depuis les entités : la rejouer ne doit rien casser (IF NOT EXISTS, contraintes vérifiées), et
 * elle ajoute les CHECK qui n'existent qu'en migration.
 */
class CreateTablesMigrationTest extends DatabaseTestCase
{
    public function testReplayOnAnExistingSchemaIsHarmless(): void
    {
        $this->migrate();
        $this->migrate();

        $connection = $this->em->getConnection();
        $this->assertTrue((bool) $connection->fetchOne("SELECT 1 FROM pg_constraint WHERE conname = 'chk_community_event_status'"));
        $this->expectException(\Doctrine\DBAL\Exception\DriverException::class);
        $connection->executeStatement("INSERT INTO community_event (slug, type, status, title, counts_for_season, announce_discord, reminders, created_at, updated_at) VALUES ('x', 'QUIZ', 'NIMPORTE', 'x', true, true, true, now(), now())");
    }

    private function migrate(): void
    {
        require_once dirname(__DIR__, 2) . '/migrations/Version20261216151000.php';
        $connection = $this->em->getConnection();
        $migration = new \DoctrineMigrations\Version20261216151000($connection, new NullLogger());
        $migration->up($connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement());
        }
    }
}
