<?php

namespace App\Events;

/**
 * Les vocabulaires des événements de guilde (spec 12, § 2 et § 3), avec leurs libellés français.
 * Le serveur refuse tout code absent d'ici. Ajouter un type = une entrée de plus (colonne en chaîne).
 */
final class EventVocabulary
{
    public const QUIZ = 'QUIZ';
    public const SKIN = 'SKIN';
    public const TOURNOI = 'TOURNOI';
    public const LOTO = 'LOTO';
    public const ORIENTATION = 'ORIENTATION';
    public const AUTRE = 'AUTRE';
    public const TYPES = [
        self::QUIZ => 'Quiz',
        self::SKIN => 'Concours de skin',
        self::TOURNOI => 'Tournoi',
        self::LOTO => 'Loto Skeunk',
        self::ORIENTATION => 'Course d\'orientation',
        self::AUTRE => 'Autre',
    ];

    // Statut enregistré (§ 3).
    public const DRAFT = 'DRAFT';
    public const POLL = 'POLL';
    public const PUBLISHED = 'PUBLISHED';
    public const CLOSED = 'CLOSED';
    public const CANCELLED = 'CANCELLED';
    public const STATUSES = [self::DRAFT, self::POLL, self::PUBLISHED, self::CLOSED, self::CANCELLED];

    // Moment calculé (§ 3), jamais enregistré.
    public const M_POLL = 'POLL';
    public const M_OPEN = 'OPEN';
    public const M_CLOSED_REG = 'REGISTRATION_CLOSED';
    public const M_LIVE = 'LIVE';
    public const M_RESULTS_PENDING = 'RESULTS_PENDING';
    public const M_DONE = 'DONE';
    public const M_CANCELLED = 'CANCELLED';
    public const M_DRAFT = 'DRAFT';

    // Groupes de la page des événements.
    public const G_UPCOMING = 'upcoming';
    public const G_LIVE = 'live';
    public const G_DONE = 'done';

    // Inscription.
    public const REGISTERED = 'REGISTERED';
    public const WAITLIST = 'WAITLIST';
    public const WITHDRAWN = 'WITHDRAWN';

    // Participation (lot 12.1, spec 12.1 § 2).
    public const INDIVIDUAL = 'INDIVIDUAL';
    public const TEAM = 'TEAM';
    public const PARTICIPATIONS = [self::INDIVIDUAL, self::TEAM];
    public const FREE = 'FREE';
    public const DRAW = 'DRAW';
    public const FORMATIONS = [self::FREE, self::DRAW];
    public const TEAM_SIZE_MIN = 1;
    public const TEAM_SIZE_MAX = 8;
    public const TEAM_MIN_DEFAULT = 2;
    public const TEAM_MAX_DEFAULT = 4;
    public const TEAM_NAME_MAX = 40;

    // La course d'orientation (lot 12.2, spec 12.2 § 2 et § 3).
    public const CODE = 'CODE';
    public const HOLDER = 'HOLDER';
    public const MANAGER = 'MANAGER';
    public const VALIDATIONS = [self::CODE, self::HOLDER, self::MANAGER];
    public const LOG_CANCEL = 'CANCEL';
    public const LOG_ABANDON = 'ABANDON';
    public const LOG_MESSAGE = 'MESSAGE';
    public const COURSE_CHARACTER_MAX = 40;
    public const COURSE_PLACE_MAX = 120;
    public const COURSE_CLUE_MAX = 300;
    public const COURSE_ZONE_MAX = 120;
    public const COURSE_ANSWER_MAX = 500;
    public const COURSE_PASSWORD_MAX = 40;
    public const COURSE_MESSAGE_MAX = 200;
    public const COURSE_END_MESSAGE_MAX = 1500;
    public const COURSE_STEPS_MAX = 30;
    public const COURSE_COORD_MAX = 999;
    public const COURSE_AID_MAX_MIN = 120;
    public const COURSE_BACKUP_DEFAULT = 10;
    public const COURSE_ZONE_DEFAULT = 5;
    /** Les essais de mot de passe ratés permis par minute et par coureur (limiteur `course_code`). */
    public const COURSE_CODE_TRIES = 5;

    // Sondage de date.
    public const YES = 'YES';
    public const MAYBE = 'MAYBE';
    public const NO = 'NO';
    public const ANSWERS = [self::YES, self::MAYBE, self::NO];

    // Limites (§ 4 et § 8).
    public const TITLE_MAX = 120;
    public const THEME_MAX = 80;
    public const DESCRIPTION_MAX = 5000;
    public const LOCATION_MAX = 120;
    public const CANCEL_REASON_MAX = 200;
    public const POT_ITEMS_MAX = 300;
    public const POT_NOTE_MAX = 120;
    public const NOTE_MAX = 120;
    public const ITEMS_WON_MAX = 120;
    public const SKIN_TITLE_MAX = 60;
    public const PENALTY_REASON_MAX = 120;
    public const IDEA_MAX = 300;
    public const TYPE_POLL_QUESTION_MAX = 120;
    public const TYPE_OPTION_MAX = 60;
    public const PROSPECTION_MIN = 0;
    public const PROSPECTION_MAX = 2000;
    public const SKIN_VOTES_MIN = 1;
    public const SKIN_VOTES_MAX = 3;
    public const LOTO_RANGE_MAX = 200;
    public const PLACES_MAX = 10;

    /** Mots qu'un slug ne peut pas prendre (routes fixes de l'API et du front). */
    public const RESERVED_SLUGS = ['classement', 'gestion', 'ranking', 'next', 'type-polls', 'ideas'];

    /** La répartition proposée par défaut (§ 6) : 50, 30, 20 ; le loto : tout au gagnant. */
    public const DEFAULT_PRIZES = [1 => 50, 2 => 30, 3 => 20];
    public const LOTO_PRIZES = [1 => 100];
}
