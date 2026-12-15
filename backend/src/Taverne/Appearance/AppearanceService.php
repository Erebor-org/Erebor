<?php

namespace App\Taverne\Appearance;

use App\Dofus\DofusAssets;
use App\Entity\Characters;
use App\Taverne\ParisDay;
use App\Taverne\Reward\SeniorityRanks;
use App\Taverne\TaverneError;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * L'Apparence d'un membre (spec 10, § 6) : skin, titre, ornement, accord du titre, favoris, et le
 * pseudo masqué dans les classements. Contrôles côté serveur : un titre ou un ornement **obtenu**
 * seulement, un skin **de la classe du principal** (les deux sexes), présent dans le pack.
 *
 * Les cartes (cards) servent partout où l'apparence s'affiche : classements, podium, fiche.
 * **Par défaut, une carte montre le titre et l'ornement du rang d'ancienneté** (décision du
 * 15 décembre 2026) ; chacun n'est remplacé que par un titre ou un ornement que le membre a équipé.
 * Les rangs atteints comptent comme obtenus, même sans avoir joué à la Taverne.
 */
final class AppearanceService
{
    /** Le nombre de poses d'attente cherchées par classe et par sexe (`<breed×10+sexe>_<n>`). */
    private const MAX_SKINS = 12;
    public const HIDDEN_NAME = 'Un membre d\'Erebor';

    public function __construct(
        private readonly Connection $db,
        private readonly DofusAssets $assets,
        private readonly ParisDay $paris,
        private readonly SeniorityRanks $seniority,
    ) {
    }

    /**
     * Ce qu'il faut pour afficher des membres : pseudo, classe, sexe, titre, ornement, skin.
     * `titleFromRank` et `ornamentFromRank` disent que le titre ou l'ornement est celui du rang,
     * montré faute d'autre équipé ; `rankCode` est la récompense RANG_* du rang actuel.
     *
     * @param int[] $userIds
     * @param list<array{name: string, days: int}>|null $ladder les rangs d'ancienneté, si l'appelant les a déjà lus
     * @return array<int, array<string, mixed>> par id de compte
     */
    public function cards(array $userIds, ?array $ladder = null): array
    {
        if ($userIds === []) {
            return [];
        }
        // La couronne des champions du mois d'avant (spec 10.1, § 11), dans la même requête.
        $crownSeason = ParisDay::previousSeason(ParisDay::season($this->paris->today()));
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT u.id AS user_id, c.id AS character_id, c.pseudo, c.class, c.sex,
                   CAST(:today AS date) - c.recruited_at::date AS days,
                   a.skin, a.title_gender, COALESCE(a.ladder_hidden, false) AS ladder_hidden,
                   t.code AS title_code, t.title_m, t.title_f, o.code AS ornament_code, o.ornament_asset_id,
                   EXISTS (SELECT 1 FROM member_reward mr WHERE mr.user_id = u.id AND mr.reward_code = t.code) AS title_owned,
                   EXISTS (SELECT 1 FROM member_reward mr WHERE mr.user_id = u.id AND mr.reward_code = o.code) AS ornament_owned,
                   sc.rank AS crown_rank
            FROM "user" u
            JOIN characters c ON c.id = u.character_id
            LEFT JOIN member_appearance a ON a.user_id = u.id
            LEFT JOIN reward t ON t.code = a.title_code AND (t.title_m IS NOT NULL OR t.title_f IS NOT NULL)
            LEFT JOIN reward o ON o.code = a.ornament_code AND o.ornament_asset_id IS NOT NULL
            LEFT JOIN season_champion sc ON sc.user_id = u.id AND sc.season = :crownSeason
            WHERE u.id IN (:ids)
            SQL, ['ids' => $userIds, 'crownSeason' => $crownSeason, 'today' => $this->seniority->today()], ['ids' => ArrayParameterType::INTEGER]);
        $ladder ??= $this->seniority->ladder();

