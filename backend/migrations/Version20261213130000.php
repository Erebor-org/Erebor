<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 08, étape 7 : la date de création des comptes. Vide pour les comptes existants (ils
 * n'annoncent pas « Profil complété » dans le salon recrutement). Idempotente.
 */
final class Version20261213130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'user.created_at : date de création du compte (vide pour les comptes existants).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD COLUMN IF NOT EXISTS created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" DROP COLUMN IF EXISTS created_at');
    }
}
