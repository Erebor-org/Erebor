<?php

namespace App\Entraide;

use App\Member\HelpVocabulary;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Les membres vus par l'entraide, toujours chargés en lot (une requête par table, jamais une par
 * membre : spec 09 § 7, « pas de N+1 »).
 *
 * Un membre « actif » a un compte dont le personnage principal n'est pas archivé (décision du
 * 13 décembre 2026). Les fiches ne contiennent ni l'ID ni le pseudo Discord (spec § 4).
 */
final class EntraideMembers
{
    private const DAY_SHORT = ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'];
    private const SLOT_PHRASE = ['MATIN' => 'le matin', 'APRES_MIDI' => 'l\'après-midi', 'SOIR' => 'le soir', 'NUIT' => 'la nuit'];

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return int[] les comptes actifs */
    public function activeUserIds(): array
    {
        return array_map('intval', $this->db->fetchFirstColumn(<<<'SQL'
            SELECT u.id FROM "user" u JOIN characters c ON c.id = u.character_id
            WHERE c.is_archived = false ORDER BY u.id
        SQL));
    }

    /**
     * La fiche courte des membres : pseudo, classe et niveau du principal, rang, disponibilités
     * et leur résumé (« Souvent là le soir : lun. mar. jeu. »).
     *
     * @param int[] $userIds
     * @return array<int, array> par id de compte (les comptes sans principal sont absents)
     */
    public function cards(array $userIds): array
    {
        $userIds = $this->ids($userIds);
        if ($userIds === []) {
            return [];
        }
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT u.id AS user_id, c.id AS character_id, c.pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END) AS sex, c.is_archived, p.level,
                   r.id AS rank_id, r.name AS rank_name, r.required_days, r.lead
            FROM "user" u
            JOIN characters c ON c.id = u.character_id
            JOIN ranks r ON r.id = c.rank_id
            LEFT JOIN played_character_profile p ON p.character_id = c.id
            WHERE u.id IN (:ids)
        SQL, ['ids' => $userIds], ['ids' => ArrayParameterType::INTEGER]);

        $availability = $this->availability($userIds);
        $cards = [];
        foreach ($rows as $row) {
            $id = (int) $row['user_id'];
            $slots = $availability[$id] ?? [];
            $cards[$id] = [
                'userId' => $id,
                'characterId' => (int) $row['character_id'],
                'pseudo' => $row['pseudo'],
                'class' => $row['class'],
                'sex' => $row['sex'],
                'level' => $row['level'] !== null ? (int) $row['level'] : null,
                'rank' => [
                    'id' => (int) $row['rank_id'],
                    'name' => $row['rank_name'],
                    'requiredDays' => $row['required_days'] !== null ? (int) $row['required_days'] : null,
                    'lead' => (bool) $row['lead'],
                ],
                'archived' => (bool) $row['is_archived'],
                'availability' => $slots,
                'availabilitySummary' => self::summary($slots),
            ];
        }

        return $cards;
    }

    /**
     * Les personnages joués (principal non archivé et mules non archivées), avec leur niveau.
     *
     * @param int[] $userIds
     * @return array<int, list<array{type: string, id: int, pseudo: string, class: string, sex: int, level: ?int}>> par compte
     */
    public function played(array $userIds): array
    {
        $userIds = $this->ids($userIds);
        if ($userIds === []) {
            return [];
        }
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT u.id AS user_id, 'character' AS type, c.id, c.pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END) AS sex, p.level, 0 AS ord
            FROM "user" u JOIN characters c ON c.id = u.character_id
            LEFT JOIN played_character_profile p ON p.character_id = c.id
            WHERE u.id IN (:ids) AND c.is_archived = false
            UNION ALL
            SELECT u.id, 'mule', m.id, m.pseudo, m.class, COALESCE(m.sex, CASE WHEN m.id % 2 = 1 THEN 0 ELSE 1 END), p.level, 1
            FROM "user" u JOIN characters c ON c.id = u.character_id
            JOIN mules m ON m.main_character_id = c.id AND m.is_archived = false
            LEFT JOIN played_character_profile p ON p.mule_id = m.id
            WHERE u.id IN (:ids) AND c.is_archived = false
            ORDER BY user_id, ord, id
        SQL, ['ids' => $userIds], ['ids' => ArrayParameterType::INTEGER]);

        $played = [];
        foreach ($rows as $row) {
            $played[(int) $row['user_id']][] = [
                'type' => $row['type'],
                'id' => (int) $row['id'],
                'pseudo' => $row['pseudo'],
                'class' => $row['class'],
                'sex' => $row['sex'],
                'level' => $row['level'] !== null ? (int) $row['level'] : null,
            ];
        }

        return $played;
    }

    /**
     * Pseudo, classe et niveau de personnages précis (ceux choisis pour une demande).
     *
     * @param int[] $characterIds
     * @param int[] $muleIds
     * @return array<string, array{type: string, id: int, pseudo: string, class: string, sex: int, level: ?int}> par « character:12 » / « mule:5 »
     */
    public function characters(array $characterIds, array $muleIds): array
    {
        $result = [];
        if (($characterIds = $this->ids($characterIds)) !== []) {
            foreach ($this->db->fetchAllAssociative(
                'SELECT c.id, c.pseudo, c.class, COALESCE(c.sex, CASE WHEN c.id % 2 = 1 THEN 0 ELSE 1 END) AS sex, p.level FROM characters c LEFT JOIN played_character_profile p ON p.character_id = c.id WHERE c.id IN (:ids)',
                ['ids' => $characterIds], ['ids' => ArrayParameterType::INTEGER],
            ) as $row) {
                $result['character:' . $row['id']] = ['type' => 'character', 'id' => (int) $row['id'], 'pseudo' => $row['pseudo'], 'class' => $row['class'], 'sex' => $row['sex'], 'level' => $row['level'] !== null ? (int) $row['level'] : null];
            }
        }
        if (($muleIds = $this->ids($muleIds)) !== []) {
            foreach ($this->db->fetchAllAssociative(
                'SELECT m.id, m.pseudo, m.class, COALESCE(m.sex, CASE WHEN m.id % 2 = 1 THEN 0 ELSE 1 END) AS sex, p.level FROM mules m LEFT JOIN played_character_profile p ON p.mule_id = m.id WHERE m.id IN (:ids)',
                ['ids' => $muleIds], ['ids' => ArrayParameterType::INTEGER],
            ) as $row) {
                $result['mule:' . $row['id']] = ['type' => 'mule', 'id' => (int) $row['id'], 'pseudo' => $row['pseudo'], 'class' => $row['class'], 'sex' => $row['sex'], 'level' => $row['level'] !== null ? (int) $row['level'] : null];
            }
        }

        return $result;
    }

    /**
     * Les profils d'entraide de plusieurs membres, en six requêtes quel que soit leur nombre.
     *
     * @param int[] $userIds
     * @return array<int, MemberSnapshot> par compte
     */
    public function snapshots(array $userIds): array
    {
        $userIds = $this->ids($userIds);
        if ($userIds === []) {
            return [];
        }
        $params = ['ids' => $userIds];
        $types = ['ids' => ArrayParameterType::INTEGER];
        $data = array_fill_keys($userIds, ['level' => null, 'dungeons' => [], 'targets' => [], 'jobs' => [], 'availability' => [], 'offer' => [], 'need' => []]);

        // Le principal et ses mules non archivées. Une jointure « ON … OR … » forçait PostgreSQL à
        // comparer chaque ligne à chaque autre (audit des lenteurs) : deux branches à la place.
        foreach ($this->db->fetchAllAssociative(<<<'SQL'
            SELECT u.id AS user_id, MAX(x.level) AS level
            FROM "user" u JOIN characters c ON c.id = u.character_id
            LEFT JOIN (
                SELECT p.character_id AS main_id, p.level FROM played_character_profile p WHERE p.character_id IS NOT NULL
                UNION ALL
                SELECT m.main_character_id, p.level FROM played_character_profile p
                JOIN mules m ON m.id = p.mule_id AND m.is_archived = false
            ) x ON x.main_id = c.id
            WHERE u.id IN (:ids) GROUP BY u.id
        SQL, $params, $types) as $row) {
            $data[(int) $row['user_id']]['level'] = $row['level'] !== null ? (int) $row['level'] : null;
        }
        foreach ($this->db->fetchAllAssociative(
            'SELECT md.user_id, md.dungeon_id, md.status FROM member_dungeon md JOIN dofus_dungeon d ON d.id = md.dungeon_id AND d.is_active WHERE md.user_id IN (:ids)',
            $params, $types,
        ) as $row) {
            $data[(int) $row['user_id']]['dungeons'][(int) $row['dungeon_id']] = $row['status'];
        }
        foreach ($this->db->fetchAllAssociative('SELECT user_id, achievement_id FROM member_achievement_target WHERE user_id IN (:ids)', $params, $types) as $row) {
            $data[(int) $row['user_id']]['targets'][(int) $row['achievement_id']] = true;
        }
        foreach ($this->db->fetchAllAssociative(<<<'SQL'
            SELECT u.id AS user_id, x.job_id, MAX(x.level) AS level
            FROM "user" u JOIN characters c ON c.id = u.character_id
            JOIN (
                SELECT j.character_id AS main_id, j.job_id, j.level FROM character_job j WHERE j.character_id IS NOT NULL
                UNION ALL
                SELECT m.main_character_id, j.job_id, j.level FROM character_job j
                JOIN mules m ON m.id = j.mule_id AND m.is_archived = false
            ) x ON x.main_id = c.id
            WHERE u.id IN (:ids) GROUP BY u.id, x.job_id
        SQL, $params, $types) as $row) {
            $data[(int) $row['user_id']]['jobs'][(int) $row['job_id']] = (int) $row['level'];
        }
        foreach ($this->availabilityRows($userIds) as $row) {
            $data[(int) $row['user_id']]['availability'][$row['day'] . ':' . $row['slot']] = true;
        }
        foreach ($this->db->fetchAllAssociative(
            "SELECT user_id, kind, code FROM member_tag WHERE user_id IN (:ids) AND kind IN ('HELP_OFFER', 'HELP_NEED')",
            $params, $types,
        ) as $row) {
            $data[(int) $row['user_id']][$row['kind'] === 'HELP_OFFER' ? 'offer' : 'need'][$row['code']] = true;
        }

        $snapshots = [];
        foreach ($data as $id => $d) {
            $snapshots[$id] = new MemberSnapshot($id, $d['level'], $d['dungeons'], $d['targets'], $d['jobs'], $d['availability'], $d['offer'], $d['need']);
        }

        return $snapshots;
    }

    /**
     * « Souvent là le soir : lun. mar. jeu. » : le créneau le plus coché et ses jours.
     *
     * @param list<array{day: int, slot: string}> $slots
     */
    public static function summary(array $slots): ?string
    {
        if ($slots === []) {
            return null;
        }
        $bySlot = [];
        foreach ($slots as $s) {
            $bySlot[$s['slot']][] = $s['day'];
        }
        $order = array_flip(array_keys(HelpVocabulary::SLOTS));
        uksort($bySlot, fn ($a, $b) => [count($bySlot[$b]), $order[$a] ?? 9] <=> [count($bySlot[$a]), $order[$b] ?? 9]);
        $slot = array_key_first($bySlot);
        $days = $bySlot[$slot];
        sort($days);

        return sprintf('Souvent là %s : %s', self::SLOT_PHRASE[$slot] ?? strtolower($slot), implode(' ', array_map(fn (int $d) => self::DAY_SHORT[$d] ?? '?', $days)));
    }

    /** @return array<int, list<array{day: int, slot: string}>> */
    private function availability(array $userIds): array
    {
        $result = [];
        foreach ($this->availabilityRows($userIds) as $row) {
            $result[(int) $row['user_id']][] = ['day' => (int) $row['day'], 'slot' => $row['slot']];
        }

        return $result;
    }

    private function availabilityRows(array $userIds): array
    {
        $order = "CASE slot WHEN 'MATIN' THEN 0 WHEN 'APRES_MIDI' THEN 1 WHEN 'SOIR' THEN 2 ELSE 3 END";

        return $this->db->fetchAllAssociative(
            "SELECT user_id, day, slot FROM member_availability WHERE user_id IN (:ids) ORDER BY user_id, day, $order",
            ['ids' => $userIds], ['ids' => ArrayParameterType::INTEGER],
        );
    }

    /** @return int[] */
    private function ids(array $ids): array
    {
        return array_values(array_unique(array_map('intval', $ids)));
    }
}
