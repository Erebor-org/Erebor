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
