<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Membres fantômes v2 : repart d'une base propre en supprimant les données de la v1.
 *
 * Ne touche qu'aux tables fantômes, et seulement aux données v1 :
 *  - les votes sans motif (le motif n'existe que depuis la v2, qui en exige un) ;
 *  - puis les manches restées vides (plus aucun vote ni message), dont la manche ouverte
 *    d'office par la v1 avec son seuil fixe de 4.
 * La première manche v2 s'ouvre toute seule à la première visite de /fantomes.
 *
 * Exécutée une seule fois (doctrine:migrations:migrate la note comme faite), et rejouable sans
 * effet : un vote v2 a toujours un motif, une manche v2 utilisée n'est jamais vide.
 */
final class Version20261203120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ghost votes v2: delete the v1 ghost data (votes without a reason, then empty rounds).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("DELETE FROM ghost_vote WHERE reason = ''");
        $this->addSql(<<<'SQL'
            DELETE FROM ghost_round r
            WHERE NOT EXISTS (SELECT 1 FROM ghost_vote v WHERE v.round_id = r.id)
              AND NOT EXISTS (SELECT 1 FROM ghost_comment c WHERE c.round_id = r.id)
        SQL);
    }

    public function down(Schema $schema): void
    {
        // Données supprimées : rien à restaurer.
    }
}
