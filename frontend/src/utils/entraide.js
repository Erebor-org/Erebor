// Le vocabulaire de l'entraide (lot 09), recopié de App\Entraide\EntraideVocabulary : le serveur
// reste seul juge (il refuse un code inconnu), ce fichier ne sert qu'à afficher et à saisir.

export const TYPES = [
  { code: 'DONJON', label: 'Donjon et succès', short: 'Donjon', filter: 'Donjons', icon: 'dungeon', hint: 'Un passage, un groupe, des succès à tenter.', example: 'Ex. : les succès Duo et Liberté d’un donjon' },
  { code: 'METIER', label: 'Métier', short: 'Métier', filter: 'Métiers', icon: 'job', hint: 'Un craft, une forgemagie, des conseils.', example: 'Ex. : un exo PA sur une cape' },
  { code: 'QUETE', label: 'Quête ou succès hors donjon', short: 'Quête', filter: 'Quêtes', icon: 'quest', hint: 'Une quête, un succès de zone, un Dofus.', example: 'Ex. : la quête d’un Dofus' },
  { code: 'AUTRE', label: 'Autre activité', short: 'Autre activité', filter: 'Autres', icon: 'other', hint: 'Kolizéum, percepteurs, chasse au trésor…', example: 'Ex. : un koli 3 contre 3 ce soir' },
];

export const typeOf = (code) => TYPES.find((t) => t.code === code) || null;

export const ACTIVITIES = [
  { code: 'KOLIZEUM', label: 'Kolizéum' },
  { code: 'PERCEPTEURS', label: 'Percepteurs' },
  { code: 'CHASSE', label: 'Chasse au trésor' },
  { code: 'ELEVAGE', label: 'Élevage' },
  { code: 'FARM', label: 'Farm' },
  { code: 'AUTRE', label: 'Autre' },
];

const LIGHT_TAGS = [
  { code: 'DECOUVERTE', label: 'Découverte' },
  { code: 'RAPIDE', label: 'Rapide' },
  { code: 'TRANQUILLE', label: 'Tranquille' },
];

/** Les étiquettes de chaque type, dans l'ordre du serveur. */
export const TAGS = {
  DONJON: [
    { code: 'PASSAGE', label: 'Passage (carry)' },
    { code: 'MEME_NIVEAU', label: 'Groupe de même niveau' },
    { code: 'SUCCES', label: 'Succès' },
    { code: 'DECOUVERTE', label: 'Découverte' },
    { code: 'STRATEGIE', label: 'Apprentissage de la stratégie' },
    { code: 'FARM', label: 'Farm (drop)' },
    { code: 'TRANQUILLE', label: 'Tranquille' },
  ],
  METIER: [
    { code: 'CRAFT', label: 'Craft d’un objet' },
    { code: 'FORGEMAGIE', label: 'Forgemagie' },
    { code: 'RESSOURCES', label: 'Je fournis les ressources' },
    { code: 'CONSEILS', label: 'Conseils' },
  ],
  QUETE: LIGHT_TAGS,
  AUTRE: LIGHT_TAGS,
};
export const TAG_SUCCES = 'SUCCES';

export const ACCEPTANCES = [
  { code: 'AUTO', label: 'Premiers inscrits', hint: 'Les premiers inscrits entrent dans le groupe, jusqu’à ce qu’il soit complet.' },
  { code: 'MANUELLE', label: 'Je choisis', hint: 'Les inscriptions attendent ton accord. Tu acceptes ou refuses depuis ta demande.' },
];

/** Filtres « quand » du tableau (paramètre when de GET /help-requests). */
export const WHEN_FILTERS = [
  { code: 'ALL', label: 'Quand tu veux' },
  { code: 'TODAY', label: 'Aujourd’hui' },
  { code: 'WEEK', label: 'Cette semaine' },
  { code: 'ASAP', label: 'Dès que possible' },
];

export const SLOTS_MIN = 1;
export const SLOTS_MAX = 7;
export const MAX_ACTIVE_PER_AUTHOR = 5;
export const DESCRIPTION_MAX = 300;
export const OBJECTIVE_MIN = 3;
export const OBJECTIVE_MAX = 80;
export const ACHIEVEMENTS_MAX = 30;
export const DATED_EXPIRY_HOURS = 4;
export const ASAP_EXPIRY_DAYS = 7;
export const DAYS_SHOWN = 7;
export const CONFLICT_HOURS = 2;