        $out = [];
        foreach ($rows as $r) {
            $sex = Characters::displaySexOf($r['sex'] !== null ? (int) $r['sex'] : null, (int) $r['character_id']);
            $breed = Characters::BREEDS[strtolower((string) $r['class'])] ?? null;
            $gender = $r['title_gender'] ?? ($sex === 1 ? 'F' : 'M');
            $days = $r['days'] !== null ? (int) $r['days'] : null;
            $reached = SeniorityRanks::reachedCodes($ladder, $days);
            $rank = SeniorityRanks::look(SeniorityRanks::rankOf($ladder, $days), $gender);
            // Équipé et obtenu (en jouant, ou par l'ancienneté pour les rangs) : sinon, celui du rang.
            $hasTitle = $r['title_code'] !== null && ($r['title_owned'] || in_array($r['title_code'], $reached, true));
            $hasOrnament = $r['ornament_code'] !== null && ($r['ornament_owned'] || in_array($r['ornament_code'], $reached, true));
            $out[(int) $r['user_id']] = [
                'userId' => (int) $r['user_id'],
                'characterId' => (int) $r['character_id'],
                'pseudo' => $r['pseudo'],
                'class' => strtolower((string) $r['class']),
                'breedId' => $breed,
                'sex' => $sex,
                'title' => $hasTitle ? (($gender === 'F' ? $r['title_f'] : null) ?? $r['title_m'] ?? $r['title_f']) : ($rank['title'] ?? null),
                'ornament' => $hasOrnament ? (int) $r['ornament_asset_id'] : ($rank['ornament'] ?? null),
                'titleFromRank' => !$hasTitle && $rank !== null,
                'ornamentFromRank' => !$hasOrnament && $rank !== null,
                'rankCode' => $rank['code'] ?? null,
                'skin' => $this->validSkin($r['skin'], $breed) ? $r['skin'] : $this->defaultSkin($breed, $sex),
                'ladderHidden' => (bool) $r['ladder_hidden'],
                'crown' => $r['crown_rank'] !== null ? ['rank' => (int) $r['crown_rank'], 'season' => $crownSeason] : null,
            ];
        }

