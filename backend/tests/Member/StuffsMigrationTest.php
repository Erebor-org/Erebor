<?php

namespace App\Tests\Member;

use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Schema\Schema;
use Psr\Log\NullLogger;

/**
 * Lot 08.1, étape 1a : la reprise des liens Dofusbook du lot 08 (spec 08.1 § 1 et § 6). Chaque
 * lien non vide devient un stuff « Mon stuff » mis en avant, en position 0 ; aucun lien ne se
 * perd ; la rejouer ne double rien. La base de test vient des entités : l'ancienne colonne y est
 * encore (mappée en lecture seule jusqu'à sa suppression).
 */
class StuffsMigrationTest extends DatabaseTestCase
{
    public function testEveryLinkBecomesAFeaturedStuffAndReplayIsHarmless(): void
    {
        $rank = $this->makeRank('Néophyte', 1);
        $iop = $this->makeCharacter('Iop', $rank);
        $cra = $this->makeCharacter('Cra', $rank);
        $sram = $this->makeCharacter('Sram', $rank);
        $eni = $this->makeMule('Eni', $iop);
        $this->em->flush();

        $db = $this->em->getConnection();
        $insert = fn (?int $characterId, ?int $muleId, ?string $url) => (int) $db->fetchOne(
            "INSERT INTO played_character_profile (character_id, mule_id, level, elements, dofusbook_url, updated_at) VALUES (?, ?, 200, '[]', ?, '2026-12-11 10:00:00') RETURNING id",
            [$characterId, $muleId, $url]
        );
        $iopProfile = $insert($iop->getId(), null, ' https://www.dofusbook.net/fr/equipement/1 ');
        $eniProfile = $insert(null, $eni->getId(), 'https://www.dofusbook.net/fr/equipement/2');
        $insert($cra->getId(), null, '   ');
        $insert($sram->getId(), null, null);

        $migration = $this->migrate();
        $this->assertStringContainsString('2 lien(s) en base, 2 stuff(s)', implode("\n", $migration['output']));
        $this->migrate();

        $this->assertSame([
            ['profile_id' => $iopProfile, 'label' => 'Mon stuff', 'url' => 'https://www.dofusbook.net/fr/equipement/1', 'is_featured' => true, 'position' => 0, 'created_at' => '2026-12-11 10:00:00'],
            ['profile_id' => $eniProfile, 'label' => 'Mon stuff', 'url' => 'https://www.dofusbook.net/fr/equipement/2', 'is_featured' => true, 'position' => 0, 'created_at' => '2026-12-11 10:00:00'],
        ], $db->fetchAllAssociative('SELECT profile_id, label, url, is_featured, position, created_at FROM played_character_stuff ORDER BY profile_id'));
        $this->assertSame(0, (int) $db->fetchOne(\DoctrineMigrations\Version20261221100000::MISSING_SQL), 'aucun lien ne se perd');
        $this->assertSame(2, (int) $db->fetchOne("SELECT COUNT(*) FROM played_character_profile WHERE TRIM(dofusbook_url) <> ''"), 'la colonne reste en place');
        $this->assertTrue((bool) $db->fetchOne("SELECT 1 FROM pg_constraint WHERE conname = 'chk_member_link_site'"));
    }

    public function testASecondFeaturedStuffIsRefusedByTheDatabase(): void
    {
        $rank = $this->makeRank('Néophyte', 1);
        $iop = $this->makeCharacter('Iop', $rank);
        $this->em->flush();
        $this->migrate();

        $db = $this->em->getConnection();
        $profile = (int) $db->fetchOne("INSERT INTO played_character_profile (character_id, level, elements, updated_at) VALUES (?, 200, '[]', NOW()) RETURNING id", [$iop->getId()]);
        $add = fn (bool $featured, int $position) => $db->executeStatement(
            'INSERT INTO played_character_stuff (profile_id, label, url, is_featured, position, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
            [$profile, 'Stuff', 'https://d-bk.net/fr/d/' . $position, $featured, $position],
            [\Doctrine\DBAL\ParameterType::INTEGER, \Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ParameterType::BOOLEAN, \Doctrine\DBAL\ParameterType::INTEGER]
        );
        $add(true, 0);
        $add(false, 1);

        $this->expectException(\Doctrine\DBAL\Exception\UniqueConstraintViolationException::class);
        $add(true, 2);
    }

    /** @return array{output: list<string>} */
    private function migrate(): array
    {
        require_once dirname(__DIR__, 2) . '/migrations/Version20261221100000.php';
        $connection = $this->em->getConnection();
        $logger = new class extends NullLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->lines[] = (string) $message;
            }
        };
        $migration = new \DoctrineMigrations\Version20261221100000($connection, $logger);
        $schema = $connection->createSchemaManager()->introspectSchema();
        $migration->preUp($schema);
        $migration->up($schema);
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement());
        }
        $migration->postUp(new Schema());

        return ['output' => $logger->lines];
    }
}
