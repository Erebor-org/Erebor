<?php

namespace App\Tests\Events;

use App\Tests\DatabaseTestCase;
use Psr\Log\NullLogger;

/**
 * Lot 12.2, étape 1a : la migration de la course est idempotente. La base de test est créée depuis
 * les entités : la rejouer deux fois ne casse rien, et elle ajoute les CHECK qui n'existent qu'en
 * migration (un coureur est une équipe ou un membre, jamais les deux).
 */
class CourseMigrationTest extends DatabaseTestCase
{
    public function testReplayOnAnExistingSchemaIsHarmless(): void
    {
        $this->migrate();
        $this->migrate();

        $connection = $this->em->getConnection();
        foreach (['chk_community_event_course_runner_one', 'chk_community_event_checkpoint_method', 'chk_community_event_course_log_kind', 'chk_community_event_course_aids'] as $name) {
            $this->assertTrue((bool) $connection->fetchOne('SELECT 1 FROM pg_constraint WHERE conname = ?', [$name]), $name);
        }
        $eventId = $connection->fetchOne("INSERT INTO community_event (slug, type, status, title, counts_for_season, announce_discord, reminders, created_at, updated_at) VALUES ('course', 'ORIENTATION', 'DRAFT', 'Course', true, true, true, now(), now()) RETURNING id");
        $this->assertSame(10, (int) $connection->fetchOne('SELECT course_backup_after_min FROM community_event WHERE id = ?', [$eventId]));
        $this->assertTrue((bool) $connection->fetchOne('SELECT course_revealed FROM community_event WHERE id = ?', [$eventId]));

        $this->expectException(\Doctrine\DBAL\Exception\DriverException::class);
        $connection->executeStatement('INSERT INTO community_event_course_runner (event_id, start_offset) VALUES (?, 0)', [$eventId]);
    }

    private function migrate(): void
    {
        require_once dirname(__DIR__, 2) . '/migrations/Version20261217120000.php';
        $connection = $this->em->getConnection();
        $migration = new \DoctrineMigrations\Version20261217120000($connection, new NullLogger());
        $migration->up($connection->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement());
        }
    }
}
