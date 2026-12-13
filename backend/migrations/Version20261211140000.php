<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 08, étape 3 : les jetons courts du flux Discord (state, codes d'échange, tickets), en
 * table plutôt qu'en cache (un dossier de cache par pod). Idempotente.
 */
final class Version20261211140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'discord_auth_ticket : state OAuth, codes d\'échange et tickets Discord.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS discord_auth_ticket (token_hash VARCHAR(64) NOT NULL, kind VARCHAR(16) NOT NULL, payload JSONB NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id INT DEFAULT NULL, PRIMARY KEY (token_hash))');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_21151D00A76ED395 ON discord_auth_ticket (user_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_discord_auth_ticket_expires_at ON discord_auth_ticket (expires_at)');
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
              IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_21151d00a76ed395') THEN
                ALTER TABLE discord_auth_ticket ADD CONSTRAINT FK_21151D00A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE;
              END IF;
            END $$
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS discord_auth_ticket');
    }
}
