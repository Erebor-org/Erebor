<?php

namespace App\Taverne;

/**
 * Le vocabulaire de la Taverne (spec 10, § 1) : jeux, modes, niveaux, statuts, classements,
 * raretés, types de monstre. Les libellés sont ceux de l'interface.
 */
final class TaverneVocabulary
{
    // Jeux solo
    public const DOFUSDLE = 'DOFUSDLE';
    public const SORTDLE = 'SORTDLE';
    public const FRAGMENT = 'FRAGMENT';
    public const PANOPLIE = 'PANOPLIE';
    public const ARTISAN = 'ARTISAN';
    public const EREBORDLE = 'EREBORDLE';
    public const AVIS = 'AVIS';

    // Duels (PR 10c)
    public const MELEE = 'MELEE';
    public const ZONE = 'ZONE';

    public const GAME_LABELS = [
        self::DOFUSDLE => 'Dofusdle',
        self::SORTDLE => 'Sortdle',
        self::FRAGMENT => 'Fragment',
        self::PANOPLIE => 'Panoplie',
        self::ARTISAN => 'Chaîne d\'artisan',
        self::EREBORDLE => 'Erebordle',
        self::AVIS => 'Avis de recherche',
        self::MELEE => 'Mêlée de sorts',
        self::ZONE => 'Chaîne de zone',
    ];

    /** Les jeux du jour, dans l'ordre d'affichage. */
    public const DAILY_GAMES = [self::DOFUSDLE, self::SORTDLE, self::FRAGMENT, self::PANOPLIE, self::ARTISAN, self::EREBORDLE, self::AVIS];

    public const DUEL_GAMES = [self::MELEE, self::ZONE];

    // Modes
    public const MODE_DAILY = 'DAILY';
    public const MODE_FREE = 'FREE';

    // Niveaux de Dofusdle ; NORMAL est aussi le niveau unique des autres jeux du jour.
    public const LEVEL_NORMAL = 'NORMAL';
    public const LEVEL_EXPERT = 'EXPERT';

    /** Les énigmes du jour de chaque jeu (Dofusdle en a deux). */
    public const DAILY_LEVELS = [
        self::DOFUSDLE => [self::LEVEL_NORMAL, self::LEVEL_EXPERT],
        self::EREBORDLE => [self::LEVEL_NORMAL],
    ];

    // Difficultés du mode libre des autres jeux
    public const DIFF_FACILE = 'FACILE';
    public const DIFF_DIFFICILE = 'DIFFICILE';
    public const DIFF_EXPERT = 'EXPERT';

    // Statuts d'une partie
    public const STATUS_PLAYING = 'EN_COURS';
    public const STATUS_WON = 'GAGNEE';
    public const STATUS_LOST = 'PERDUE';
    public const STATUS_GAVE_UP = 'ABANDON';
    public const FINISHED = [self::STATUS_WON, self::STATUS_LOST, self::STATUS_GAVE_UP];

    // Classements et périodes
    public const LADDER_GAMES = 'JEUX';
    public const LADDER_HELP = 'ENTRAIDE';
    public const LADDER_DUELS = 'DUELS';
    public const LADDER_FREE = 'LIBRE';
    public const PERIOD_DAY = 'JOUR';
    public const PERIOD_SEASON = 'SAISON';
    public const PERIOD_ALL = 'TOUJOURS';

    // Sources de la Renommée
    public const SOURCE_DAILY = 'DAILY';
    public const SOURCE_X2 = 'X2';
    public const SOURCE_DUEL = 'DUEL';
    public const SOURCE_OUTING = 'SORTIE';

    // Raretés, de la plus commune à la plus rare
    public const COMMUN = 'COMMUN';
    public const RARE = 'RARE';
    public const EPIQUE = 'EPIQUE';
    public const LEGENDAIRE = 'LEGENDAIRE';
    public const RARITIES = [self::COMMUN, self::RARE, self::EPIQUE, self::LEGENDAIRE];
    public const RARITY_LABELS = [self::COMMUN => 'Commun', self::RARE => 'Rare', self::EPIQUE => 'Épique', self::LEGENDAIRE => 'Légendaire'];

    // Types de monstre (Dofusdle, Avis de recherche)
    public const MONSTER_ARCHI = 'ARCHI';
    public const MONSTER_AVIS = 'AVIS';
    public const MONSTER_BOSS = 'BOSS';
    public const MONSTER_QUETE = 'QUETE';
    public const MONSTER_MONSTRE = 'MONSTRE';
    public const MONSTER_TYPES = [
        self::MONSTER_ARCHI => 'Archimonstre',
        self::MONSTER_AVIS => 'Avis de recherche',
        self::MONSTER_BOSS => 'Boss de donjon',
        self::MONSTER_QUETE => 'Monstre de quête',
        self::MONSTER_MONSTRE => 'Monstre',
    ];

    /**
     * L'Avis de recherche : les monstres recherchés seulement, en énigme, en suggestion et en essai
     * (décision du 16 décembre 2026). Fragment : les boss (plus les classes).
     */
    public const AVIS_POOL = [self::MONSTER_AVIS];
    public const FRAGMENT_MONSTERS = [self::MONSTER_BOSS];

    /**
     * Les seuls monstres qui tombent en énigme de Dofusdle (du jour ou du mode libre), aux deux
     * niveaux : les boss de donjon (décision du 15 décembre 2026). Les essais restent ouverts au
     * vivier de chaque niveau (DOFUSDLE_POOLS : Expert garde tout le bestiaire, décision du
     * 16 décembre).
     */
    public const DRAWN_MONSTERS = [self::MONSTER_BOSS];

    /** Les monstres acceptés en essai à chaque niveau de Dofusdle (les cibles : DRAWN_MONSTERS). */
    public const DOFUSDLE_POOLS = [
        self::LEVEL_NORMAL => [self::MONSTER_BOSS],
        self::LEVEL_EXPERT => [self::MONSTER_ARCHI, self::MONSTER_AVIS, self::MONSTER_BOSS, self::MONSTER_QUETE, self::MONSTER_MONSTRE],
    ];

    public static function isRareOrMore(string $rarity): bool
    {
        return array_search($rarity, self::RARITIES, true) >= 1;
    }
}
