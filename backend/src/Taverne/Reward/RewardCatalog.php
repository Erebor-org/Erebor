<?php

namespace App\Taverne\Reward;

use App\Taverne\TaverneVocabulary as V;

/**
 * Le catalogue des récompenses (spec 10, § 6, avec les seuils décidés le 14 décembre 2026).
 * Écrit en base par `app:taverne:catalogue` (idempotente). Les noms et `assetId` sont ceux des
 * ornements du jeu (dofusdb `ornaments`) ; le titre porte le même nom, avec son accord féminin
 * quand il existe.
 *
 * Condition : `type` (la règle de RewardRules) et son seuil.
 */
final class RewardCatalog
{
    public const SCORE = 'SCORE';
    public const KOLIZEUM = 'KOLIZEUM';
    public const GARGANDYAS = 'GARGANDYAS';
    public const OMEGA = 'OMEGA';
    public const SONGEUR = 'SONGEUR';
    public const ENTRAIDE = 'ENTRAIDE';
    public const HAUTS_FAITS = 'HAUTS_FAITS';
    public const SAISONNIER = 'SAISONNIER';
    public const RANG = 'RANG';
    public const EVENEMENTS = 'EVENEMENTS';

    /** La catégorie de la page Apparence de chaque série. */
    public const CATEGORIES = [
        self::SCORE => 'Jeux',
        self::KOLIZEUM => 'Classé',
        self::GARGANDYAS => 'Classé',
        self::OMEGA => 'Assiduité',
        self::SONGEUR => 'Assiduité',
        self::RANG => 'Assiduité',
        self::ENTRAIDE => 'Entraide',
        self::HAUTS_FAITS => 'Hauts faits',
        self::SAISONNIER => 'Saisonniers',
        self::EVENEMENTS => 'Événements',
    ];

    // Types de condition
    public const C_RENOWN_GAMES = 'RENOWN_GAMES';    // Renommée des jeux cumulée ≥ min
    public const C_DUELS_PLAYED = 'DUELS_PLAYED';    // au moins un duel fini
    public const C_ELO_PEAK = 'ELO_PEAK';            // plus haute cote atteinte ≥ min
    public const C_SEASON_PODIUM = 'SEASON_PODIUM';  // place au classement des jeux du mois
    public const C_SEASON_DUEL_FIRST = 'SEASON_DUEL_FIRST'; // n°1 d'un duel à la fin du mois
    public const C_DAYS_PLAYED = 'DAYS_PLAYED';      // jours joués au total ≥ min
    public const C_STREAK = 'STREAK';                // jours joués d'affilée ≥ min (meilleure série)
    public const C_HELP_OUTINGS = 'HELP_OUTINGS';    // sorties d'entraide réalisées en aidant ≥ min
    public const C_SIX_DOFUS = 'SIX_DOFUS';          // les 7 jeux du jour réussis le même jour
    public const C_DRACONIROS = 'DRACONIROS';        // Dofusdle Expert du jour au premier essai
    public const C_BEAT_TOP_ELO = 'BEAT_TOP_ELO';    // battre le n°1 Elo d'un duel (PR 10c)
    public const C_FREE_RANK = 'FREE_RANK';          // top n d'un classement du mode libre
    public const C_FEATS = 'FEATS';                  // autres hauts faits obtenus ≥ min
    public const C_EVENT = 'EVENT';                  // énigmes spéciales d'un événement (plus tard)
    public const C_RANK = 'RANK';                    // rang d'ancienneté atteint
    public const C_EVENT_SEASON_PLACE = 'EVENT_SEASON_PLACE';     // place au classement d'une saison des événements
    public const C_EVENT_PARTICIPATIONS = 'EVENT_PARTICIPATIONS'; // participations dans une saison des événements ≥ min

    /**
     * Les récompenses de la saison des événements (spec 12, § 13 ; ornements choisis par Damien le
     * 16 décembre 2026) : le titre porte l'année, donc un code par saison, de la première (2026) à
     * l'année en cours. Données par App\Events\EventSeasonRewards, jamais par RewardRules.
     */
    public const EVENTS_FIRST_SEASON = 2026;
    public const EVENTS_CHAMPION_ORNAMENT = 183;
    public const EVENTS_PODIUM_ORNAMENTS = [2 => 182, 3 => 181];
    public const EVENTS_FIDELE = 'EVT_FIDELE';
    public const EVENTS_FIDELE_MIN = 8;

