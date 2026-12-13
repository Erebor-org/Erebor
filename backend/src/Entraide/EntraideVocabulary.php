<?php

namespace App\Entraide;

use App\Member\HelpVocabulary;

/**
 * Les vocabulaires de l'entraide (spec 09, § 1), avec leurs libellés français. Le serveur refuse
 * tout code absent d'ici. Les créneaux reprennent les codes du profil (HelpVocabulary::SLOTS) ;
 * leurs heures sont fixées ici (décision du 13 décembre 2026, le lot 08 n'en avait pas).
 */
final class EntraideVocabulary
{
    public const DONJON = 'DONJON';
    public const METIER = 'METIER';
    public const QUETE = 'QUETE';
    public const AUTRE = 'AUTRE';
    public const TYPES = [
        self::DONJON => 'Donjon et succès',
        self::METIER => 'Métier',
        self::QUETE => 'Quête ou succès hors donjon',
        self::AUTRE => 'Autre activité',
    ];
    /** Le mot court des cartes et du salon Discord (« DONJON · Œil de Vortex »). */
    public const TYPE_SHORT = [
        self::DONJON => 'Donjon',
        self::METIER => 'Métier',
        self::QUETE => 'Quête',
        self::AUTRE => 'Autre activité',
    ];

    public const ACTIVITIES = [
        'KOLIZEUM' => 'Kolizéum',
        'PERCEPTEURS' => 'Percepteurs',
        'CHASSE' => 'Chasse au trésor',
        'ELEVAGE' => 'Élevage',
        'FARM' => 'Farm',
        'AUTRE' => 'Autre',
    ];

    public const TAG_SUCCES = 'SUCCES';
    public const TAG_PASSAGE = 'PASSAGE';
    private const LIGHT_TAGS = ['DECOUVERTE' => 'Découverte', 'RAPIDE' => 'Rapide', 'TRANQUILLE' => 'Tranquille'];
    public const TAGS = [
        self::DONJON => [
            'PASSAGE' => 'Passage (carry)',
            'MEME_NIVEAU' => 'Groupe de même niveau',
            'SUCCES' => 'Succès',
            'DECOUVERTE' => 'Découverte',
            'STRATEGIE' => 'Apprentissage de la stratégie',
            'FARM' => 'Farm (drop)',
            'TRANQUILLE' => 'Tranquille',
        ],
        self::METIER => [
            'CRAFT' => 'Craft d\'un objet',
            'FORGEMAGIE' => 'Forgemagie',
            'RESSOURCES' => 'Je fournis les ressources',
            'CONSEILS' => 'Conseils',
        ],
        self::QUETE => self::LIGHT_TAGS,
        self::AUTRE => self::LIGHT_TAGS,
    ];

    public const ACCEPTANCE_AUTO = 'AUTO';
    public const ACCEPTANCE_MANUAL = 'MANUELLE';
    public const ACCEPTANCES = [self::ACCEPTANCE_AUTO => 'Premiers inscrits', self::ACCEPTANCE_MANUAL => 'Je choisis'];

    public const WHEN_DATE = 'DATE';
    public const WHEN_ASAP = 'ASAP';
    public const WHEN_MODES = [self::WHEN_DATE, self::WHEN_ASAP];

    /** Statuts d'une demande. */
    public const STATUS_OPEN = 'OUVERTE';
    public const STATUS_COMPLETE = 'COMPLETE';
    public const STATUS_CLOSED = 'CLOSE';
    public const STATUS_EXPIRED = 'EXPIREE';
    public const ACTIVE_STATUSES = [self::STATUS_OPEN, self::STATUS_COMPLETE];
    public const STATUSES = [
        self::STATUS_OPEN => 'Ouverte',
        self::STATUS_COMPLETE => 'Complète',
        self::STATUS_CLOSED => 'Close',
        self::STATUS_EXPIRED => 'Terminée',
    ];

    /** Statuts d'une participation. */
    public const MEMBER_INVITED = 'INVITE';
    public const MEMBER_PENDING = 'EN_ATTENTE';
    public const MEMBER_ACCEPTED = 'ACCEPTE';
    public const MEMBER_REFUSED = 'REFUSE';
    public const MEMBER_WITHDRAWN = 'RETIRE';
    /** Une participation « active » : le membre attend, ou il est dans le groupe. */
    public const MEMBER_ACTIVE_STATUSES = [self::MEMBER_INVITED, self::MEMBER_PENDING, self::MEMBER_ACCEPTED];

    /** Motifs d'un retrait. */
    public const WITHDRAWN_MEMBER = 'MEMBRE';
    public const WITHDRAWN_AUTHOR = 'AUTEUR';
    public const WITHDRAWN_CONFLICT = 'CONFLIT_CRENEAU';
    public const WITHDRAWN_CLOSURE = 'CLOTURE';

    /** Créneaux, en heure de Paris : [heure de début, heure de fin) (décision du 13 déc. 2026). */
    public const SLOT_HOURS = [
        'NUIT' => [0, 6],
        'MATIN' => [6, 12],
        'APRES_MIDI' => [12, 18],
        'SOIR' => [18, 24],
    ];
    public const TONIGHT_SLOT = 'SOIR';

    /** Rappel en message privé : délais permis et délai par défaut. */
    public const REMINDER_MINUTES = [15, 30, 60];
    public const REMINDER_DEFAULT = 30;

    public const MAX_ACTIVE_PER_AUTHOR = 5;
    public const SLOTS_MIN = 1;
    public const SLOTS_MAX = 7;
    public const MAX_DAYS_AHEAD = 30;
    public const DATED_EXPIRY_HOURS = 4;
    public const ASAP_EXPIRY_DAYS = 7;
    public const MATCH_NOTIFICATION_LIMIT = 30;
    public const NOTIFICATION_RETENTION_DAYS = 30;
    public const DONE_VISIBLE_DAYS = 30;
    public const OBJECTIVE_MIN = 3;

    public static function isTag(string $type, string $code): bool
    {
        return isset(self::TAGS[$type][$code]);
    }

    public static function tagLabel(string $type, string $code): string
    {
        return self::TAGS[$type][$code] ?? $code;
    }

    /** Le créneau d'une heure de Paris (0 à 23). */
    public static function slotOfHour(int $hour): string
    {
        foreach (self::SLOT_HOURS as $slot => [$from, $to]) {
            if ($hour >= $from && $hour < $to) {
                return $slot;
            }
        }

        return 'NUIT';
    }

    /** @return string[] codes des créneaux, dans l'ordre du profil */
    public static function slots(): array
    {
        return array_keys(HelpVocabulary::SLOTS);
    }
}
