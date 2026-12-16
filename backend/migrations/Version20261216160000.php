<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 12, étape 3 : le marqueur des résultats annoncés sur Discord, pour qu'une nouvelle
 * publication (après « Rouvrir les résultats ») dise « résultats corrigés ». Idempotente.
 */
final class Version20261216160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Événements : community_event.results_announced_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE community_event ADD COLUMN IF NOT EXISTS results_announced_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE community_event DROP COLUMN IF EXISTS results_announced_at');
    }
}
