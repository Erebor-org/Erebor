<?php

namespace App\Registre;

use Doctrine\DBAL\Connection;

/**
 * Qui porte déjà un pseudo ? Personnages et mules confondus, actifs ou archivés.
 *
 * Comparaison sans casse ni espaces autour (LOWER(TRIM)), comme la liste noire. Sert au
 * contrôle en direct du registre (GET /characters/lookup) et au refus des doublons (409) à la
 * création et au renommage d'un personnage ou d'une mule (décision du 8 décembre 2026).
 *
 * Lot 16 : lit aussi les amis et les voyageurs de Tylezia (`all_characters`), car un pseudo n'existe
 * qu'une fois par serveur. Un extérieur archivé, ou d'un autre serveur, ne bloque personne.
 *
 * Un personnage l'emporte sur une mule, un actif sur un archivé : c'est ce qu'on montre en
 * premier dans le registre (« déjà dans le registre », puis « ancien membre, le réintégrer »).
 */
final class PseudoRegistry
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param array{character?: int|null, mule?: int|null} $except ligne à ignorer (renommage de soi-même)
     * @return array{status: 'active'|'archived', kind: 'character'|'mule', circle: 'GUILDE'|'EXTERIEUR', id: int, pseudo: string,
     *   rank: ?string, mainId: ?int, mainPseudo: ?string}|null
     */
    public function find(string $pseudo, array $except = []): ?array
    {
        $pseudo = trim($pseudo);
        if ($pseudo === '') {
            return null;
        }

        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT * FROM (
              SELECT 'character' AS kind, c.circle, c.id, c.pseudo, c.is_archived, r.name AS rank,
                     NULL::int AS main_id, NULL::varchar AS main_pseudo
              FROM all_characters c
              LEFT JOIN ranks r ON r.id = c.rank_id
              WHERE LOWER(TRIM(c.pseudo)) = LOWER(:pseudo) AND c.id <> :exceptCharacter
                AND (c.circle = 'GUILDE' OR (c.server = 'TYLEZIA' AND NOT c.is_archived))

              UNION ALL

              SELECT 'mule', main.circle, m.id, m.pseudo, (m.is_archived OR main.is_archived), r.name,
                     main.id, main.pseudo
              FROM mules m
              JOIN all_characters main ON main.id = m.main_character_id
              LEFT JOIN ranks r ON r.id = main.rank_id
              WHERE LOWER(TRIM(m.pseudo)) = LOWER(:pseudo) AND m.id <> :exceptMule
            ) found
            ORDER BY CASE circle WHEN 'GUILDE' THEN 0 ELSE 1 END, is_archived, CASE kind WHEN 'character' THEN 0 ELSE 1 END, id
            LIMIT 1
        SQL, [
            'pseudo' => $pseudo,
            'exceptCharacter' => $except['character'] ?? 0,
            'exceptMule' => $except['mule'] ?? 0,
        ]);

        if (!$row) {
            return null;
        }

        return [
            'status' => $row['is_archived'] ? 'archived' : 'active',
            'kind' => $row['kind'],
            'circle' => $row['circle'],
            'id' => (int) $row['id'],
            'pseudo' => $row['pseudo'],
            'rank' => $row['rank'],
            'mainId' => $row['main_id'] !== null ? (int) $row['main_id'] : null,
            'mainPseudo' => $row['main_pseudo'],
        ];
    }

    /** Corps de la réponse 409 : message lisible et porteur du pseudo, pour le registre. */
    public static function conflict(array $found): array
    {
        $who = match (true) {
            $found['kind'] === 'mule' => sprintf('la mule de %s', $found['mainPseudo']),
            $found['circle'] !== 'GUILDE' => 'un compte du site qui n\'est pas dans la guilde',
            $found['status'] === 'archived' => 'un ancien membre archivé',
            default => 'un membre du registre',
        };

        return [
            'error' => sprintf('Le pseudo « %s » est déjà pris par %s.', $found['pseudo'], $who),
            'conflict' => $found,
        ];
    }
}
