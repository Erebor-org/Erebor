// Les vocabulaires du profil d'entraide (lot 08), copie de lecture de
// backend/src/Member/HelpVocabulary.php : les codes font foi côté serveur, qui refuse
// tout code inconnu. Ici, seulement les libellés et l'ordre d'affichage.

import { isStuffUrl } from './linkSites';

export const ELEMENTS = [
  { code: 'TERRE', label: 'Terre', color: 'var(--er-el-terre)' },
  { code: 'FEU', label: 'Feu', color: 'var(--er-el-feu)' },
  { code: 'EAU', label: 'Eau', color: 'var(--er-el-eau)' },
  { code: 'AIR', label: 'Air', color: 'var(--er-el-air)' },
  { code: 'NEUTRE', label: 'Neutre', color: 'var(--er-el-neutre)' },
];

export const VOICE = [
  { code: 'OUI', label: 'Oui' },
  { code: 'PARFOIS', label: 'Parfois' },
  { code: 'NON', label: 'Non' },
];

// Les trois états d'un donjon : bleu ✓ (le plus clair), or ★, rose loupe (le plus sombre).
export const DUNGEON_STATES = [
  {
    code: 'PARTANT',
    label: 'Partant pour y aller',
    short: 'Partant',
    icon: 'check',
    color: 'var(--er-state-partant)',
    definition: 'Je le connais et je veux bien venir en groupe.',
  },
  {
    code: 'CARRY',
    label: 'Je fais passer',
    short: 'Je fais passer',
    icon: 'star',
    color: 'var(--er-state-carry)',
    definition: 'Je peux y emmener d\'autres membres (carry).',
  },
  {
    code: 'CHERCHE',
    label: 'Je cherche',
    short: 'Je cherche',
    icon: 'search',
    color: 'var(--er-state-cherche)',
    definition: 'Je veux le faire et je cherche un groupe.',
  },
];

/** L'Expédition ne se coche qu'avec ces états (règle du serveur). */
export const EXPEDITION_STATES = ['PARTANT', 'CARRY'];

// Jours : 0 = lundi … 6 = dimanche.
export const DAYS = [
  { index: 0, short: 'Lun', letter: 'L', label: 'Lundi' },
  { index: 1, short: 'Mar', letter: 'M', label: 'Mardi' },
  { index: 2, short: 'Mer', letter: 'M', label: 'Mercredi' },
  { index: 3, short: 'Jeu', letter: 'J', label: 'Jeudi' },
  { index: 4, short: 'Ven', letter: 'V', label: 'Vendredi' },
  { index: 5, short: 'Sam', letter: 'S', label: 'Samedi' },
  { index: 6, short: 'Dim', letter: 'D', label: 'Dimanche' },
];

export const SLOTS = [
  { code: 'MATIN', label: 'Matin', short: 'Matin', hours: '8 h–12 h' },
  { code: 'APRES_MIDI', label: 'Après-midi', short: 'Aprèm', hours: '12 h–18 h' },
  { code: 'SOIR', label: 'Soir', short: 'Soir', hours: '18 h–23 h' },
  { code: 'NUIT', label: 'Nuit', short: 'Nuit', hours: 'après 23 h' },
];

const HELP = [
  { code: 'DONJON', label: 'Passage de donjon' },
  { code: 'CRAFT', label: 'Craft d\'objets' },
  { code: 'FORGEMAGIE', label: 'Forgemagie' },
  { code: 'QUETES', label: 'Quêtes' },
  { code: 'SUCCES', label: 'Succès' },
  { code: 'ARCHI', label: 'Archimonstres' },
  { code: 'ELEVAGE', label: 'Élevage' },
  { code: 'KOLIZEUM', label: 'Kolizéum' },
  { code: 'CONSEILS', label: 'Conseils de stuff' },
  { code: 'KAMAS', label: 'Bons plans kamas' },
];

export const TAGS = {
  INTEREST: [
    { code: 'PVM', label: 'PvM et donjons' },
    { code: 'QUETES', label: 'Quêtes' },
    { code: 'SUCCES', label: 'Succès' },
    { code: 'KOLIZEUM', label: 'Kolizéum' },
    { code: 'PVP', label: 'PvP et percepteurs' },
    { code: 'ELEVAGE', label: 'Élevage' },
    { code: 'FORGEMAGIE', label: 'Forgemagie' },
    { code: 'COMMERCE', label: 'Commerce' },
    { code: 'ARCHI', label: 'Archimonstres' },
    { code: 'SONGES', label: 'Songes' },
  ],
  GROUP_ROLE: [
    { code: 'TANK', label: 'Tank' },
    { code: 'SOIN', label: 'Soin' },
    { code: 'PROTECTION', label: 'Protection' },
    { code: 'PLACEMENT', label: 'Placement' },
    { code: 'RETRAIT', label: 'Retrait et entrave' },
    { code: 'DEGATS', label: 'Dégâts' },
  ],
  // Les langues s'affichent par leur code (FR, EN…), le nom complet en infobulle.
  LANGUAGE: [
    { code: 'FR', label: 'Français' },
    { code: 'EN', label: 'Anglais' },
    { code: 'ES', label: 'Espagnol' },
    { code: 'DE', label: 'Allemand' },
    { code: 'PT', label: 'Portugais' },
    { code: 'IT', label: 'Italien' },
  ],
  HELP_OFFER: HELP,
  HELP_NEED: HELP,
};

export const EMPTY_TAGS = () => Object.fromEntries(Object.keys(TAGS).map((k) => [k, []]));

