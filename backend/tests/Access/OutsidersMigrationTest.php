<?php

namespace App\Tests\Access;

use App\Entity\Characters;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\AbortMigration;
use Psr\Log\AbstractLogger;

/** Lot 16, § 2 : l'aller, le retour et la reprise de la migration, sans perdre une ligne. */
class OutsidersMigrationTest extends DatabaseTestCase
{
    /** @return list<string> les lignes écrites */
    private function play(string $direction): array
    {
        require_once dirname(__DIR__, 2) . '/migrations/Version20261224120000.php';
        $db = $this->em->getConnection();
        $logger = new class extends AbstractLogger {
            public array $lines = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->lines[] = (string) $message;
            }
        };
        $migration = new \DoctrineMigrations\Version20261224120000($db, $logger);
        $this->assertInstanceOf(AbstractMigration::class, $migration);
        if ($direction === 'up') {
            $migration->preUp(new Schema());
        }
        $migration->$direction(new Schema());
        foreach ($migration->getSql() as $query) {
            $db->executeStatement($query->getStatement());
        }
        if ($direction === 'up') {
            $migration->postUp(new Schema());
        }

        return $logger->lines;
    }

    private function kind(string $name): ?string
    {
        return $this->em->getConnection()->fetchOne('SELECT relkind FROM pg_class WHERE relname = ? AND relnamespace = current_schema()::regnamespace', [$name]) ?: null;
    }

    public function testFromTheOldSchemaAndTwice(): void
    {
        $rank = $this->makeRank('Néophyte', 0);
        $main = $this->makeCharacter('Actif', $rank);
        $this->makeCharacter('Parti', $this->makeRank('Gardien', 122), '-300 days', $main)->setIsArchived(true);
        $this->makeMule('Mule', $main);
        $this->em->flush();
        $db = $this->em->getConnection();
        $rows = 'SELECT id, pseudo, ankama_pseudo, class, is_archived, archived_at, recruited_at, rank_id, recruiter_id FROM characters ORDER BY id';
        $before = $db->fetchAllAssociative($rows);

        $this->play('down');
        $this->assertSame(['r', null], [$this->kind('characters'), $this->kind('all_characters')], 'l\'ancien schéma');
        $this->assertSame($before, $db->fetchAllAssociative($rows));

        foreach (['première fois', 'rejouée'] as $pass) {
            $output = implode("\n", $this->play('up'));
            $this->assertStringContainsString('Après : 1 membre(s) actif(s), 1 archivé(s), 1 mule(s)', $output, $pass);
            $this->assertSame(['v', 'r'], [$this->kind('characters'), $this->kind('all_characters')], $pass);
            $this->assertSame($before, $db->fetchAllAssociative($rows), $pass);
        }
        $this->assertSame(['GUILDE|TYLEZIA'], $db->fetchFirstColumn("SELECT DISTINCT circle || '|' || server FROM all_characters"));
        // L'ancien code, encore en ligne pendant le déploiement, écrit dans la vue.
        $db->executeStatement("INSERT INTO characters (pseudo, ankama_pseudo, class, is_archived, recruited_at, rank_id) VALUES ('Nouveau', 'n#1', 'iop', false, now(), ?)", [$rank->getId()]);
        $this->assertSame('GUILDE', $db->fetchOne("SELECT circle FROM all_characters WHERE pseudo = 'Nouveau'"));
    }

    public function testNoWayBackWithOutsiders(): void
    {
        $this->em->persist(Characters::outsider('Dehors', 'iop'));
        $this->em->flush();
        $this->expectException(AbortMigration::class);
        $this->play('down');
    }
}
