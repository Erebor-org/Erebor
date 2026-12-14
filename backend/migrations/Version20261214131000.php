<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Les autres référentiels de la Taverne, copiés de dofusdb (spec 10, § 3). Les objets, panoplies et
 * recettes servent aux jeux de la PR 10b ; ils sont posés et remplis dès la 10a.
 *
 * Idempotente (IF NOT EXISTS) : à appliquer seule avec doctrine:migrations:execute --up, jamais
 * avec doctrine:schema:update (des tables non mappées contiennent des données).
 */
final class Version20261214131000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lot 10a, étape 2 : classes, sorts, objets, panoplies, recettes et ornements du jeu.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS dofus_recipe (result_id INT NOT NULL, job_id INT DEFAULT NULL, ingredients JSONB NOT NULL, is_active BOOLEAN DEFAULT true NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (result_id))
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_dofus_recipe_job ON dofus_recipe (job_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS dofus_item (id INT NOT NULL, name VARCHAR(200) NOT NULL, icon_id INT DEFAULT NULL, type_id INT DEFAULT NULL, level SMALLINT DEFAULT NULL, set_id INT DEFAULT NULL, is_active BOOLEAN DEFAULT true NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_dofus_item_set ON dofus_item (set_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS dofus_item_set (id INT NOT NULL, name VARCHAR(200) NOT NULL, item_ids JSONB NOT NULL, level SMALLINT DEFAULT NULL, is_active BOOLEAN DEFAULT true NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS dofus_breed (id INT NOT NULL, name VARCHAR(80) NOT NULL, short_name VARCHAR(80) NOT NULL, spell_ids JSONB NOT NULL, is_active BOOLEAN DEFAULT true NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS dofus_spell (id INT NOT NULL, name VARCHAR(150) NOT NULL, icon_id INT DEFAULT NULL, breed_id INT DEFAULT NULL, description TEXT DEFAULT NULL, is_active BOOLEAN DEFAULT true NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_dofus_spell_breed ON dofus_spell (breed_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS dofus_ornament (id INT NOT NULL, asset_id INT NOT NULL, icon_id INT DEFAULT NULL, name VARCHAR(150) NOT NULL, is_active BOOLEAN DEFAULT true NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_dofus_ornament_asset ON dofus_ornament (asset_id)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS dofus_ornament');
        $this->addSql('DROP TABLE IF EXISTS dofus_recipe');
        $this->addSql('DROP TABLE IF EXISTS dofus_item_set');
        $this->addSql('DROP TABLE IF EXISTS dofus_item');
        $this->addSql('DROP TABLE IF EXISTS dofus_spell');
        $this->addSql('DROP TABLE IF EXISTS dofus_breed');
    }
}