export const MIN_LEVELS = [0, 100, 150, 190, 200];
export const JOB_LEVELS = [0, 60, 100, 150, 180, 200];
export const HOURS = ['10:00', '14:00', '17:00', '18:30', '20:00', '20:30', '21:00', '21:30', '22:00', '23:00'];

/** Les créneaux de disponibilité, par heure de Paris (App\Entraide\EntraideVocabulary::SLOT_HOURS). */
export function slotOfHour(hour) {
  if (hour < 6) return 'NUIT';
  if (hour < 12) return 'MATIN';
  if (hour < 18) return 'APRES_MIDI';
  return 'SOIR';
}

const SLOT_WORDS = { MATIN: 'matin', APRES_MIDI: 'après-midi', SOIR: 'soir', NUIT: 'nuit' };
const DAY_WORDS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
const DAY_SHORT = ['Lun.', 'Mar.', 'Mer.', 'Jeu.', 'Ven.', 'Sam.', 'Dim.'];
const MONTHS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

/** « jeudi soir » (jour 0 = lundi). */
export function slotLabel(day, slot) {
  return `${DAY_WORDS[day] ?? ''} ${SLOT_WORDS[slot] ?? ''}`.trim();
}

/** « 21 h », « 20 h 30 » depuis « 21:00 ». */
export function hourLabel(hhmm) {
  const [h, m] = String(hhmm).split(':').map(Number);
  return m ? `${h} h ${String(m).padStart(2, '0')}` : `${h} h`;
}

const PARIS = 'Europe/Paris';

/** La date et l'heure de Paris d'un instant : { year, month, day, hour, minute, weekday (0 = lundi) }. */
export function parisParts(date = new Date()) {
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-GB', {
    timeZone: PARIS, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', weekday: 'short', hourCycle: 'h23',
  }).formatToParts(date).map((p) => [p.type, p.value]));
  const weekday = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].indexOf(parts.weekday);
  return { year: +parts.year, month: +parts.month, day: +parts.day, hour: +parts.hour, minute: +parts.minute, weekday };
}

/**
 * Les jours proposés par l'assistant, à partir d'aujourd'hui (heure de Paris) :
 * [{ iso: '2026-12-17', weekday, short: 'Jeu.', number: 17, label: 'Jeudi 17 déc.' }].
 */
export function nextDays(now = new Date(), count = DAYS_SHOWN) {
  const today = parisParts(now);
  const days = [];
  for (let i = 0; i < count; i += 1) {
    const d = new Date(Date.UTC(today.year, today.month - 1, today.day + i, 12));
    const weekday = (d.getUTCDay() + 6) % 7;
    const iso = d.toISOString().slice(0, 10);
    const label = `${DAY_WORDS[weekday].charAt(0).toUpperCase()}${DAY_WORDS[weekday].slice(1)} ${d.getUTCDate()} ${MONTHS[d.getUTCMonth()]}`;
    days.push({ iso, weekday, short: DAY_SHORT[weekday], number: d.getUTCDate(), label, today: i === 0 });
  }
  return days;
}

/** Vrai si l'heure « HH:MM » d'aujourd'hui (Paris) est déjà passée. */
export function isPastToday(hhmm, now = new Date()) {
  const { hour, minute } = parisParts(now);
  const [h, m] = String(hhmm).split(':').map(Number);
  return h * 60 + m <= hour * 60 + minute;
}

/** « il y a 2 jours », « il y a 3 h », « à l'instant ». */
export function ago(iso, now = new Date()) {
  const minutes = Math.max(0, Math.round((now - new Date(iso)) / 60000));
  if (minutes < 1) return 'à l’instant';
  if (minutes < 60) return `il y a ${minutes} min`;
  const hours = Math.round(minutes / 60);
  if (hours < 24) return `il y a ${hours} h`;
  const days = Math.round(hours / 24);
  return days === 1 ? 'hier' : `il y a ${days} jours`;
}

/** « 1 place », « 3 places ». */
export const places = (n) => `${n} place${n > 1 ? 's' : ''}`;

/** « Pandawa 200 », « Pandawa », « Pandawa, niveau inconnu » selon ce que l'on sait. */
export function classLevel(className, level) {
  return [className, level ?? null].filter((v) => v !== null && v !== '').join(' ');
}

/** Le niveau minimum lisible : « 190 et plus », ou « Aucun ». */
export const minLevelLabel = (level) => (level > 0 ? `${level} et plus` : 'Aucun');

