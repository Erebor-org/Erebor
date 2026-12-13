<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 08 (profil et entraide), étape 1 : les référentiels Dofus 3 copiés depuis dofusdb par
 * `app:dofusdb:sync` (métiers, zones, donjons, succès des donjons). Les id sont ceux de dofusdb.
 * Tables vides à la création : seule la commande les remplit. Idempotente (IF NOT EXISTS).
 */
final class Version20261211120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Référentiels dofusdb : dofus_job, dofus_area, dofus_dungeon, dofus_achievement.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS dofus_job (id INT NOT NULL, name VARCHAR(100) NOT NULL, category VARCHAR(16) DEFAULT NULL, icon_id INT DEFAULT NULL, position SMALLINT NOT NULL, is_active BOOLEAN NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, craft_job_id INT DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_74412FBDD4AEEDFB ON dofus_job (craft_job_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_dofus_job_category ON dofus_job (category)');

        $this->addSql('CREATE TABLE IF NOT EXISTS dofus_area (id INT NOT NULL, name VARCHAR(150) NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');

        $this->addSql('CREATE TABLE IF NOT EXISTS dofus_dungeon (id INT NOT NULL, name VARCHAR(150) NOT NULL, slug VARCHAR(255) DEFAULT NULL, optimal_level SMALLINT DEFAULT NULL, min_level SMALLINT DEFAULT NULL, kind VARCHAR(16) NOT NULL, has_expedition BOOLEAN NOT NULL, boss_monster_id INT DEFAULT NULL, boss_name VARCHAR(150) DEFAULT NULL, boss_gfx_id INT DEFAULT NULL, is_active BOOLEAN NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, area_id INT DEFAULT NULL, base_dungeon_id INT DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_D447C90098DABB6F ON dofus_dungeon (base_dungeon_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_dofus_dungeon_kind_level ON dofus_dungeon (kind, optimal_level)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_dofus_dungeon_area ON dofus_dungeon (area_id)');

        $this->addSql('CREATE TABLE IF NOT EXISTS dofus_achievement (id INT NOT NULL, name VARCHAR(255) NOT NULL, short_name VARCHAR(255) NOT NULL, description TEXT DEFAULT NULL, challenge_id INT DEFAULT NULL, points SMALLINT NOT NULL, position SMALLINT NOT NULL, is_active BOOLEAN NOT NULL, synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, dungeon_id INT NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_dofus_achievement_dungeon ON dofus_achievement (dungeon_id)');

        foreach ([
            ['fk_74412fbdd4aeedfb', 'ALTER TABLE dofus_job ADD CONSTRAINT FK_74412FBDD4AEEDFB FOREIGN KEY (craft_job_id) REFERENCES dofus_job (id) ON DELETE SET NULL NOT DEFERRABLE'],
            ['fk_d447c900bd0f409c', 'ALTER TABLE dofus_dungeon ADD CONSTRAINT FK_D447C900BD0F409C FOREIGN KEY (area_id) REFERENCES dofus_area (id) ON DELETE SET NULL NOT DEFERRABLE'],
            ['fk_d447c90098dabb6f', 'ALTER TABLE dofus_dungeon ADD CONSTRAINT FK_D447C90098DABB6F FOREIGN KEY (base_dungeon_id) REFERENCES dofus_dungeon (id) ON DELETE SET NULL NOT DEFERRABLE'],
            ['fk_c4843cd2b606863', 'ALTER TABLE dofus_achievement ADD CONSTRAINT FK_C4843CD2B606863 FOREIGN KEY (dungeon_id) REFERENCES dofus_dungeon (id) NOT DEFERRABLE'],
        ] as [$name, $sql]) {
            $this->addSql(sprintf(<<<'SQL'
                DO $$
                BEGIN
                  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = '%s') THEN
                    %s;
                  END IF;
                END $$
            SQL, $name, $sql));
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS dofus_achievement');
        $this->addSql('DROP TABLE IF EXISTS dofus_dungeon');
        $this->addSql('DROP TABLE IF EXISTS dofus_area');
        $this->addSql('DROP TABLE IF EXISTS dofus_job');
    }
}
