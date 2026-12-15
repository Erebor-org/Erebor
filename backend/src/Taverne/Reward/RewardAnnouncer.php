<?php

namespace App\Taverne\Reward;

use App\Dofus\DofusAssets;
use App\Entity\Characters;
use App\Notification\TaverneNotifier;
use App\Taverne\Appearance\AppearanceService;
use App\Taverne\ParisDay;
use App\Taverne\Season\SeasonService;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Annonce les récompenses Rares ou plus rares que RewardService vient de donner (spec 10, § 4) :
 * - la cloche du site (type REWARD), une notification par membre et par passage ;
 * - le salon #taverne (TaverneNotifier), pseudo masqué si le membre l'a masqué dans les
 *   classements, nom d'un haut fait caché tu ; les récompenses de fin de saison (Gargandyas,
 *   Légende) n'y sont pas répétées : le message du podium les annonce déjà.
 *
 * Appelée après la réponse HTTP (TaverneRewardsListener, sur kernel.terminate) et à la fin des
 * commandes de minuit et de la nuit. Une récompense annulée avec sa transaction n'est pas annoncée.
 * Une annonce ratée ne casse jamais l'action qui a donné la récompense.
 */
final class RewardAnnouncer
{
    public const BELL_TYPE = 'REWARD';

    public function __construct(
        private readonly Connection $db,
        private readonly RewardService $rewards,
        private readonly TaverneNotifier $notifier,
        private readonly DofusAssets $assets,
        private readonly ParisDay $paris,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /** @return int le nombre de récompenses annoncées */
    public function flush(): int
    {
        $new = $this->rewards->takeUnannounced();
        if ($new === []) {
            return 0;
        }
        try {
            return $this->announce($new);
        } catch (\Throwable $e) {
            ($this->logger ?? new NullLogger())->warning('Récompenses de la Taverne non annoncées : {message}', ['message' => $e->getMessage()]);

            return 0;
        }
    }

    /** @param array<array{userId: int, code: string, season: string}> $new */
    private function announce(array $new): int
    {
        $all = RewardCatalog::all();
        $rare = array_values(array_filter($new, fn (array $n) => isset($all[$n['code']]) && V::isRareOrMore($all[$n['code']]['rarity'])));
        $rare = $this->stillThere($rare);
        if ($rare === []) {
            return 0;
        }

        $members = $this->members(array_column($rare, 'userId'));
        $pct = $this->pct(array_unique(array_column($rare, 'code')));

        $byUser = [];
        $discord = [];
        foreach ($rare as $n) {
            $r = $all[$n['code']];
            $m = $members[$n['userId']] ?? null;
            if ($m === null) {
                continue;
            }
            $title = (($m['gender'] === 'F' ? $r['f'] : null) ?? $r['m'] ?? $r['f']) ?? $n['code'];
            $byUser[$n['userId']][] = ['code' => $n['code'], 'title' => $title, 'rarity' => $r['rarity'], 'ornament' => $r['asset']];
            if (!$r['seasonal']) {
                $discord[] = [
                    'name' => $m['name'],
                    'title' => $title,
                    'condition' => RewardView::conditionLabel($r['condition']),
                    'rarity' => $r['rarity'],
                    'pctLabel' => isset($pct[$n['code']]) ? RarityService::label($pct[$n['code']]) : null,
                    'ornament' => $r['asset'],
                    'hidden' => (bool) $r['hidden'],
                ];
            }
        }

        foreach ($byUser as $userId => $items) {
            // Les Gargandyas ont leur propre cloche, envoyée par la clôture du mois (spec 10.1, § 11).
            $items = array_values(array_filter($items, fn (array $i) => !in_array($i['code'], SeasonService::PODIUM, true)));
            if ($items !== []) {
                $this->bell($userId, $items);
            }
        }
        $this->notifier->rewards($discord);

        return count($rare);
    }

    /**
     * Une notification dans la cloche : « Nouvelle récompense : « Score glorieux » (Épique) »,
     * ou la liste quand le passage en donne plusieurs.
     *
     * @param list<array{code: string, title: string, rarity: string, ornament: ?int}> $items
     */
    private function bell(int $userId, array $items): void
    {
        $text = count($items) === 1
            ? sprintf('Nouvelle récompense : « %s » (%s)', $items[0]['title'], V::RARITY_LABELS[$items[0]['rarity']])
            : sprintf('%d nouvelles récompenses : %s', count($items), self::join(array_map(fn (array $i) => sprintf('« %s »', $i['title']), $items)));
        $ornament = null;
        foreach ($items as $i) {
            $ornament ??= $i['ornament'];
        }
        $image = $ornament !== null ? $this->assets->path(sprintf('ornaments/%d/top.webp', $ornament)) : null;

        $this->db->insert('member_notification', [
            'user_id' => $userId,
            'type' => self::BELL_TYPE,
            'payload' => json_encode(['text' => $text, 'image' => $image, 'rewards' => array_column($items, 'code')], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'link' => '/taverne/apparence',
            'created_at' => $this->paris->now()->format(DATE_ATOM),
        ]);
    }

    /**
     * Celles qui existent encore (une transaction annulée a pu les retirer).
     *
     * @param array<array{userId: int, code: string, season: string}> $items
     */
    private function stillThere(array $items): array
    {
        if ($items === []) {
            return [];
        }
        $rows = $this->db->fetchAllAssociative(
            'SELECT user_id, reward_code, season FROM member_reward WHERE user_id IN (:ids) AND reward_code IN (:codes)',
            ['ids' => array_values(array_unique(array_column($items, 'userId'))), 'codes' => array_values(array_unique(array_column($items, 'code')))],
            ['ids' => ArrayParameterType::INTEGER, 'codes' => ArrayParameterType::STRING],
        );
        $there = [];
        foreach ($rows as $r) {
            $there[$r['user_id'] . '|' . $r['reward_code'] . '|' . $r['season']] = true;
        }
        $seen = [];
        $out = [];
        foreach ($items as $i) {
            $key = $i['userId'] . '|' . $i['code'] . '|' . $i['season'];
            if (isset($there[$key]) && !isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $i;
            }
        }

        return $out;
    }

    /**
     * Nom affiché (pseudo, ou « Un membre d'Erebor » s'il est masqué) et accord des titres.
     *
     * @param int[] $userIds
     * @return array<int, array{name: string, gender: string}>
     */
    private function members(array $userIds): array
    {
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT u.id, c.id AS character_id, c.pseudo, c.sex, a.title_gender, COALESCE(a.ladder_hidden, false) AS hidden
            FROM "user" u JOIN characters c ON c.id = u.character_id
            LEFT JOIN member_appearance a ON a.user_id = u.id
            WHERE u.id IN (:ids)
            SQL, ['ids' => array_values(array_unique($userIds))], ['ids' => ArrayParameterType::INTEGER]);
        $out = [];
        foreach ($rows as $r) {
            $sex = Characters::displaySexOf($r['sex'] !== null ? (int) $r['sex'] : null, (int) $r['character_id']);
            $out[(int) $r['id']] = [
                'name' => $r['hidden'] ? AppearanceService::HIDDEN_NAME : (string) $r['pseudo'],
                'gender' => $r['title_gender'] ?? ($sex === 1 ? 'F' : 'M'),
            ];
        }

        return $out;
    }

    /**
     * La rareté au moment de l'annonce (membres actifs qui détiennent la récompense), plutôt que
     * celle de la nuit précédente.
     *
     * @param string[] $codes
     * @return array<string, float>
     */
    private function pct(array $codes): array
    {
        $active = (int) $this->db->fetchOne('SELECT count(*) FROM "user" u JOIN characters c ON c.id = u.character_id AND c.is_archived = false');
        if ($active === 0) {
            return [];
        }
        $rows = $this->db->fetchAllKeyValue(<<<'SQL'
            SELECT m.reward_code, count(DISTINCT m.user_id) FROM member_reward m
            JOIN "user" u ON u.id = m.user_id JOIN characters c ON c.id = u.character_id AND c.is_archived = false
            WHERE m.reward_code IN (:codes) GROUP BY m.reward_code
            SQL, ['codes' => array_values($codes)], ['codes' => ArrayParameterType::STRING]);

        return array_map(fn ($n) => 100.0 * (int) $n / $active, $rows);
    }

    /** « A », « A et B », « A, B et C » */
    private static function join(array $parts): string
    {
        $last = array_pop($parts);

        return $parts === [] ? (string) $last : implode(', ', $parts) . ' et ' . $last;
    }
}