export const JOB_CATEGORIES = [
  { code: 'RECOLTE', label: 'Récolte' },
  { code: 'ARTISANAT', label: 'Artisanat' },
  { code: 'FORGEMAGIE', label: 'Forgemagie' },
  { code: 'ELEVAGE', label: 'Élevage' },
];

export const LEVEL_SHORTCUTS = [50, 100, 150, 200];
export const LEVEL_MIN = 1;
export const LEVEL_MAX = 200;
export const NOTE_MAX = 500;

export const LEVEL_BANDS = [
  { key: 'all', label: 'Tous', min: null, max: null },
  { key: '1-50', label: '1–50', min: 1, max: 50 },
  { key: '51-100', label: '51–100', min: 51, max: 100 },
  { key: '101-150', label: '101–150', min: 101, max: 150 },
  { key: '151-190', label: '151–190', min: 151, max: 190 },
  { key: '191-200', label: '191–200', min: 191, max: 200 },
];

// Les étapes du parcours, dans l'ordre (backend : HelpVocabulary::STEPS). Un compte sans
// personnage relié n'a que Contact, Envies et Entraide : le serveur en donne la liste
// dans onboarding.steps, on n'affiche que celles-là.
export const STEPS = [
  { key: 'characters', label: 'Personnages joués', slug: 'personnages' },
  { key: 'jobs', label: 'Métiers', slug: 'metiers' },
  { key: 'contact', label: 'Contact et disponibilités', slug: 'contact' },
  { key: 'dungeons', label: 'Donjons', slug: 'donjons' },
  { key: 'interests', label: 'Envies et rôle', slug: 'envies' },
  { key: 'help', label: 'Entraide', slug: 'entraide' },
];

/** Libellé d'un code dans un vocabulaire, ou le code lui-même s'il est inconnu. */
export function labelOf(list, code) {
  return list.find((item) => item.code === code)?.label ?? code;
}

/**
 * Les étapes du parcours de ce compte, d'après onboarding (GET /user/profile ou /me/help-profile) :
 * [{key, label, slug, required, done}], dans l'ordre.
 */
export function journeySteps(onboarding) {
  const steps = onboarding?.steps ?? {};
  const required = onboarding?.required ?? [];
  return STEPS.filter((s) => s.key in steps).map((s) => ({
    ...s,
    required: required.includes(s.key),
    done: Boolean(steps[s.key]),
  }));
}

/** Les étapes obligatoires pas encore validées. */
export function missingRequired(onboarding) {
  return journeySteps(onboarding).filter((s) => s.required && !s.done);
}

/** Un donjon passe-t-il les filtres du parcours (tranche, zone, recherche) ? */
export function matchesDungeonFilters(dungeon, { band = 'all', areaId = null, query = '' } = {}) {
  const b = LEVEL_BANDS.find((x) => x.key === band);
  if (b && b.min !== null && (dungeon.level < b.min || dungeon.level > b.max)) return false;
  if (areaId !== null && areaId !== '' && dungeon.area?.id !== Number(areaId)) return false;
  const q = normalize(query);
  if (q) {
    const haystack = normalize([dungeon.name, dungeon.area?.name, dungeon.boss?.name].filter(Boolean).join(' '));
    if (!haystack.includes(q)) return false;
  }
  return true;
}

/** Minuscules sans accents, pour chercher « eternel » dans « Éternel ». */
export function normalize(text) {
  return (text || '').toString().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim();
}

export const slotKey = (day, slot) => `${day}:${slot}`;

/** Préréglages de la grille : soirs de semaine, ou le week-end (matin, après-midi et soir). */
export const AVAILABILITY_PRESETS = {
  weekdayEvenings: [0, 1, 2, 3, 4].map((day) => ({ day, slot: 'SOIR' })),
  weekend: [5, 6].flatMap((day) => ['MATIN', 'APRES_MIDI', 'SOIR'].map((slot) => ({ day, slot }))),
};

/** Ajoute des créneaux sans doublon, dans l'ordre jour puis moment. */
export function mergeSlots(current, added) {
  const seen = new Set(current.map((a) => slotKey(a.day, a.slot)));
  const result = [...current];
  for (const a of added) {
    if (!seen.has(slotKey(a.day, a.slot))) {
      seen.add(slotKey(a.day, a.slot));
      result.push({ day: a.day, slot: a.slot });
    }
  }
  const order = SLOTS.map((s) => s.code);
  return result.sort((a, b) => a.day - b.day || order.indexOf(a.slot) - order.indexOf(b.slot));
}

/** Un niveau saisi : entier de 1 à 200, sinon null. */
export function parseLevel(value) {
  const n = Number(String(value ?? '').trim());
  return Number.isInteger(n) && n >= LEVEL_MIN && n <= LEVEL_MAX ? n : null;
}

/** Lien Dofusbook valide (vide permis) : dofusbook.net ou d-bk.net (lot 08.1, voir linkSites.js). */
export function isDofusbookUrl(value) {
  const v = (value || '').trim();
  return v === '' || isStuffUrl(v);
}

/** Les donjons d'un profil, aplatis : Map dungeonId → {status, withExpedition}. */
export function dungeonStatusMap(dungeons) {
  const map = new Map();
  for (const state of DUNGEON_STATES) {
    for (const d of dungeons?.[state.code] ?? []) {
      map.set(d.id, { status: state.code, withExpedition: Boolean(d.withExpedition) });
    }
  }
  return map;
}
