<?php

namespace App\Tests\Events;

use App\Tests\DatabaseTestCase;
use Psr\Log\NullLogger;

/**
 * Lot 12, étape 1a : la migration de suppression des anciennes tables (spec 12, § 15). Les tables
 * sont recréées dans la base de test (dans la transaction du test), puis la migration est jouée deux
 * fois : la seconde ne fait rien.
 */
class LegacyTablesMigrationTest extends DatabaseTestCase
{
    private const TABLES = ['skin_votes', 'skin_submissions', 'event_participants', 'events'];

    public function testDropsTheFourTablesAndIsIdempotent(): void
    {
        $connection = $this->em->getConnection();
        $connection->executeStatement('CREATE TABLE events (id SERIAL PRIMARY KEY, title VARCHAR(255))');
        $connection->executeStatement('CREATE TABLE event_participants (id SERIAL PRIMARY KEY, event_id INT REFERENCES events (id))');
        $connection->executeStatement('CREATE TABLE skin_submissions (id SERIAL PRIMARY KEY, event_id INT REFERENCES events (id))');
        $connection->executeStatement('CREATE TABLE skin_votes (id SERIAL PRIMARY KEY, event_id INT REFERENCES events (id), submission_id INT REFERENCES skin_submissions (id))');
        $connection->executeStatement("INSERT INTO events (title) VALUES ('Test de skin')");
        $connection->executeStatement('INSERT INTO skin_submissions (event_id) SELECT id FROM events');

        $this->migrate();
        foreach (self::TABLES as $table) {
            $this->assertFalse($this->exists($table), $table . ' doit être supprimée');
        }

        $this->migrate(); // seconde exécution : aucune erreur
        foreach (self::TABLES as $table) {
            $this->assertFalse($this->exists($table));
        }
    }

    private function migrate(): void
    {
        require_once dirname(__DIR__, 2) . '/migrations/Version20261216150000.php';
        $connection = $this->em->getConnection();
        $migration = new \DoctrineMigrations\Version20261216150000($connection, new NullLogger());
        $migration->up($connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement());
        }
    }

    private function exists(string $table): bool
    {
        return (bool) $this->em->getConnection()->fetchOne('SELECT to_regclass(:t) IS NOT NULL', ['t' => 'public.' . $table]);
    }
}
