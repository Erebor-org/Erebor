<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 12, étape 6h : les objets de la cagnotte choisis dans le sélecteur (objets du jeu avec
 * icône, ou lots libres, avec leur quantité). Le texte `pot_items` reste rempli. Idempotente.
 */
final class Version20261216170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Événements : community_event.pot_item_list';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE community_event ADD COLUMN IF NOT EXISTS pot_item_list JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE community_event DROP COLUMN IF EXISTS pot_item_list');
    }
}