        return $out;
    }

    /** Une carte telle qu'un classement la montre : masquée (« Un membre d'Erebor ») sauf pour soi. */
    public static function forLadder(?array $card, bool $isMe): array
    {
        if ($card === null || ($card['ladderHidden'] && !$isMe)) {
            return ['userId' => null, 'characterId' => null, 'pseudo' => self::HIDDEN_NAME, 'class' => null, 'breedId' => null, 'sex' => 0, 'title' => null, 'ornament' => null, 'titleFromRank' => false, 'ornamentFromRank' => false, 'rankCode' => null, 'skin' => null, 'crown' => null, 'hidden' => true];
        }
        unset($card['ladderHidden']);

        return $card + ['hidden' => false];
    }

    /** L'Apparence du membre et ses choix possibles (skins de sa classe). */
    public function get(int $userId): array
    {
        $card = $this->cards([$userId])[$userId] ?? throw TaverneError::inactive();
        $row = $this->db->fetchAssociative('SELECT * FROM member_appearance WHERE user_id = ?', [$userId]) ?: [];

        return [
            'skin' => $card['skin'],
            'titleCode' => $row['title_code'] ?? null,
            'ornamentCode' => $row['ornament_code'] ?? null,
            // La récompense du rang d'ancienneté : le titre et l'ornement montrés par défaut.
            'rankCode' => $card['rankCode'],
            'titleGender' => $row['title_gender'] ?? ($card['sex'] === 1 ? 'F' : 'M'),
            'favorites' => json_decode((string) ($row['favorites'] ?? '[]'), true) ?: [],
            'ladderHidden' => (bool) ($row['ladder_hidden'] ?? false),
            'card' => $card,
            'skins' => $this->skins($card['breedId']),
        ];
    }

    /**
     * Équiper : `skin`, `titleCode`, `ornamentCode` (null pour revenir à ceux du rang),
     * `titleGender` (M | F), `ladderHidden`. Les champs absents ne changent pas.
     */
    public function update(int $userId, array $body): array
    {
        $current = $this->get($userId);
        // Obtenu en jouant, ou débloqué par l'ancienneté (les rangs atteints).
        $owned = [
            ...$this->db->fetchFirstColumn('SELECT DISTINCT reward_code FROM member_reward WHERE user_id = ?', [$userId]),
            ...$this->seniority->reachedCodesOf($userId),
        ];
        $next = [
            'skin' => $current['skin'],
            'title_code' => $current['titleCode'],
            'ornament_code' => $current['ornamentCode'],
            'title_gender' => $current['titleGender'],
            'ladder_hidden' => $current['ladderHidden'],
        ];

        if (array_key_exists('skin', $body)) {
            if (!is_string($body['skin']) || !$this->validSkin($body['skin'], $current['card']['breedId'])) {
                throw TaverneError::invalid('Ce skin n\'est pas un skin de ta classe.');
            }
            $next['skin'] = $body['skin'];
        }
        if (array_key_exists('titleCode', $body)) {
            $code = $body['titleCode'];
            if ($code !== null && (!is_string($code) || !in_array($code, $owned, true) || !$this->db->fetchOne('SELECT 1 FROM reward WHERE code = ? AND (title_m IS NOT NULL OR title_f IS NOT NULL)', [$code]))) {
                throw TaverneError::invalid('Ce titre n\'est pas encore à toi.');
            }
            $next['title_code'] = $code;
        }
        if (array_key_exists('ornamentCode', $body)) {
            $code = $body['ornamentCode'];
            if ($code !== null && (!is_string($code) || !in_array($code, $owned, true) || !$this->db->fetchOne('SELECT 1 FROM reward WHERE code = ? AND ornament_asset_id IS NOT NULL', [$code]))) {
                throw TaverneError::invalid('Cet ornement n\'est pas encore à toi.');
            }
            $next['ornament_code'] = $code;
        }
        if (array_key_exists('titleGender', $body)) {
            if (!in_array($body['titleGender'], ['M', 'F'], true)) {
                throw TaverneError::invalid('Accord du titre : M ou F.');
            }
            $next['title_gender'] = $body['titleGender'];
        }
        if (array_key_exists('ladderHidden', $body)) {
            if (!is_bool($body['ladderHidden'])) {
                throw TaverneError::invalid('ladderHidden : vrai ou faux.');
            }
            $next['ladder_hidden'] = $body['ladderHidden'];
        }

        // Le rang actuel n'est pas figé : l'équiper, c'est suivre son rang (il change à la promotion).
        foreach (['title_code', 'ornament_code'] as $k) {
            if ($next[$k] !== null && $next[$k] === $current['rankCode']) {
                $next[$k] = null;
            }
        }

        $this->db->executeStatement(<<<'SQL'
            INSERT INTO member_appearance (user_id, skin, title_code, ornament_code, title_gender, favorites, ladder_hidden, updated_at)
            VALUES (:user, :skin, :title, :ornament, :gender, '[]', CAST(:hidden AS boolean), :now)
            ON CONFLICT (user_id) DO UPDATE SET skin = EXCLUDED.skin, title_code = EXCLUDED.title_code, ornament_code = EXCLUDED.ornament_code,
                title_gender = EXCLUDED.title_gender, ladder_hidden = EXCLUDED.ladder_hidden, updated_at = EXCLUDED.updated_at
            SQL, ['user' => $userId, 'skin' => $next['skin'], 'title' => $next['title_code'], 'ornament' => $next['ornament_code'],
            'gender' => $next['title_gender'], 'hidden' => $next['ladder_hidden'] ? 'true' : 'false', 'now' => $this->paris->now()->format(DATE_ATOM)]);

        return $this->get($userId);
    }

    /** Les favoris : des codes du catalogue (obtenus ou non). */
    public function favorites(int $userId, mixed $codes): array
    {
        if (!is_array($codes) || !array_is_list($codes) || count($codes) > 200 || array_filter($codes, fn ($c) => !is_string($c)) !== []) {
            throw TaverneError::invalid('codes : une liste de codes de récompenses.');
        }
        $codes = array_values(array_unique($codes));
        if ($codes !== []) {
            $known = $this->db->fetchFirstColumn('SELECT code FROM reward WHERE code IN (:codes)', ['codes' => $codes], ['codes' => ArrayParameterType::STRING]);
            if (count($known) !== count($codes)) {
                throw TaverneError::invalid('Récompense inconnue.');
            }
        }
        $current = $this->get($userId);
        $this->db->executeStatement(<<<'SQL'
            INSERT INTO member_appearance (user_id, skin, title_code, ornament_code, title_gender, favorites, ladder_hidden, updated_at)
            VALUES (:user, NULL, NULL, NULL, :gender, CAST(:fav AS jsonb), false, :now)
            ON CONFLICT (user_id) DO UPDATE SET favorites = EXCLUDED.favorites, updated_at = EXCLUDED.updated_at
            SQL, ['user' => $userId, 'gender' => $current['titleGender'], 'fav' => json_encode($codes), 'now' => $this->paris->now()->format(DATE_ATOM)]);

        return $this->get($userId);
    }

    /**
     * Les skins d'une classe (les poses d'attente du jeu, des deux sexes) présents dans le pack.
     *
     * @return array<array{code: string, sex: int, n: int}>
     */
    public function skins(?int $breedId): array
    {
        if ($breedId === null) {
            return [];
        }
        $out = [];
        foreach ([0, 1] as $sex) {
            for ($n = 0; $n < self::MAX_SKINS; $n++) {
                $code = sprintf('%d_%d', $breedId * 10 + $sex, $n);
                if ($this->assets->has(sprintf('images/cosmetics/idles/%s.webp', $code))) {
                    $out[] = ['code' => $code, 'sex' => $sex, 'n' => $n];
                }
            }
        }

        return $out;
    }

    private function validSkin(?string $skin, ?int $breedId): bool
    {
        if ($skin === null || $breedId === null || !preg_match('/^(\d+)_(\d{1,2})$/', $skin, $m)) {
            return false;
        }
        if (!in_array((int) $m[1], [$breedId * 10, $breedId * 10 + 1], true)) {
            return false;
        }

        return $this->assets->has(sprintf('images/cosmetics/idles/%s.webp', $skin));
    }

    private function defaultSkin(?int $breedId, int $sex): ?string
    {
        if ($breedId === null) {
            return null;
        }
        $code = sprintf('%d_0', $breedId * 10 + $sex);

        return $this->assets->has(sprintf('images/cosmetics/idles/%s.webp', $code)) ? $code : null;
    }
}
