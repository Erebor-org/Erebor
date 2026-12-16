<?php

namespace App\Events;

use App\Entraide\ParisTime;
use App\Events\EventVocabulary as V;
use App\Taverne\Reward\RewardCatalog;
use App\Taverne\Reward\RewardCatalogWriter;
use App\Taverne\Reward\RewardService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Les récompenses de la saison des événements (spec 12, § 13) :
 * - Champion des événements {année} (titre et ornement) au 1ᵉʳ ; Podium (titre et ornement) aux
 *   2ᵉ et 3ᵉ (les ex æquo partagent la place) ; Fidèle des événements à 8 participations ;
 * - quand : la saison écoulée (année de Paris passée) et aucun de ses événements qui comptent
 *   encore ouvert (sondage ou publié). Le 1ᵉʳ janvier par les échéances, sinon à la clôture du
 *   dernier ; une correction (résultats republiés) recalcule : on retire à qui ne la mérite plus.
 *
 * Données dans `member_reward` avec la saison ("2026"), annoncées par RewardAnnouncer comme les
 * autres récompenses (cloche, et #taverne pour les Rares ou plus rares).
 */
final class EventSeasonRewards
{
    public function __construct(
        private readonly Connection $db,
        private readonly EventRankingQueries $ranking,
        private readonly RewardService $rewards,
        private readonly RewardCatalogWriter $catalog,
        private readonly ClockInterface $clock,
    ) {
    }

    /** La saison est écoulée et tous ses événements qui comptent sont clos (ou annulés). */
    public function due(int $season): bool
    {
        if ($season < RewardCatalog::EVENTS_FIRST_SEASON || $season >= (int) ParisTime::local($this->clock->now())->format('Y')) {
            return false;
        }

        return (int) $this->db->fetchOne(
            'SELECT count(*) FROM community_event WHERE season = :season AND counts_for_season AND status IN (:open)',
            ['season' => $season, 'open' => [V::POLL, V::PUBLISHED]],
            ['open' => ArrayParameterType::STRING],
        ) === 0;
    }

    /** Déjà réglée : au moins une de ses récompenses est donnée. */
    public function settled(int $season): bool
    {
        return (bool) $this->db->fetchOne(
            'SELECT 1 FROM member_reward WHERE season = :season AND reward_code IN (:codes) LIMIT 1',
            ['season' => (string) $season, 'codes' => self::codes($season)],
            ['codes' => ArrayParameterType::STRING],
        );
    }

    /**
     * Règle (ou recalcule) la saison, si elle est due.
     *
     * @return array{granted: int, revoked: int}|null null si la saison n'est pas encore due
     */
    public function settle(int $season): ?array
    {
        if (!$this->due($season)) {
            return null;
        }
        $this->ensureCatalog($season);

        $wanted = array_fill_keys(self::codes($season), []);
        $podium = RewardCatalog::eventSeasonCodes($season);
        foreach ($this->ranking->ranking($season) as $row) {
            if (isset($podium[$row['rank']])) {
                $wanted[$podium[$row['rank']]][] = $row['userId'];
            }
            if ($row['participations'] >= RewardCatalog::EVENTS_FIDELE_MIN) {
                $wanted[RewardCatalog::EVENTS_FIDELE][] = $row['userId'];
            }
        }

        $revoked = 0;
        foreach ($wanted as $code => $userIds) {
            $revoked += (int) $this->db->executeStatement(
                'DELETE FROM member_reward WHERE reward_code = :code AND season = :season' . ($userIds !== [] ? ' AND user_id NOT IN (:ids)' : ''),
                ['code' => $code, 'season' => (string) $season] + ($userIds !== [] ? ['ids' => $userIds] : []),
                $userIds !== [] ? ['ids' => ArrayParameterType::INTEGER] : [],
            );
        }
        $granted = 0;
        foreach ($wanted as $code => $userIds) {
            foreach ($userIds as $userId) {
                $granted += $this->rewards->grant($userId, $code, (string) $season) ? 1 : 0;
            }
        }

        return ['granted' => $granted, 'revoked' => $revoked];
    }

    /** @return list<string> */
    private static function codes(int $season): array
    {
        return [...array_values(RewardCatalog::eventSeasonCodes($season)), RewardCatalog::EVENTS_FIDELE];
    }

    /** Les codes de la saison existent dans `reward` (sinon le catalogue est réécrit jusqu'à elle). */
    private function ensureCatalog(int $season): void
    {
        $present = (int) $this->db->fetchOne('SELECT count(*) FROM reward WHERE code IN (:codes)', ['codes' => self::codes($season)], ['codes' => ArrayParameterType::STRING]);
        if ($present < count(self::codes($season))) {
            $this->catalog->write(RewardCatalog::all($season));
        }
    }
}
