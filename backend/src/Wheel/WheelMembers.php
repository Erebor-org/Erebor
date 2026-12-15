<?php

namespace App\Wheel;

use App\Entity\Characters;
use App\Taverne\Appearance\AppearanceService;
use App\Taverne\ParisDay;
use App\Taverne\Reward\SeniorityRanks;
use App\Taverne\Season\ChampionService;
use Doctrine\DBAL\Connection;

/**
 * Les participants de la roue des membres (spec 11, § 4.1) : les personnages principaux actifs,
 * leur rang enregistré, leur apparence équipée, leur couronne et l'allure de leur rang d'ancienneté.
 *
 * Une réponse légère et sans rien de privé : ni pseudo Ankama, ni notes, ni mules, ni identifiant
 * Discord, ni date d'arrivée. Trois requêtes quel que soit le nombre de membres (les membres, les
 * rangs, les apparences), plus les couronnes, en cache.
 */
final class WheelMembers
{
    /** Le rang « classique » : celui que l'ancienneté donne (comme sur l'accueil). */
    private const CLASSIC_RANK = 'lead = false AND required_days IS NOT NULL';

    public function __construct(
        private readonly Connection $db,
        private readonly AppearanceService $appearance,
        private readonly ChampionService $champions,
        private readonly ParisDay $paris,
    ) {
    }

    /** @return array{members: list<array<string, mixed>>, ranks: list<array<string, mixed>>} */
    public function list(): array
    {
        $ranks = $this->db->fetchAllAssociative('SELECT id, name, description, required_days, lead FROM ranks ORDER BY id');
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT c.id, c.pseudo, c.class, c.sex, (CAST(:today AS date) - c.recruited_at::date) AS days,
                   r.id AS rank_id, r.name AS rank_name, u.id AS user_id
            FROM characters c
            JOIN ranks r ON r.id = c.rank_id
            LEFT JOIN "user" u ON u.character_id = c.id
            WHERE c.is_archived = false
            ORDER BY r.required_days DESC NULLS LAST, c.recruited_at ASC, c.id ASC
            SQL, ['today' => ParisDay::format($this->paris->today())]);

        $userIds = array_values(array_filter(array_map(fn (array $r) => $r['user_id'] !== null ? (int) $r['user_id'] : null, $rows)));
        $ladder = SeniorityRanks::ladderOf($ranks);
        $cards = $this->appearance->cards($userIds, $ladder);
        $crowns = $this->champions->crowns();

        $members = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $sex = Characters::displaySexOf($r['sex'] !== null ? (int) $r['sex'] : null, $id);
            $class = strtolower((string) $r['class']);
            $card = $r['user_id'] !== null ? ($cards[(int) $r['user_id']] ?? null) : null;
            $members[] = [
                'characterId' => $id,
                'pseudo' => $r['pseudo'],
                'class' => $class,
                'breedId' => Characters::BREEDS[$class] ?? null,
                'sex' => $sex,
                'rank' => ['id' => (int) $r['rank_id'], 'name' => $r['rank_name']],
                // Ce que le membre a équipé, sans le titre ni l'ornement de son rang que la carte
                // montre par défaut : la roue les reçoit à part (rankLook) et le signale.
                'appearance' => $card !== null ? [
                    'skin' => $card['skin'],
                    'title' => $card['titleFromRank'] ? null : $card['title'],
                    'ornament' => $card['ornamentFromRank'] ? null : $card['ornament'],
                ] : null,
                'rankLook' => self::rankLook(self::seniorityRank($ladder, (int) $r['days']), $sex),
                'crown' => $crowns[$id] ?? null,
            ];
        }

        return [
            'members' => $members,
            'ranks' => array_map(fn (array $r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'description' => $r['description']], $ranks),
        ];
    }

    /** Le rang d'ancienneté : le seuil le plus haut atteint, avec au moins un jour (règle de l'accueil). */
    public static function seniorityRank(array $ladder, int $days): ?string
    {
        return SeniorityRanks::rankOf($ladder, $days);
    }

    /**
     * Le titre et l'ornement d'un rang d'ancienneté (les récompenses RANG_*), le titre accordé au
     * sexe affiché. Null pour un rang qui n'a pas de récompense.
     *
     * @return array{title: string, ornament: int}|null
     */
    public static function rankLook(?string $rank, int $sex): ?array
    {
        $look = SeniorityRanks::look($rank, $sex === 1 ? 'F' : 'M');

        return $look === null ? null : ['title' => $look['title'], 'ornament' => $look['ornament']];
    }
}
