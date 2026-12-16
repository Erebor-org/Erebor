<?php

namespace App\Events;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Les personnages affichés par les événements, chargés en lot (jamais une requête par membre) :
 * pseudo, classe, sexe et rang. Une inscription et un résultat gardent le personnage du moment ;
 * un compte supprimé devient « Ancien membre ». Ni l'ID ni le pseudo Discord ne sortent.
 */
final class EventPeople
{
    public const FORMER = 'Ancien membre';

    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @param int[] $characterIds
     * @return array<int, array{characterId: int, pseudo: string, class: ?string, sex: int, rank: ?string, archived: bool}>
     */
    public function characters(array $characterIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $characterIds))));
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAllAssociative(<<<'SQL'
            SELECT c.id, c.pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END) AS sex, c.is_archived, r.name AS rank
            FROM characters c LEFT JOIN ranks r ON r.id = c.rank_id WHERE c.id IN (:ids)
        SQL, ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]) as $row) {
            $out[(int) $row['id']] = [
                'characterId' => (int) $row['id'],
                'pseudo' => $row['pseudo'],
                'class' => $row['class'],
                'sex' => (int) $row['sex'],
                'rank' => $row['rank'],
                'archived' => (bool) $row['is_archived'],
            ];
        }

        return $out;
    }

    /**
     * Le principal actuel des comptes.
     *
     * @param int[] $userIds
     * @return array<int, array{characterId: int, pseudo: string, class: ?string, sex: int, rank: ?string, archived: bool}> par compte
     */
    public function mains(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if ($ids === []) {
            return [];
        }
        $map = [];
        foreach ($this->db->fetchAllAssociative('SELECT id, character_id FROM "user" WHERE id IN (:ids) AND character_id IS NOT NULL', ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]) as $row) {
            $map[(int) $row['id']] = (int) $row['character_id'];
        }
        $characters = $this->characters(array_values($map));
        $out = [];
        foreach ($map as $userId => $characterId) {
            if (isset($characters[$characterId])) {
                $out[$userId] = $characters[$characterId];
            }
        }

        return $out;
    }

    /** Une personne : le personnage gardé, sinon le principal actuel, sinon « Ancien membre ». */
    public static function person(?int $userId, ?array $character): array
    {
        return [
            'userId' => $userId,
            'characterId' => $character['characterId'] ?? null,
            'pseudo' => $character['pseudo'] ?? self::FORMER,
            'class' => $character['class'] ?? null,
            'sex' => $character['sex'] ?? null,
            'rank' => $character['rank'] ?? null,
        ];
    }
}