/** Les membres nommés dans une phrase : « Mirelune, Tisonne, Kaelith et 2 autres ». */
export function namesSentence(names, total) {
  const shown = names.slice(0, 3);
  const others = Math.max(0, total - shown.length);
  if (shown.length === 0) return '';
  if (others === 0) {
    return shown.length === 1 ? shown[0] : `${shown.slice(0, -1).join(', ')} et ${shown[shown.length - 1]}`;
  }
  return `${shown.join(', ')} et ${others} autre${others > 1 ? 's' : ''}`;
}

/** Normalisation pour les recherches (sans accents ni majuscules). */
export const fold = (text) => (text || '').toString().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

/**
 * Le préremplissage de l'assistant par l'adresse (depuis l'annuaire) :
 * ?type=METIER&job=27&jobLevel=150 ou ?dungeon=12&achievements=3,4&tag=PASSAGE&invite=12,34.
 */
export function prefillFromQuery(query = {}) {
  const ids = (value) => String(value || '').split(',').map(Number).filter((n) => Number.isInteger(n) && n > 0);
  const first = (value) => (Array.isArray(value) ? value[0] : value);
  const dungeonId = Number(first(query.dungeon)) || null;
  const jobId = Number(first(query.job)) || null;
  let type = TYPES.some((t) => t.code === first(query.type)) ? first(query.type) : null;
  if (!type && dungeonId) type = 'DONJON';
  if (!type && jobId) type = 'METIER';
  const tags = String(first(query.tag) || '').split(',').filter((code) => type && TAGS[type].some((t) => t.code === code));
  const jobLevel = Number(first(query.jobLevel));
  return {
    type,
    dungeonId: type === 'DONJON' ? dungeonId : null,
    achievementIds: type === 'DONJON' ? ids(first(query.achievements)) : [],
    jobId: type === 'METIER' ? jobId : null,
    jobMinLevel: JOB_LEVELS.includes(jobLevel) ? jobLevel : 0,
    tags,
    invite: ids(first(query.invite)).slice(0, SLOTS_MAX),
  };
}

/** Une journée de l'assistant depuis sa date « 2026-12-17 » (même forme que nextDays). */
export function dayOf(iso, now = new Date()) {
  const [y, m, d] = String(iso).split('-').map(Number);
  const date = new Date(Date.UTC(y, m - 1, d, 12));
  const weekday = (date.getUTCDay() + 6) % 7;
  const label = `${DAY_WORDS[weekday].charAt(0).toUpperCase()}${DAY_WORDS[weekday].slice(1)} ${d} ${MONTHS[m - 1]}`;
  return { iso, weekday, short: DAY_SHORT[weekday], number: d, label, today: iso === nextDays(now, 1)[0].iso };
}

/** La date et l'heure de Paris d'un instant ISO : { day: '2026-12-17', hour: '21:00' }. */
export function parisDayHour(isoDateTime) {
  const p = parisParts(new Date(isoDateTime));
  const pad = (n) => String(n).padStart(2, '0');
  return { day: `${p.year}-${pad(p.month)}-${pad(p.day)}`, hour: `${pad(p.hour)}:${pad(p.minute)}` };
}

/** Les filtres de moment de l'annuaire, et leur valeur dans l'adresse (?quand=). */
export const DIRECTORY_WHEN = [
  { code: 'ANY', label: 'Peu importe', query: null },
  { code: 'NOW', label: 'Maintenant', query: 'maintenant' },
  { code: 'TONIGHT', label: 'Ce soir', query: 'ce-soir' },
];

/** Ce que veulent dire « Maintenant » et « Ce soir » : { now: 'dimanche après-midi', tonight: 'dimanche soir' }. */
export function directoryMoments(now = new Date()) {
  const p = parisParts(now);
  return { now: slotLabel(p.weekday, slotOfHour(p.hour)), tonight: slotLabel(p.weekday, 'SOIR') };
}

/**
 * L'assistant prérempli pour inviter un membre (« + Nouvelle demande avec X ») : le donjon et le
 * succès, ou le métier et son niveau, quand l'annuaire les connaît.
 */
export function newRequestLink({ userId, dungeonId = null, achievementId = null, jobId = null, jobLevel = 0 } = {}) {
  const query = {};
  if (dungeonId) query.dungeon = String(dungeonId);
  if (dungeonId && achievementId) query.achievements = String(achievementId);
  if (!dungeonId && jobId) {
    query.job = String(jobId);
    if (jobLevel) query.jobLevel = String(jobLevel);
  }
  if (userId) query.invite = String(userId);
  return { path: '/entraide/poster', query };
}
