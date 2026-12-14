<?php

namespace App\Entraide;

use App\Dofus\DofusAssets;
use App\Entity\User;
use App\Member\HelpVocabulary as H;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * L'annuaire d'entraide et « Je peux aider » (spec 09, § 7) : des requêtes SQL simples sur les
 * tables du lot 08, puis les fiches des membres en un seul lot (EntraideMembers::cards).
 * Toujours sans le lecteur lui-même, et seulement les membres actifs.
 *
 * Filtre de moment : ANY (peu importe), NOW (jour et créneau de Paris en cours), TONIGHT (ce
 * soir : jour en cours, créneau SOIR). Chaque membre rendu porte `available` pour ce filtre.
 */
final class DirectoryQueries
{
    public const WHEN = ['ANY', 'NOW', 'TONIGHT'];
    private const POPULAR_LIMIT = 8;
    private const ACTIVE = 'JOIN "user" u ON u.id = %s JOIN characters c ON c.id = u.character_id AND c.is_archived = false';

    public function __construct(
        private readonly Connection $db,
        private readonly EntraideMembers $members,
        private readonly ClockInterface $clock,
        private readonly DofusAssets $assets,
    ) {
    }

    /** Par donjon : ceux qui le font passer, les partants, ceux qui le cherchent. */
    public function dungeon(int $dungeonId, User $viewer, string $when): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT md.user_id, md.status, md.with_expedition FROM member_dungeon md ' . sprintf(self::ACTIVE, 'md.user_id') . ' WHERE md.dungeon_id = :d AND md.user_id <> :viewer',
            ['d' => $dungeonId, 'viewer' => $viewer->getId()],
        );
        $userIds = array_map(fn ($r) => (int) $r['user_id'], $rows);
        $targets = $this->targetsInDungeon($dungeonId, $userIds);
        $cards = $this->members->cards($userIds);

        $groups = ['carry' => [], 'partant' => [], 'cherche' => []];
        $key = [H::CARRY => 'carry', H::PARTANT => 'partant', H::CHERCHE => 'cherche'];
        foreach ($rows as $row) {
            $id = (int) $row['user_id'];
            if (!isset($cards[$id], $key[$row['status']])) {
                continue;
            }
            $groups[$key[$row['status']]][] = $this->item($cards[$id], $when) + [
                'targets' => $targets[$id] ?? [],
                'withExpedition' => (bool) $row['with_expedition'],
            ];
        }

        return array_map(fn (array $list) => $this->filterAndSort($list, $when), $groups);
    }

    /** Par succès : ceux qui le visent (avec leur relation au donjon), ceux qui font passer le donjon. */
    public function achievement(int $achievementId, int $dungeonId, User $viewer, string $when): array
    {
        $targeting = array_map('intval', $this->db->fetchFirstColumn(
            'SELECT t.user_id FROM member_achievement_target t ' . sprintf(self::ACTIVE, 't.user_id') . ' WHERE t.achievement_id = :a AND t.user_id <> :viewer',
            ['a' => $achievementId, 'viewer' => $viewer->getId()],
        ));
        $dungeonRows = $this->db->fetchAllKeyValue(
            'SELECT md.user_id, md.status FROM member_dungeon md ' . sprintf(self::ACTIVE, 'md.user_id') . ' WHERE md.dungeon_id = :d AND md.user_id <> :viewer',
            ['d' => $dungeonId, 'viewer' => $viewer->getId()],
        );
        $carry = array_map('intval', array_keys(array_filter($dungeonRows, fn ($s) => $s === H::CARRY)));
        $cards = $this->members->cards([...$targeting, ...$carry]);

        $list = fn (array $ids, bool $withRelation) => $this->filterAndSort(array_values(array_filter(array_map(
            fn (int $id) => isset($cards[$id]) ? $this->item($cards[$id], $when) + ($withRelation ? ['dungeonStatus' => $dungeonRows[$id] ?? null] : []) : null,
            $ids,
        ))), $when);

        return ['targeting' => $list($targeting, true), 'carry' => $list($carry, false)];
    }

    /** Par métier : les artisans au niveau demandé (leur meilleur personnage), du plus haut niveau au plus bas. */
    public function job(int $jobId, int $minLevel, User $viewer, string $when): array
    {
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT u.id AS user_id, j.level, COALESCE(c2.pseudo, m.pseudo) AS pseudo, COALESCE(c2.class, m.class) AS class, COALESCE(c2.sex, m.sex, CASE WHEN COALESCE(c2.id, m.id) % 2 = 1 THEN 0 ELSE 1 END) AS sex,
                   CASE WHEN j.character_id IS NOT NULL THEN 'character' ELSE 'mule' END AS type, COALESCE(j.character_id, j.mule_id) AS id
            FROM character_job j
            LEFT JOIN characters c2 ON c2.id = j.character_id
            LEFT JOIN mules m ON m.id = j.mule_id AND m.is_archived = false
            JOIN "user" u ON u.character_id = COALESCE(j.character_id, m.main_character_id)
            JOIN characters c ON c.id = u.character_id AND c.is_archived = false
            WHERE j.job_id = :job AND j.level >= :min AND u.id <> :viewer AND (j.character_id IS NOT NULL OR m.id IS NOT NULL)
            ORDER BY j.level DESC, u.id
        SQL, ['job' => $jobId, 'min' => $minLevel, 'viewer' => $viewer->getId()]);

        $best = [];
        foreach ($rows as $row) {
            $best[(int) $row['user_id']] ??= $row; // la première ligne est la meilleure
        }
        $cards = $this->members->cards(array_keys($best));
        $list = [];
        foreach ($best as $id => $row) {
            if (isset($cards[$id])) {
                $list[] = $this->item($cards[$id], $when) + [
                    'jobLevel' => (int) $row['level'],
                    'jobCharacter' => ['type' => $row['type'], 'id' => (int) $row['id'], 'pseudo' => $row['pseudo'], 'class' => $row['class'], 'sex' => $row['sex']],
                ];
            }
        }
        if ($when !== 'ANY') {
            $list = array_values(array_filter($list, fn (array $m) => $m['available']));
        }

        return $list;
    }

    /** Les donjons les plus renseignés par les membres actifs (la liste de gauche de M4). */
    public function popularDungeons(): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT md.dungeon_id, COUNT(*) AS n FROM member_dungeon md ' . sprintf(self::ACTIVE, 'md.user_id')
            . ' JOIN dofus_dungeon d ON d.id = md.dungeon_id AND d.is_active'
            . ' GROUP BY md.dungeon_id ORDER BY n DESC, md.dungeon_id LIMIT ' . self::POPULAR_LIMIT,
        );
        $summaries = $this->dungeonSummaries(array_map(fn ($r) => (int) $r['dungeon_id'], $rows));

        return array_values(array_filter(array_map(
            fn ($r) => isset($summaries[(int) $r['dungeon_id']]) ? $summaries[(int) $r['dungeon_id']] + ['members' => (int) $r['n']] : null,
            $rows,
        )));
    }

    /**
     * Les comptes de l'annuaire, pour les recherches et les tuiles (M2, M4) : membres concernés par
     * donjon, membres qui visent chaque succès, succès visés par donjon (mode Succès de M4),
     * artisans par métier. Sans le lecteur.
     */
    public function counts(User $viewer): array
    {
        $params = ['viewer' => $viewer->getId()];
        $dungeons = $this->db->fetchAllKeyValue('SELECT md.dungeon_id, COUNT(*) FROM member_dungeon md ' . sprintf(self::ACTIVE, 'md.user_id') . ' WHERE md.user_id <> :viewer GROUP BY md.dungeon_id', $params);
        $achievements = $this->db->fetchAllKeyValue('SELECT t.achievement_id, COUNT(*) FROM member_achievement_target t ' . sprintf(self::ACTIVE, 't.user_id') . ' WHERE t.user_id <> :viewer GROUP BY t.achievement_id', $params);
        $dungeonTargets = $this->db->fetchAllKeyValue('SELECT a.dungeon_id, COUNT(*) FROM member_achievement_target t ' . sprintf(self::ACTIVE, 't.user_id') . ' JOIN dofus_achievement a ON a.id = t.achievement_id AND a.is_active WHERE t.user_id <> :viewer AND a.dungeon_id IS NOT NULL GROUP BY a.dungeon_id', $params);
        $jobs = $this->db->fetchAllKeyValue(<<<'SQL'
            SELECT j.job_id, COUNT(DISTINCT u.id) FROM character_job j
            LEFT JOIN mules m ON m.id = j.mule_id AND m.is_archived = false
            JOIN "user" u ON u.character_id = COALESCE(j.character_id, m.main_character_id)
            JOIN characters c ON c.id = u.character_id AND c.is_archived = false
            WHERE u.id <> :viewer AND (j.character_id IS NOT NULL OR m.id IS NOT NULL)
            GROUP BY j.job_id
        SQL, $params);
        $int = fn (array $m) => array_map('intval', $m);

        return ['dungeons' => $int($dungeons), 'achievements' => $int($achievements), 'dungeonTargets' => $int($dungeonTargets), 'jobs' => $int($jobs)];
    }

    /**
     * « Je peux aider », blocs 2 à 4 (le bloc 1, les demandes qui me correspondent, vient du tableau).
     *
     * @param array<int, int> $openRequestByMemberDungeon « userId:dungeonId » => id de sa demande ouverte
     */
    public function canHelp(User $viewer, MemberSnapshot $me, string $when, array $openRequestByMemberDungeon): array
    {
        $carry = array_keys(array_filter($me->dungeons, fn ($s) => $s === H::CARRY));
        $partant = array_keys(array_filter($me->dungeons, fn ($s) => $s === H::PARTANT));
        $relevant = [...$carry, ...$partant];

        // 2. Par donjon que je fais passer : ceux qui le cherchent.
        $seekRows = $carry === [] ? [] : $this->db->fetchAllAssociative(
            'SELECT md.dungeon_id, md.user_id FROM member_dungeon md ' . sprintf(self::ACTIVE, 'md.user_id') . " WHERE md.status = 'CHERCHE' AND md.dungeon_id IN (:d) AND md.user_id <> :viewer ORDER BY md.dungeon_id, md.user_id",
            ['d' => $carry, 'viewer' => $viewer->getId()], ['d' => ArrayParameterType::INTEGER],
        );
        // 3. Les succès visés par d'autres dans les donjons que je fais passer ou où je suis partant.
        $targetRows = $relevant === [] ? [] : $this->db->fetchAllAssociative(
            'SELECT a.id AS achievement_id, a.short_name, a.dungeon_id, t.user_id FROM member_achievement_target t ' . sprintf(self::ACTIVE, 't.user_id') . <<<'SQL'
             JOIN dofus_achievement a ON a.id = t.achievement_id AND a.is_active
             WHERE a.dungeon_id IN (:d) AND t.user_id <> :viewer ORDER BY a.position, a.id, t.user_id
            SQL,
            ['d' => $relevant, 'viewer' => $viewer->getId()], ['d' => ArrayParameterType::INTEGER],
        );
        // 4. Les membres dont un besoin d'aide croise ce que je propose.
        $offer = array_keys($me->helpOffer);
        $needRows = $offer === [] ? [] : $this->db->fetchAllAssociative(
            'SELECT mt.user_id, mt.code FROM member_tag mt ' . sprintf(self::ACTIVE, 'mt.user_id') . " WHERE mt.kind = 'HELP_NEED' AND mt.code IN (:codes) AND mt.user_id <> :viewer ORDER BY mt.user_id, mt.code",
            ['codes' => $offer, 'viewer' => $viewer->getId()], ['codes' => ArrayParameterType::STRING],
        );

        $userIds = [...array_column($seekRows, 'user_id'), ...array_column($targetRows, 'user_id'), ...array_column($needRows, 'user_id')];
        $cards = $this->members->cards($userIds);
        $dungeons = $this->dungeonSummaries([...$carry, ...$partant]);
        $item = fn (int $id) => isset($cards[$id]) ? $this->item($cards[$id], $when) : null;
        $keep = fn (?array $m) => $m !== null && ($when === 'ANY' || $m['available']);

        $seek = [];
        foreach ($seekRows as $row) {
            $m = $item((int) $row['user_id']);
            if ($keep($m)) {
                $d = (int) $row['dungeon_id'];
                $seek[$d] ??= ['dungeon' => $dungeons[$d] ?? ['id' => $d], 'members' => []];
                $seek[$d]['members'][] = $m + ['openRequestId' => $openRequestByMemberDungeon[$m['userId'] . ':' . $d] ?? null];
            }
        }

        $achievements = [];
        foreach ($targetRows as $row) {
            $m = $item((int) $row['user_id']);
            if ($keep($m)) {
                $a = (int) $row['achievement_id'];
                $d = (int) $row['dungeon_id'];
                $achievements[$a] ??= [
                    'achievement' => ['id' => $a, 'name' => $row['short_name']],
                    'dungeon' => $dungeons[$d] ?? ['id' => $d],
                    'myRelation' => $me->dungeons[$d] ?? null,
                    'members' => [],
                ];
                $achievements[$a]['members'][] = $m;
            }
        }
        $achievements = array_values($achievements);
        usort($achievements, fn ($x, $y) => count($y['members']) <=> count($x['members']));

        $needs = [];
        foreach ($needRows as $row) {
            $m = $item((int) $row['user_id']);
            if ($keep($m)) {
                $needs[$m['userId']] ??= $m + ['codes' => []];
                $needs[$m['userId']]['codes'][] = ['code' => $row['code'], 'label' => H::TAGS['HELP_NEED'][$row['code']] ?? $row['code']];
            }
        }

        return ['seek' => array_values($seek), 'achievements' => $achievements, 'needs' => array_values($needs)];
    }

    /**
     * Les demandes DONJON actives de ces donjons, par « auteur:donjon » (la plus ancienne) : le
     * lien « a déjà posté une demande » de « Je peux aider ».
     *
     * @return array<string, int>
     */
    public function openDungeonRequests(array $dungeonIds): array
    {
        if ($dungeonIds === []) {
            return [];
        }
        $result = [];
        foreach ($this->db->fetchAllAssociative(
            "SELECT id, author_id, dungeon_id FROM help_request WHERE type = 'DONJON' AND status IN ('OUVERTE', 'COMPLETE') AND dungeon_id IN (:d) ORDER BY created_at, id",
            ['d' => array_values($dungeonIds)], ['d' => ArrayParameterType::INTEGER],
        ) as $row) {
            $result[$row['author_id'] . ':' . $row['dungeon_id']] ??= (int) $row['id'];
        }

        return $result;
    }

    /**
     * Les membres actifs souvent là à ce jour et ce créneau (panneau du créneau de l'assistant),
     * sans le lecteur : le nombre et les premiers pseudos.
     *
     * @return array{count: int, names: string[]}
     */
    public function availableAt(int $day, string $slot, User $viewer, int $first = 3): array
    {
        $names = $this->db->fetchFirstColumn(
            'SELECT c.pseudo FROM member_availability a ' . sprintf(self::ACTIVE, 'a.user_id') . ' WHERE a.day = :day AND a.slot = :slot AND a.user_id <> :viewer ORDER BY c.pseudo',
            ['day' => $day, 'slot' => $slot, 'viewer' => $viewer->getId()],
        );

        return ['count' => count($names), 'names' => array_slice($names, 0, $first)];
    }

    /** @return int[] parmi ces comptes, ceux qui sont dispo ce soir */
    public function availableTonight(array $userIds): array
    {
        return array_values(array_map(
            fn (array $c) => $c['userId'],
            array_filter($this->members->cards($userIds), fn (array $c) => $this->item($c, 'TONIGHT')['available']),
        ));
    }

    /** @return array<int, array> par id : nom, niveau, zone, boss, image */
    public function dungeonSummaries(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach ($this->db->fetchAllAssociative(
            'SELECT d.id, d.name, d.optimal_level, d.boss_name, d.boss_gfx_id, a.name AS area FROM dofus_dungeon d LEFT JOIN dofus_area a ON a.id = d.area_id WHERE d.id IN (:ids)',
            ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER],
        ) as $row) {
            $result[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'level' => $row['optimal_level'] !== null ? (int) $row['optimal_level'] : null,
                'area' => $row['area'],
                'boss' => $row['boss_name'],
                'image' => $this->assets->monster($row['boss_gfx_id'] !== null ? (int) $row['boss_gfx_id'] : null),
            ];
        }

        return $result;
    }

    /** Un membre de l'annuaire : sa fiche, et s'il est là au moment filtré. */
    private function item(array $card, string $when): array
    {
        $now = $this->clock->now();
        $has = fn (array $at) => in_array($at, $card['availability'], true);
        $nowSlot = ParisTime::daySlot($now);
        $tonight = ParisTime::tonight($now);
        $at = match ($when) {
            'NOW' => $nowSlot,
            'TONIGHT' => $tonight,
            default => null,
        };

        return [
            'userId' => $card['userId'],
            'characterId' => $card['characterId'],
            'pseudo' => $card['pseudo'],
            'class' => $card['class'],
            'sex' => $card['sex'],
            'level' => $card['level'],
            'rank' => $card['rank'],
            'availabilitySummary' => $card['availabilitySummary'],
            'availableNow' => $has($nowSlot),
            'availableTonight' => $has($tonight),
            'available' => $at === null || $has($at),
        ];
    }

    private function filterAndSort(array $list, string $when): array
    {
        if ($when !== 'ANY') {
            $list = array_values(array_filter($list, fn (array $m) => $m['available']));
        }
        usort($list, fn ($a, $b) => [-($a['level'] ?? 0), $a['pseudo']] <=> [-($b['level'] ?? 0), $b['pseudo']]);

        return $list;
    }

    /** @return array<int, list<array{id: int, name: string}>> les succès visés dans ce donjon, par membre */
    private function targetsInDungeon(int $dungeonId, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $result = [];
        foreach ($this->db->fetchAllAssociative(
            'SELECT t.user_id, a.id, a.short_name FROM member_achievement_target t JOIN dofus_achievement a ON a.id = t.achievement_id WHERE a.dungeon_id = :d AND t.user_id IN (:ids) ORDER BY a.position, a.id',
            ['d' => $dungeonId, 'ids' => $userIds], ['ids' => ArrayParameterType::INTEGER],
        ) as $row) {
            $result[(int) $row['user_id']][] = ['id' => (int) $row['id'], 'name' => $row['short_name']];
        }

        return $result;
    }
}
