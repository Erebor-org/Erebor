<?php

namespace App\Dofusdb;

use Doctrine\DBAL\Connection;

/**
 * Écrit un référentiel en lot (spec 10, § 3) : un INSERT … ON CONFLICT par paquet de lignes,
 * qui ne touche une ligne existante que si une valeur change (`synced_at` ne bouge pas sinon),
 * puis désactive (`is_active = false`) ce qui a disparu de dofusdb, sans jamais rien supprimer.
 *
 * Utilisé pour les gros référentiels de la Taverne (5 000 monstres, 20 000 objets) : un upsert
 * par entité Doctrine y serait trop lent. Les colonnes sont typées pour les conversions.
 */
final class ReferentialUpsert
{
    private const CHUNK = 500;

    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @param string                       $table
     * @param string                       $key      la colonne de l'id dofusdb
     * @param array<string, string>        $columns  colonne => int, text, jsonb ou boolean (sans la clé, sans is_active ni synced_at)
     * @param array<int, array<string, mixed>> $rows par id : colonne => valeur (tableau pour jsonb)
     * @param bool                         $active   la table a une colonne is_active (désactivation des absents)
     */
    public function run(SyncReport $report, string $table, string $key, array $columns, array $rows, \DateTimeImmutable $now, bool $active = true): void
    {
        $names = array_keys($columns);
        $created = 0;
        $updated = 0;
        foreach (array_chunk($rows, self::CHUNK, true) as $chunk) {
            $values = [];
            $params = [];
            foreach ($chunk as $id => $row) {
                $cells = ['CAST(? AS int)'];
                $params[] = (string) $id;
                foreach ($columns as $column => $type) {
                    $cells[] = sprintf('CAST(? AS %s)', $type);
                    $params[] = self::param($row[$column] ?? null, $type);
                }
                $cells[] = 'CAST(? AS timestamp)';
                $params[] = $now->format('Y-m-d H:i:s');
                $values[] = '(' . implode(', ', $cells) . ')';
            }
            $insertColumns = array_merge([$key], $names, ['synced_at']);
            $set = array_map(fn ($c) => sprintf('%s = EXCLUDED.%s', $c, $c), array_merge($names, ['synced_at']));
            $current = array_map(fn ($c) => 't.' . $c, $names);
            $wanted = array_map(fn ($c) => 'EXCLUDED.' . $c, $names);
            if ($active) {
                $set[] = 'is_active = true';
                $current[] = 't.is_active';
                $wanted[] = 'true';
            }
            $sql = sprintf(
                'INSERT INTO %1$s AS t (%2$s) VALUES %3$s ON CONFLICT (%4$s) DO UPDATE SET %5$s WHERE (%6$s) IS DISTINCT FROM (%7$s) RETURNING (xmax = 0) AS created',
                $table, implode(', ', $insertColumns), implode(', ', $values), $key,
                implode(', ', $set), implode(', ', $current), implode(', ', $wanted),
            );
            foreach ($this->db->fetchFirstColumn($sql, $params) as $isNew) {
                $isNew === true || $isNew === 't' || $isNew === 1 ? $created++ : $updated++;
            }
        }
        $report->count($table, SyncReport::CREATED, $created);
        $report->count($table, SyncReport::UPDATED, $updated);
        $report->count($table, SyncReport::UNCHANGED, count($rows) - $created - $updated);

        if ($active) {
            $gone = $this->db->executeStatement(
                sprintf('UPDATE %s SET is_active = false, synced_at = CAST(? AS timestamp) WHERE is_active AND NOT (%s = ANY (CAST(? AS int[])))', $table, $key),
                [$now->format('Y-m-d H:i:s'), '{' . implode(',', array_map('intval', array_keys($rows))) . '}'],
            );
            $report->count($table, SyncReport::DEACTIVATED, (int) $gone);
        }
    }

    private static function param(mixed $value, string $type): ?string
    {
        return match (true) {
            $value === null => null,
            $type === 'jsonb' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $type === 'boolean' => $value ? 'true' : 'false',
            default => (string) $value,
        };
    }
}
