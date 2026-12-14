<?php

namespace App\Taverne;

use Doctrine\DBAL\Connection;

/**
 * Les membres de la Taverne : un compte dont le personnage principal n'est pas archivé (même
 * règle que l'entraide, décision du 13 décembre 2026). Les récompenses, la rareté réelle et la
 * progression ne comptent qu'eux.
 */
final class TaverneMembers
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return int[] */
    public function activeUserIds(): array
    {
        return array_map('intval', $this->db->fetchFirstColumn(<<<'SQL'
            SELECT u.id FROM "user" u JOIN characters c ON c.id = u.character_id
            WHERE c.is_archived = false ORDER BY u.id
            SQL));
    }

    public function isActive(int $userId): bool
    {
        return (bool) $this->db->fetchOne(
            'SELECT 1 FROM "user" u JOIN characters c ON c.id = u.character_id WHERE u.id = ? AND c.is_archived = false',
            [$userId],
        );
    }
}