    /** Les rangs d'ancienneté (table ranks) et l'accord féminin de leur titre. */
    public const RANK_TITLES = [
        'Néophyte' => [null, V::COMMUN],
        'Explorateur' => ['Exploratrice', V::COMMUN],
        'Sentinelle' => [null, V::COMMUN],
        'Gardien' => ['Gardienne', V::COMMUN],
        'Vétéran' => ['Vétérane', V::RARE],
        'Seigneur' => [null, V::RARE],
        'Héro' => ['Héroïne', V::EPIQUE],
        'Légende' => [null, V::LEGENDAIRE],
    ];

    /**
     * L'ornement de chaque rang d'ancienneté (assetId du pack), choisi par Damien le 15 décembre 2026
     * parmi les ornements qui ne récompensaient rien : Néophyte, la plaque simple ; Explorateur, la
     * carte ; Sentinelle, la hallebarde ; puis de plus en plus riches jusqu'aux ailes de Légende.
     */
    public const RANK_ORNAMENTS = [
        'Néophyte' => 1,
        'Explorateur' => 7,
        'Sentinelle' => 22,
        'Gardien' => 23,
        'Vétéran' => 21,
        'Seigneur' => 125,
        'Héro' => 74,
        'Légende' => 80,
    ];

    /**
     * @param int|null $untilSeason les saisons des événements vont au moins jusqu'à celle-ci
     *                              (sinon jusqu'à l'année en cours, à Paris)
     * @return array<string, array{code: string, series: string, tier: int, asset: ?int, m: ?string, f: ?string, rarity: string, condition: array, hidden: bool, seasonal: bool}>
     */
    public static function all(?int $untilSeason = null): array
    {
        $out = [];
        $add = function (string $code, string $series, int $tier, ?int $asset, ?string $m, ?string $f, string $rarity, array $condition, bool $hidden = false, bool $seasonal = false) use (&$out): void {
            $out[$code] = compact('code', 'series', 'tier', 'asset', 'm', 'f', 'rarity', 'condition', 'hidden', 'seasonal');
        };

        // Score : la Renommée des jeux cumulée (seuils du 14 décembre).
        $score = [
            [4, 'Score honorable', 500], [5, 'Score respectable', 1500], [6, 'Score imposant', 3000], [48, 'Score remarquable', 5000],
            [57, 'Score vénérable', 8000], [58, 'Score glorieux', 15000], [108, 'Score prestigieux', 25000], [135, 'Score triomphal', 40000],
            [158, 'Score vertigineux', 60000], [176, 'Score extraordinaire', 90000],
        ];
        $scoreRarity = [V::COMMUN, V::COMMUN, V::COMMUN, V::COMMUN, V::RARE, V::EPIQUE, V::EPIQUE, V::LEGENDAIRE, V::LEGENDAIRE, V::LEGENDAIRE];
        foreach ($score as $i => [$asset, $name, $min]) {
            $add('SCORE_' . ($i + 1), self::SCORE, $i + 1, $asset, $name, null, $scoreRarity[$i], ['type' => self::C_RENOWN_GAMES, 'min' => $min]);
        }

        // Kolizéum : les ligues des duels (PR 10c pour les gagner).
        $add('KOLI_BRONZE', self::KOLIZEUM, 1, 127, 'Bronze', null, V::COMMUN, ['type' => self::C_DUELS_PLAYED, 'min' => 1]);
        $add('KOLI_ARGENT', self::KOLIZEUM, 2, 128, 'Argent', null, V::COMMUN, ['type' => self::C_ELO_PEAK, 'min' => 1250]);
        $add('KOLI_OR', self::KOLIZEUM, 3, 129, 'Or', null, V::RARE, ['type' => self::C_ELO_PEAK, 'min' => 1350]);
        $add('KOLI_PLATINE', self::KOLIZEUM, 4, 130, 'Platine', null, V::RARE, ['type' => self::C_ELO_PEAK, 'min' => 1500]);
        $add('KOLI_DIAMANT', self::KOLIZEUM, 5, 131, 'Diamant', null, V::EPIQUE, ['type' => self::C_ELO_PEAK, 'min' => 1650]);
        $add('KOLI_LEGENDE', self::KOLIZEUM, 6, 132, 'Légende', null, V::LEGENDAIRE, ['type' => self::C_SEASON_DUEL_FIRST], false, true);

        // Gargandyas : le podium mensuel des jeux.
        $add('GARG_3', self::GARGANDYAS, 1, 168, 'À l\'échelle de Gargandyas - #3', null, V::EPIQUE, ['type' => self::C_SEASON_PODIUM, 'place' => 3], false, true);
        $add('GARG_2', self::GARGANDYAS, 2, 169, 'À l\'échelle de Gargandyas - #2', null, V::EPIQUE, ['type' => self::C_SEASON_PODIUM, 'place' => 2], false, true);
        $add('GARG_1', self::GARGANDYAS, 3, 170, 'À l\'échelle de Gargandyas - #1', null, V::LEGENDAIRE, ['type' => self::C_SEASON_PODIUM, 'place' => 1], false, true);

        // Omega : jours joués au total ; Songeur : jours joués d'affilée.
        $omega = [25, 50, 75, 125, 150, 175, 225, 250, 275, 325, 350, 375, 425, 450, 475];
        foreach ($omega as $i => $days) {
            $add('OMEGA_' . ($i + 1), self::OMEGA, $i + 1, 110 + $i, 'Omega ' . $days, null, self::thirds($i, count($omega)), ['type' => self::C_DAYS_PLAYED, 'min' => $days]);
        }
        $songeur = [3, 7, 14, 21, 30, 45, 60, 90, 120, 150, 200, 270, 365];
        foreach ($songeur as $i => $days) {
            $add('SONGEUR_' . ($i + 1), self::SONGEUR, $i + 1, 139 + $i, 'Songeur ' . ($i + 1), null, self::thirds($i, count($songeur)), ['type' => self::C_STREAK, 'min' => $days]);
        }

        // Entraide : sorties réalisées en aidant.
        $add('ENTRAIDE_1', self::ENTRAIDE, 1, 177, 'Recrue de guilde', null, V::COMMUN, ['type' => self::C_HELP_OUTINGS, 'min' => 1]);
        $add('ENTRAIDE_2', self::ENTRAIDE, 2, 178, 'Membre de guilde', null, V::RARE, ['type' => self::C_HELP_OUTINGS, 'min' => 10]);
        $add('ENTRAIDE_3', self::ENTRAIDE, 3, 179, 'Vétéran de guilde', 'Vétérane de guilde', V::EPIQUE, ['type' => self::C_HELP_OUTINGS, 'min' => 30]);
        $add('ENTRAIDE_4', self::ENTRAIDE, 4, 180, 'Héros de guilde', 'Héroïne de guilde', V::LEGENDAIRE, ['type' => self::C_HELP_OUTINGS, 'min' => 75]);

        // Hauts faits (certains cachés « ??? » tant qu'ils ne sont pas obtenus).
        $add('HF_SIX_DOFUS', self::HAUTS_FAITS, 1, 134, 'Six Dofus', null, V::EPIQUE, ['type' => self::C_SIX_DOFUS], true);
        $add('HF_DRACONIROS', self::HAUTS_FAITS, 2, 174, 'Draconiros', null, V::EPIQUE, ['type' => self::C_DRACONIROS]);
        $add('HF_ELIOCALYPSE', self::HAUTS_FAITS, 3, 159, 'Eliocalypse', null, V::LEGENDAIRE, ['type' => self::C_BEAT_TOP_ELO], true);
        $add('HF_PUITS_REVE', self::HAUTS_FAITS, 4, 171, 'Puits rêvé', null, V::RARE, ['type' => self::C_FREE_RANK, 'top' => 10]);
        $add('HF_PUITS_PARADOXAL', self::HAUTS_FAITS, 5, 172, 'Puits paradoxal', null, V::EPIQUE, ['type' => self::C_FREE_RANK, 'top' => 3]);
        $add('HF_PUITS_CAUCHEMARDESQUE', self::HAUTS_FAITS, 6, 173, 'Puits cauchemardesque', null, V::LEGENDAIRE, ['type' => self::C_FREE_RANK, 'top' => 1]);
        $sourceRarity = [V::RARE, V::RARE, V::EPIQUE, V::EPIQUE, V::EPIQUE, V::LEGENDAIRE, V::LEGENDAIRE];
        for ($n = 0; $n <= 6; $n++) {
            $add('HF_GARDIEN_' . $n, self::HAUTS_FAITS, 7 + $n, 187 + $n, 'Gardien de la Source - #' . $n, null, $sourceRarity[$n], ['type' => self::C_FEATS, 'min' => $n + 1], true);
        }

        // Saisonniers : les énigmes spéciales d'un événement (pas encore de règle en 10a).
        $add('SAISON_HALOUINE', self::SAISONNIER, 1, 126, 'Halouine', null, V::EPIQUE, ['type' => self::C_EVENT, 'event' => 'HALOUINE']);
        $add('SAISON_NOWEL', self::SAISONNIER, 2, 133, 'Nowel', null, V::EPIQUE, ['type' => self::C_EVENT, 'event' => 'NOWEL']);
        $add('SAISON_PWAK', self::SAISONNIER, 3, 136, 'Pwâk', null, V::EPIQUE, ['type' => self::C_EVENT, 'event' => 'PWAK']);

        // Les rangs d'ancienneté : un titre et, depuis le lot 11 (décision du 15 décembre 2026), un
        // ornement par rang, de plus en plus prestigieux, pour que chacun en ait un sans jouer. Ce
        // sont aussi ceux que la roue des membres montre par défaut (spec 11, § 4.5).
        $tier = 0;
        foreach (self::RANK_TITLES as $rank => [$f, $rarity]) {
            $add(self::rankCode($rank), self::RANG, ++$tier, self::RANK_ORNAMENTS[$rank], $rank, $f, $rarity, ['type' => self::C_RANK, 'rank' => $rank]);
        }

        // Les événements (lot 12) : le podium de chaque saison, et la fidélité (une fois par saison).
        $add(self::EVENTS_FIDELE, self::EVENEMENTS, 1, null, 'Fidèle des événements', null, V::RARE, ['type' => self::C_EVENT_PARTICIPATIONS, 'min' => self::EVENTS_FIDELE_MIN], false, true);
        $last = max($untilSeason ?? 0, (int) (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('Y'));
        for ($year = self::EVENTS_FIRST_SEASON, $tier = 1; $year <= $last; $year++) {
            foreach (self::eventSeasonCodes($year) as $place => $code) {
                $title = $place === 1 ? 'Champion des événements ' . $year : 'Podium des événements ' . $year;
                $add($code, self::EVENEMENTS, ++$tier, $place === 1 ? self::EVENTS_CHAMPION_ORNAMENT : self::EVENTS_PODIUM_ORNAMENTS[$place],
                    $title, $place === 1 ? 'Championne des événements ' . $year : null, $place === 1 ? V::LEGENDAIRE : V::EPIQUE,
                    ['type' => self::C_EVENT_SEASON_PLACE, 'season' => $year, 'place' => $place]);
            }
        }

        return $out;
    }

    /** Commun pour le premier tiers, Rare pour le deuxième, Épique jusqu'à l'avant-dernier, Légendaire au dernier. */
    public static function thirds(int $index, int $count): string
    {
        return match (true) {
            $index === $count - 1 => V::LEGENDAIRE,
            $index < (int) round($count / 3) => V::COMMUN,
            $index < (int) round(2 * $count / 3) => V::RARE,
            default => V::EPIQUE,
        };
    }

    /** Le code de la récompense d'un rang d'ancienneté (« Vétéran » → RANG_VETERAN). */
    /** @return array<int, string> les codes du podium d'une saison des événements, par place */
    public static function eventSeasonCodes(int $season): array
    {
        return [1 => 'EVT_CHAMPION_' . $season, 2 => 'EVT_PODIUM2_' . $season, 3 => 'EVT_PODIUM3_' . $season];
    }

    public static function rankCode(string $rank): string
    {
        return 'RANG_' . self::slug($rank);
    }

    private static function slug(string $name): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z]/', '', strtr($name, ['é' => 'e', 'è' => 'e', 'É' => 'E'])));
    }
}
