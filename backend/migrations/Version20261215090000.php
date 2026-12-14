<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 10b, étape 1 : ce que les autres jeux demandent au référentiel. Pour les sorts de classe,
 * le coût en PA, le niveau d'obtention et le rang dans la classe (au grade 1) et les éléments de
 * dommages (indices de Sortdle, sorts « Facile ») ; les types d'objets et leur nom (emplacements de
 * Panoplie). Rempli par app:dofusdb:sync (parties breeds et items).
 *
 * Idempotente (IF NOT EXISTS) : à appliquer seule avec doctrine:migrations:execute --up, jamais
 * avec doctrine:schema:update (des tables non mappées contiennent des données).
 */
final class Version20261215090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lot 10b, étape 1 : PA, niveau, rang et éléments des sorts ; types d\'objets.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE dofus_spell ADD COLUMN IF NOT EXISTS ap_cost SMALLINT DEFAULT NULL');
        $this->addSql('ALTER TABLE dofus_spell ADD COLUMN IF NOT EXISTS min_level SMALLINT DEFAULT NULL');
        $this->addSql('ALTER TABLE dofus_spell ADD COLUMN IF NOT EXISTS spell_order SMALLINT DEFAULT NULL');
        $this->addSql("ALTER TABLE dofus_spell ADD COLUMN IF NOT EXISTS elements JSONB DEFAULT '[]' NOT NULL");
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS dofus_item_type (id INT NOT NULL, name VARCHAR(100) NOT NULL, super_type_id INT DEFAULT NULL, is_active BOOLEAN DEFAULT true NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS dofus_item_type');
        $this->addSql('ALTER TABLE dofus_spell DROP COLUMN IF EXISTS elements');
        $this->addSql('ALTER TABLE dofus_spell DROP COLUMN IF EXISTS spell_order');
        $this->addSql('ALTER TABLE dofus_spell DROP COLUMN IF EXISTS min_level');
        $this->addSql('ALTER TABLE dofus_spell DROP COLUMN IF EXISTS ap_cost');
    }
}
