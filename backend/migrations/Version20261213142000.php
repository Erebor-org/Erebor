<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 09, étape 1 : le réglage du rappel des sorties d'entraide en message privé Discord
 * (spec 09, § 6). Actif par défaut, 30 minutes avant l'heure (15, 30 ou 60). Idempotente.
 */
final class Version20261213142000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'member_profile : dm_reminders et dm_reminder_minutes (rappel en message privé).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE member_profile ADD COLUMN IF NOT EXISTS dm_reminders BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE member_profile ADD COLUMN IF NOT EXISTS dm_reminder_minutes SMALLINT DEFAULT 30 NOT NULL');
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
              IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_member_profile_dm_reminder_minutes') THEN
                ALTER TABLE member_profile ADD CONSTRAINT chk_member_profile_dm_reminder_minutes CHECK (dm_reminder_minutes IN (15, 30, 60));
              END IF;
            END $$
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE member_profile DROP CONSTRAINT IF EXISTS chk_member_profile_dm_reminder_minutes');
        $this->addSql('ALTER TABLE member_profile DROP COLUMN IF EXISTS dm_reminder_minutes');
        $this->addSql('ALTER TABLE member_profile DROP COLUMN IF EXISTS dm_reminders');
    }
}
