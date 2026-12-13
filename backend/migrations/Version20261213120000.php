<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 08, étape 6c : les liens de réinitialisation du mot de passe (mot de passe oublié, sans
 * e-mail). Idempotente.
 */
final class Version20261213120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'password_reset_ticket : liens de réinitialisation du mot de passe (24 h, usage unique).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS password_reset_ticket (token_hash VARCHAR(64) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id INT NOT NULL, created_by_id INT DEFAULT NULL, PRIMARY KEY (token_hash))');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_49D1E3BA76ED395 ON password_reset_ticket (user_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_49D1E3BB03A8386 ON password_reset_ticket (created_by_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_password_reset_ticket_expires_at ON password_reset_ticket (expires_at)');
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
              IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_49d1e3ba76ed395') THEN
                ALTER TABLE password_reset_ticket ADD CONSTRAINT FK_49D1E3BA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE;
              END IF;
              IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_49d1e3bb03a8386') THEN
                ALTER TABLE password_reset_ticket ADD CONSTRAINT FK_49D1E3BB03A8386 FOREIGN KEY (created_by_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE;
              END IF;
            END $$
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS password_reset_ticket');
    }
}
