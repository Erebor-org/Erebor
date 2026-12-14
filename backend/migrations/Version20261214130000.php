<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Les référentiels du bestiaire, copiés de dofusdb par app:dofusdb:sync --only=bestiary (spec 10, § 3).
 * Le type d'un monstre (ARCHI, AVIS, BOSS, QUETE, MONSTRE) et sa visibilité sont calculés à la synchro.
 *
 * Idempotente (IF NOT EXISTS) : à appliquer seule avec doctrine:migrations:execute --up, jamais
 * avec doctrine:schema:update (des tables non mappées contiennent des données).
 */
final class Version20261214130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lot 10a, étape 2 : le bestiaire (sous-zones, familles, super-familles, monstres) pour Dofusdle.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS dofus_monster_super_race (id INT NOT NULL, name VARCHAR(150) NOT NULL, is_active BOOLEAN DEFAULT true NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS dofus_subarea (id INT NOT NULL, name VARCHAR(150) NOT NULL, area_id INT DEFAULT NULL, is_active BOOLEAN DEFAULT true NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_dofus_subarea_area ON dofus_subarea (area_id)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS dofus_monster_race (id INT NOT NULL, name VARCHAR(150) NOT NULL, super_race_id INT DEFAULT NULL, is_active BOOLEAN DEFAULT true NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS dofus_monster (id INT NOT NULL, name VARCHAR(150) NOT NULL, gfx_id INT DEFAULT NULL, race_id INT DEFAULT NULL, super_race_id INT DEFAULT NULL, level_min SMALLINT DEFAULT NULL, level_max SMALLINT DEFAULT NULL, type VARCHAR(8) NOT NULL, area_ids JSONB NOT NULL, subarea_ids JSONB NOT NULL, dungeon_id INT DEFAULT NULL, drops JSONB NOT NULL, is_visible BOOLEAN NOT NULL, is_active BOOLEAN DEFAULT true NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_dofus_monster_type ON dofus_monster (type, is_visible)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_dofus_monster_race ON dofus_monster (race_id)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS dofus_monster');
        $this->addSql('DROP TABLE IF EXISTS dofus_monster_race');
        $this->addSql('DROP TABLE IF EXISTS dofus_monster_super_race');
        $this->addSql('DROP TABLE IF EXISTS dofus_subarea');
    }
}
