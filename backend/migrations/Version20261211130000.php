<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 08, étape 2 : le compte gagne sa liaison Discord, et le mot de passe devient facultatif
 * (comptes créés par Discord). Aucune donnée n'est modifiée. Idempotente.
 */
final class Version20261211130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'user : colonnes discord_* (discord_id unique) et password nullable.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD COLUMN IF NOT EXISTS discord_id VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD COLUMN IF NOT EXISTS discord_username VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD COLUMN IF NOT EXISTS discord_global_name VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD COLUMN IF NOT EXISTS discord_avatar VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD COLUMN IF NOT EXISTS discord_linked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD COLUMN IF NOT EXISTS discord_in_guild BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD COLUMN IF NOT EXISTS discord_checked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS UNIQ_8D93D64943349DE ON "user" (discord_id)');
        $this->addSql('ALTER TABLE "user" ALTER COLUMN password DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // Le NOT NULL n'est remis que si aucun compte n'a été créé sans mot de passe.
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
              IF NOT EXISTS (SELECT 1 FROM "user" WHERE password IS NULL) THEN
                ALTER TABLE "user" ALTER COLUMN password SET NOT NULL;
              END IF;
            END $$
        SQL);
        $this->addSql('DROP INDEX IF EXISTS UNIQ_8D93D64943349DE');
        foreach (['discord_checked_at', 'discord_in_guild', 'discord_linked_at', 'discord_avatar', 'discord_global_name', 'discord_username', 'discord_id'] as $column) {
            $this->addSql(sprintf('ALTER TABLE "user" DROP COLUMN IF EXISTS %s', $column));
        }
    }
}
