<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 2.5 (outils du registre) : qui a inscrit une entrée de la liste noire, et quand.
 * Validé par Damien le 9 décembre 2026. Colonnes nullables : les entrées existantes restent
 * sans auteur ni date (affichées « — »), et l'auteur repasse à NULL si son compte est supprimé.
 */
final class Version20261209120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Blacklist: created_by_id (user, ON DELETE SET NULL) and created_at, both nullable.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE blacklist ADD COLUMN IF NOT EXISTS created_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE blacklist ADD COLUMN IF NOT EXISTS created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
              IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_3b175385b03a8386') THEN
                ALTER TABLE blacklist ADD CONSTRAINT FK_3B175385B03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE;
              END IF;
            END $$
        SQL);
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_3B175385B03A8386 ON blacklist (created_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE blacklist DROP CONSTRAINT IF EXISTS FK_3B175385B03A8386');
        $this->addSql('DROP INDEX IF EXISTS IDX_3B175385B03A8386');
        $this->addSql('ALTER TABLE blacklist DROP COLUMN IF EXISTS created_at');
        $this->addSql('ALTER TABLE blacklist DROP COLUMN IF EXISTS created_by_id');
    }
}
