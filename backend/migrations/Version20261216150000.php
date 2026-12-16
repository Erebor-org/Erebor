<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lot 12, étape 1a : suppression des 4 anciennes tables des événements (spec 12, § 4), venues de
 * branches abandonnées et lues par aucun code. Décision de Damien (16 décembre 2026).
 *
 * Contrôle du 16 décembre : en base de dev, events 2 lignes, event_participants 2,
 * skin_submissions 2, skin_votes 1 (des tests de skin du 30 août 2026) ; en production, aucune des
 * 4 tables n'existe. Le nombre de lignes de chaque table présente est écrit dans le journal de la
 * migration avant la suppression.
 *
 * Idempotente (DROP TABLE IF EXISTS) : une seconde exécution ne fait rien. Pas de retour arrière.
 */
final class Version20261216150000 extends AbstractMigration
{
    /** Dans l'ordre des clés étrangères : les votes, les skins, les participants, puis les événements. */
    private const TABLES = ['skin_votes', 'skin_submissions', 'event_participants', 'events'];

    public function getDescription(): string
    {
        return 'Lot 12 : suppression des anciennes tables events, event_participants, skin_submissions, skin_votes.';
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $exists = (bool) $this->connection->fetchOne('SELECT to_regclass(:t) IS NOT NULL', ['t' => 'public.' . $table]);
            $this->write(sprintf(
                '    %s : %s',
                $table,
                $exists ? $this->connection->fetchOne(sprintf('SELECT count(*) FROM %s', $table)) . ' ligne(s), supprimée' : 'absente',
            ));
        }
        foreach (self::TABLES as $table) {
            $this->addSql(sprintf('DROP TABLE IF EXISTS %s', $table));
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Les anciennes tables des événements ne sont pas recréées (lot 12).');
    }
}
