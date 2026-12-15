<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 10.1, étape 7 : les champions du mois (spec 10.1, § 11). Une ligne par saison close et par
 * rang de l'Ascension (1 à 3), avec la Renommée du mois figée. Remplie par SeasonService::close()
 * le 1er du mois ; les saisons déjà closes sont reprises des récompenses Gargandyas (GARG_1..3)
 * et de la Renommée des jeux de leur saison.
 *
 * Idempotente (IF NOT EXISTS, ON CONFLICT DO NOTHING) : à appliquer avec
 * doctrine:migrations:migrate, jamais avec doctrine:schema:update.
 */
final class Version20261215180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lot 10.1 : les champions du mois (season_champion), repris des Gargandyas déjà donnés.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS season_champion (season VARCHAR(7) NOT NULL, rank SMALLINT NOT NULL, renown INT NOT NULL, closed_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, user_id INT DEFAULT NULL, character_id INT DEFAULT NULL, PRIMARY KEY (season, rank))
            SQL);
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_season_champion_user ON season_champion (user_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_SEASON_CHAMPION_CHARACTER ON season_champion (character_id)');
        $this->addSql(<<<'SQL'
            DO $$ BEGIN IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_season_champion_user') THEN ALTER TABLE season_champion ADD CONSTRAINT FK_SEASON_CHAMPION_USER FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE; END IF; END $$
            SQL);
        $this->addSql(<<<'SQL'
            DO $$ BEGIN IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_season_champion_character') THEN ALTER TABLE season_champion ADD CONSTRAINT FK_SEASON_CHAMPION_CHARACTER FOREIGN KEY (character_id) REFERENCES characters (id) ON DELETE SET NULL NOT DEFERRABLE; END IF; END $$
            SQL);
        // Les saisons déjà closes : une ligne par Gargandyas donné, la Renommée des jeux de sa saison.
        $this->addSql(<<<'SQL'
            INSERT INTO season_champion (season, rank, user_id, character_id, renown, closed_at)
            SELECT mr.season, CAST(substr(mr.reward_code, 6, 1) AS SMALLINT), mr.user_id, u.character_id,
                   coalesce((SELECT sum(e.points) FROM renown_entry e WHERE e.user_id = mr.user_id AND e.ladder = 'JEUX' AND e.season = mr.season), 0),
                   mr.obtained_at
            FROM member_reward mr JOIN "user" u ON u.id = mr.user_id
            WHERE mr.reward_code IN ('GARG_1', 'GARG_2', 'GARG_3') AND mr.season <> ''
            ON CONFLICT (season, rank) DO NOTHING
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS season_champion');
    }
}
