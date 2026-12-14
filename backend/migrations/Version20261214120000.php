<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 10a, étape 1 : le sexe du personnage (et des mules), pour les portraits et les poses du
 * jeu (homme ou femme). Nul tant que le membre n'a pas choisi : le site tire alors un portrait
 * stable à partir de l'id. 0 homme, 1 femme (comme le jeu). Idempotente.
 */
final class Version20261214120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'characters.sex et mules.sex (0 homme, 1 femme, nul = non choisi).';
    }

    public function up(Schema $schema): void
    {
        foreach (['characters', 'mules'] as $table) {
            $this->addSql(sprintf('ALTER TABLE %s ADD COLUMN IF NOT EXISTS sex SMALLINT DEFAULT NULL', $table));
            $this->addSql(sprintf(<<<'SQL'
                DO $$
                BEGIN
                  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_%1$s_sex') THEN
                    ALTER TABLE %1$s ADD CONSTRAINT chk_%1$s_sex CHECK (sex IS NULL OR sex IN (0, 1));
                  END IF;
                END $$
            SQL, $table));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['characters', 'mules'] as $table) {
            $this->addSql(sprintf('ALTER TABLE %1$s DROP CONSTRAINT IF EXISTS chk_%1$s_sex', $table));
            $this->addSql(sprintf('ALTER TABLE %s DROP COLUMN IF EXISTS sex', $table));
        }
    }
}
