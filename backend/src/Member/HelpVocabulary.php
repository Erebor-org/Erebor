<?php

namespace App\Member;

/**
 * Les vocabulaires du profil d'entraide, avec leurs libellés français (spec 08, § 2).
 * Le serveur refuse tout code absent d'ici. Le front en garde une copie de lecture
 * (frontend/src/utils/helpVocabulary.js) : les codes font foi ici.
 */
final class HelpVocabulary
{
    public const ELEMENTS = ['TERRE' => 'Terre', 'FEU' => 'Feu', 'EAU' => 'Eau', 'AIR' => 'Air', 'NEUTRE' => 'Neutre'];

    public const VOICE = ['OUI' => 'Oui', 'PARFOIS' => 'Parfois', 'NON' => 'Non'];

    /** Les trois états d'un donjon : bleu ✓, or ★, rose loupe. */
    public const PARTANT = 'PARTANT';
    public const CARRY = 'CARRY';
    public const CHERCHE = 'CHERCHE';
    public const DUNGEON_STATUSES = [
        self::PARTANT => 'Partant pour y aller',
        self::CARRY => 'Je fais passer',
        self::CHERCHE => 'Je cherche',
    ];
    /** L'Expédition n'est possible qu'avec ces états. */
    public const EXPEDITION_STATUSES = [self::PARTANT, self::CARRY];

    /** Jours : 0 = lundi … 6 = dimanche. */
    public const DAYS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];
    public const SLOTS = ['MATIN' => 'Matin', 'APRES_MIDI' => 'Après-midi', 'SOIR' => 'Soir', 'NUIT' => 'Nuit'];

    private const HELP = [
        'DONJON' => 'Passage de donjon',
        'CRAFT' => 'Craft d\'objets',
        'FORGEMAGIE' => 'Forgemagie',
        'QUETES' => 'Quêtes',
        'SUCCES' => 'Succès',
        'ARCHI' => 'Archimonstres',
        'ELEVAGE' => 'Élevage',
        'KOLIZEUM' => 'Kolizéum',
        'CONSEILS' => 'Conseils de stuff',
        'KAMAS' => 'Bons plans kamas',
    ];

    public const TAGS = [
        'INTEREST' => [
            'PVM' => 'PvM et donjons',
            'QUETES' => 'Quêtes',
            'SUCCES' => 'Succès',
            'KOLIZEUM' => 'Kolizéum',
            'PVP' => 'PvP et percepteurs',
            'ELEVAGE' => 'Élevage',
            'FORGEMAGIE' => 'Forgemagie',
            'COMMERCE' => 'Commerce',
            'ARCHI' => 'Archimonstres',
            'SONGES' => 'Songes',
        ],
        'GROUP_ROLE' => [
            'TANK' => 'Tank',
            'SOIN' => 'Soin',
            'PROTECTION' => 'Protection',
            'PLACEMENT' => 'Placement',
            'RETRAIT' => 'Retrait et entrave',
            'DEGATS' => 'Dégâts',
        ],
        'LANGUAGE' => [
            'FR' => 'Français',
            'EN' => 'Anglais',
            'ES' => 'Espagnol',
            'DE' => 'Allemand',
            'PT' => 'Portugais',
            'IT' => 'Italien',
        ],
        'HELP_OFFER' => self::HELP,
        'HELP_NEED' => self::HELP,
    ];

    /** Les étapes du parcours, dans l'ordre. */
    public const STEP_CHARACTERS = 'characters';
    public const STEP_JOBS = 'jobs';
    public const STEP_CONTACT = 'contact';
    public const STEP_DUNGEONS = 'dungeons';
    public const STEP_INTERESTS = 'interests';
    public const STEP_HELP = 'help';
    public const STEPS = [self::STEP_CHARACTERS, self::STEP_JOBS, self::STEP_CONTACT, self::STEP_DUNGEONS, self::STEP_INTERESTS, self::STEP_HELP];
    public const REQUIRED_STEPS = [self::STEP_CHARACTERS, self::STEP_JOBS, self::STEP_CONTACT];

    /**
     * Un compte sans personnage relié n'a que le parcours réduit (décision du 11 décembre 2026) :
     * Contact (obligatoire), Envies et Entraide.
     */
    public const STEPS_WITHOUT_CHARACTER = [self::STEP_CONTACT, self::STEP_INTERESTS, self::STEP_HELP];
    public const REQUIRED_STEPS_WITHOUT_CHARACTER = [self::STEP_CONTACT];

    public const DOFUSBOOK_PREFIX = 'https://www.dofusbook.net/';
    public const LEVEL_MIN = 1;
    public const LEVEL_MAX = 200;

    public static function isTag(string $kind, string $code): bool
    {
        return isset(self::TAGS[$kind][$code]);
    }

    /** @return string[] */
    public static function steps(bool $hasCharacter): array
    {
        return $hasCharacter ? self::STEPS : self::STEPS_WITHOUT_CHARACTER;
    }

    /** @return string[] */
    public static function requiredSteps(bool $hasCharacter): array
    {
        return $hasCharacter ? self::REQUIRED_STEPS : self::REQUIRED_STEPS_WITHOUT_CHARACTER;
    }
}
