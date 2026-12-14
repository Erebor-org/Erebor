<?php

namespace App\Taverne\Reward;

use App\Taverne\ParisDay;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Donne les récompenses méritées (spec 10, § 4 « Les récompenses ») : après chaque événement
 * (fin de partie, sortie confirmée) et chaque nuit pour tous. Idempotent : une récompense déjà
 * obtenue ne l'est pas deux fois (unique membre, code, saison).
 *
 * Rend les récompenses nouvellement obtenues, et les garde aussi en mémoire jusqu'à ce que
 * RewardAnnouncer les annonce (cloche et #taverne pour les Rares ou plus rares), une fois la
 * réponse partie ou à la fin des commandes.
 */
final class RewardService
{
    /** @var array<array{userId: int, code: string, season: string}> données, pas encore annoncées */
    private array $unannounced = [];

    public function __construct(
        private readonly Connection $db,
        private readonly RewardRules $rules,
        private readonly ParisDay $paris,
    ) {
    }

    /**
     * @param int[] $userIds
     * @return array<array{userId: int, code: string, season: string}> les nouvelles
     */
    public function evaluate(array $userIds): array
    {
        $stats = $this->rules->stats($userIds);
        if ($stats === []) {
            return [];
        }
        $rankDays = array_map('intval', $this->db->fetchAllKeyValue('SELECT name, required_days FROM ranks WHERE required_days IS NOT NULL'));
        $owned = [];
        foreach ($this->db->fetchAllAssociative('SELECT user_id, reward_code FROM member_reward WHERE user_id IN (:ids)', ['ids' => array_keys($stats)], ['ids' => ArrayParameterType::INTEGER]) as $r) {
            $owned[(int) $r['user_id']][] = $r['reward_code'];
        }

        $new = [];
        foreach ($stats as $userId => $s) {
            foreach (RewardRules::earned($s, $rankDays, $owned[$userId] ?? []) as $code) {
                if (!in_array($code, $owned[$userId] ?? [], true) && $this->grant($userId, $code)) {
                    $new[] = ['userId' => $userId, 'code' => $code, 'season' => ''];
                }
            }
        }

        return $new;
    }

    /** Donne une récompense ; faux si le membre l'avait déjà (pour cette saison). */
    public function grant(int $userId, string $code, string $season = ''): bool
    {
        $granted = $this->db->executeStatement(
            'INSERT INTO member_reward (user_id, reward_code, season, obtained_at) VALUES (?, ?, ?, ?) ON CONFLICT (user_id, reward_code, season) DO NOTHING',
            [$userId, $code, $season, $this->paris->now()->format(DATE_ATOM)],
        ) === 1;
        if ($granted) {
            $this->unannounced[] = ['userId' => $userId, 'code' => $code, 'season' => $season];
        }

        return $granted;
    }

    /**
     * Les récompenses données depuis le dernier appel (le tampon est vidé).
     *
     * @return array<array{userId: int, code: string, season: string}>
     */
    public function takeUnannounced(): array
    {
        $out = $this->unannounced;
        $this->unannounced = [];

        return $out;
    }
}
