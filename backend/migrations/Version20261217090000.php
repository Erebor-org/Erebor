<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 12.1, § 6 bis (décision du 17 décembre 2026) : le cache-cache devient la course
 * d'orientation. Le code du type passe de CACHE à ORIENTATION (11 caractères : la colonne passe
 * de 10 à 16). Le journal (`guild_event`, événements `event.*`) garde le type dans son payload :
 * il suit. Les options du vote du prochain type sont des libellés libres, comme les titres : on
 * n'y touche pas.
 */
final class Version20261217090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Événements : le type CACHE devient ORIENTATION (course d\'orientation)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE community_event ALTER COLUMN type TYPE VARCHAR(16)');
        $this->addSql("UPDATE community_event SET type = 'ORIENTATION' WHERE type = 'CACHE'");
        $this->addSql("UPDATE guild_event SET payload = jsonb_set(payload, '{type}', '\"ORIENTATION\"') WHERE type LIKE 'event.%' AND payload->>'type' = 'CACHE'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE guild_event SET payload = jsonb_set(payload, '{type}', '\"CACHE\"') WHERE type LIKE 'event.%' AND payload->>'type' = 'ORIENTATION'");
        $this->addSql("UPDATE community_event SET type = 'CACHE' WHERE type = 'ORIENTATION'");
        $this->addSql('ALTER TABLE community_event ALTER COLUMN type TYPE VARCHAR(10)');
    }
}
