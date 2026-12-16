// L'équipe de « Construis ton équipe » (spec 11, §§ 5.2 à 5.5 et 5.7), en fonctions pures :
// chaque fonction rend un nouvel état, sans toucher à l'ancien. Le hasard n'entre pas ici : le
// composable (useTeamBuilder) tire la classe, le sexe et l'élément avec pickIndex, puis appelle
// applyDraw. Aucun personnage n'est donc choisi par ce fichier.
//
// L'état :
//   { size: 1..8, dupes, drawElement, goal: 'poly'|'farm', tier: 'leveling'|'lvl200',
//     pool: { mode: 'all'|'except'|'only', keys: [] },
//     slots: [{ cls, sex: 0|1, ei, pick: null|élément, chosen }], rerolls }
// Les places sont compactes : les classes choisies d'abord, puis les tirées ; les places vides
// sont au-delà de `slots.length`.
import { keepKnown } from '@/composables/useWheelSave';
import {
  ELEMENT_KEYS, TEAM_CLASSES, hasRole, isTeamClass, recommendedElements, TIERS,
} from '@/utils/classRoles';

export const SAVE_KEY = 'erebor.roues.equipe.v1';
/** L'ancienne roue des classes : ses classes retirées sont reprises une fois. */
export const OLD_SAVE_KEY = 'erebor.roues.classes.v1';
export const MIN_SIZE = 1;
export const MAX_SIZE = 8;
/** « But de l'équipe » : à partir de B6 seulement (§ 5.2). */
export const GOAL_FROM = 6;
export const POOL_MODES = ['all', 'except', 'only'];

/** Les tailles, de Solo à B8. */
export const SIZES = [
  { size: 1, label: 'Solo', team: 'Ton solo' },
  { size: 2, label: 'Duo', team: 'Ton duo' },
  { size: 3, label: 'Trio', team: 'Ton trio' },
  { size: 4, label: 'B4', team: 'Ta team B4' },
  { size: 5, label: 'B5', team: 'Ta team B5' },
  { size: 6, label: 'B6', team: 'Ta team B6' },
  { size: 7, label: 'B7', team: 'Ta team B7' },
  { size: 8, label: 'B8', team: 'Ta team B8' },
];
export const sizeLabel = (size) => SIZES[size - 1]?.label ?? `B${size}`;
export const teamTitle = (size) => SIZES[size - 1]?.team ?? `Ta team B${size}`;
/** « Ta B4 », « Ton duo », « Ton solo » (la barre de composition). */
export function teamShort(size) {
  if (size >= 4) return `Ta ${sizeLabel(size)}`;
  return SIZES[size - 1].team;
}

export function createTeam() {
  return {
    size: 4,
    dupes: false,
    drawElement: false,
    goal: 'poly',
    tier: 'leveling',
    pool: { mode: 'all', keys: [] },
    slots: [],
    rerolls: 0,
  };
}

const clampSize = (n) => Math.min(MAX_SIZE, Math.max(MIN_SIZE, Math.trunc(Number(n)) || MIN_SIZE));
export const chosenCount = (state) => state.slots.filter((s) => s.chosen).length;
export const isFull = (state) => state.slots.length >= state.size;
export const remaining = (state) => Math.max(0, state.size - state.slots.length);
const inTeam = (state, key, except = -1) => state.slots.some((s, i) => i !== except && s.cls === key);

/** Change la taille ; jamais sous le nombre de classes choisies. Une taille plus petite coupe par la fin. */
export function resize(state, size) {
  const next = Math.max(clampSize(size), chosenCount(state));
  return { ...state, size: next, slots: state.slots.slice(0, next) };
}

/** Ajoute une classe choisie, devant les classes tirées. Sans effet si l'équipe est pleine. */
export function addChosen(state, key, sex = 0) {
  if (!isTeamClass(key) || isFull(state)) return state;
  if (!state.dupes && inTeam(state, key)) return state;
  const at = chosenCount(state);
  const slots = [...state.slots];
  slots.splice(at, 0, { cls: key, sex: sex === 1 ? 1 : 0, ei: 0, pick: null, chosen: true });
  return { ...state, slots };
}

/** Retire une place (classe choisie ou tirée) ; les suivantes remontent. */
export function removeAt(state, index) {
  if (index < 0 || index >= state.slots.length) return state;
  return { ...state, slots: state.slots.filter((_, i) => i !== index) };
}

/** « Retirer tout ce qui a été tiré » : garde les classes choisies. */
export const clearDrawn = (state) => ({ ...state, slots: state.slots.filter((s) => s.chosen) });
/** « Tout vider ». */
export const clearAll = (state) => ({ ...state, slots: [] });

/** Les classes que le mode de l'étape 3 laisse sur la roue. */
function modeAllows(state, key) {
  const { mode, keys } = state.pool;
  if (mode === 'except') return !keys.includes(key);
  if (mode === 'only') return keys.includes(key);
  return true;
}

/**
 * Les classes sur la roue pour la prochaine place : celles du mode de l'étape 3, sans celles de
 * l'équipe (sauf avec les doublons). Dans l'ordre du jeu.
 */
export function drawPool(state) {
  return TEAM_CLASSES.filter((k) => modeAllows(state, k) && (state.dupes || !inTeam(state, k)));
}

/**
 * Les classes sur la roue pour relancer la place `index` : jamais sa classe actuelle, ni (sans
 * doublons) les autres classes de l'équipe. `role` oriente la relance (« parmi les classes Soin »).
 */
export function rerollPool(state, index, role = null) {
  const current = state.slots[index]?.cls;
  return TEAM_CLASSES.filter((k) => k !== current
    && modeAllows(state, k)
    && (state.dupes || !inTeam(state, k, index))
    && (!role || hasRole(k, role)));
}

/**
 * Place le résultat d'un tirage : à la suite (index = slots.length) ou à la place relancée, qui
 * compte alors une relance. Le choix d'élément à la main repart de zéro.
 */
export function applyDraw(state, index, key, { sex = 0, ei = 0 } = {}) {
  if (!isTeamClass(key)) return state;
  const slot = { cls: key, sex: sex === 1 ? 1 : 0, ei: Math.max(0, ei | 0), pick: null, chosen: false };
  if (index === state.slots.length) {
    if (isFull(state)) return state;
    return { ...state, slots: [...state.slots, slot] };
  }
  if (index < 0 || index > state.slots.length || state.slots[index].chosen) return state;
  const slots = [...state.slots];
  slots[index] = slot;
  return { ...state, slots, rerolls: state.rerolls + 1 };
}

/** Le bouton ♂/♀ (affichage seulement). */
export function toggleSex(state, index) {
  const slots = state.slots.map((s, i) => (i === index ? { ...s, sex: s.sex === 1 ? 0 : 1 } : s));
  return { ...state, slots };
}

/**
 * L'élément d'une place : `{ key, note }`. `note` vaut « ton choix », la note du palier, ou
 * « éléments à venir » quand la classe n'en a pas encore (key null).
 */
export function slotElement(slot, tier) {
  if (slot.pick) return { key: slot.pick, note: 'ton choix', picked: true };
  const list = recommendedElements(slot.cls, tier);
  if (!list.length) return { key: null, note: 'éléments à venir', picked: false };
  return { key: list[slot.ei % list.length], note: TIERS[tier]?.note ?? '', picked: false };
}

/** Un clic sur l'élément : le suivant (Terre, Feu, Eau, Air, Multi), marqué « ton choix ». */
export function cycleElement(state, index) {
  const slot = state.slots[index];
  if (!slot) return state;
  const current = slotElement(slot, state.tier).key;
  const next = ELEMENT_KEYS[(ELEMENT_KEYS.indexOf(current) + 1) % ELEMENT_KEYS.length];
  const slots = state.slots.map((s, i) => (i === index ? { ...s, pick: next } : s));
  return { ...state, slots };
}

export const setTier = (state, tier) => (TIERS[tier] ? { ...state, tier } : state);

/** Les doublons : les décocher retire les classes tirées en double (la première reste). */
export function setDupes(state, on) {
  if (on) return { ...state, dupes: true };
  const seen = new Set();
  const slots = state.slots.filter((s) => {
    if (seen.has(s.cls) && !s.chosen) return false;
    seen.add(s.cls);
    return true;
  });
  return { ...state, dupes: false, slots };
}

/** Le mode de l'étape 3 ; ses classes sont gardées d'un mode à l'autre sauf en « Toutes ». */
export function setPoolMode(state, mode) {
  if (!POOL_MODES.includes(mode) || mode === state.pool.mode) return state;
  return { ...state, pool: { mode, keys: mode === 'all' ? [] : (state.pool.mode === 'all' ? [] : state.pool.keys) } };
}

/** Un clic sur une classe de la grille de l'étape 3. */
export function togglePoolKey(state, key) {
  if (state.pool.mode === 'all' || !isTeamClass(key)) return state;
  const keys = state.pool.keys.includes(key) ? state.pool.keys.filter((k) => k !== key) : [...state.pool.keys, key];
  return { ...state, pool: { ...state.pool, keys } };
}

/** Raccourci « les classes qui apportent : Soin » (mode Seulement…) : toutes celles du rôle, hors équipe. */
export function addRoleToPool(state, role) {
  if (state.pool.mode !== 'only') return state;
  const add = TEAM_CLASSES.filter((k) => hasRole(k, role) && (state.dupes || !inTeam(state, k)));
  const keys = [...state.pool.keys, ...add.filter((k) => !state.pool.keys.includes(k))];
  return { ...state, pool: { ...state.pool, keys } };
}

/** La sauvegarde est relue avec méfiance (JSON d'un autre appareil, d'une autre version). */
export function sanitizeTeamSave(raw) {
  const base = createTeam();
  const size = clampSize(raw?.size ?? base.size);
  const dupes = raw?.dupes === true;
  const seen = new Set();
  const slots = (Array.isArray(raw?.slots) ? raw.slots : [])
    .filter((s) => s && isTeamClass(s.cls))
    .map((s) => ({
      cls: s.cls,
      sex: s.sex === 1 ? 1 : 0,
      ei: Number.isInteger(s.ei) && s.ei >= 0 && s.ei < 8 ? s.ei : 0,
      pick: ELEMENT_KEYS.includes(s.pick) ? s.pick : null,
      chosen: s.chosen === true,
    }))
    .filter((s) => {
      if (dupes) return true;
      if (seen.has(s.cls)) return false;
      seen.add(s.cls);
      return true;
    });
  // Les classes choisies devant, puis les tirées, dans leur ordre.
  const ordered = [...slots.filter((s) => s.chosen), ...slots.filter((s) => !s.chosen)];
  const finalSize = Math.max(size, Math.min(MAX_SIZE, ordered.filter((s) => s.chosen).length));
  const mode = POOL_MODES.includes(raw?.pool?.mode) ? raw.pool.mode : 'all';
  return {
    size: finalSize,
    dupes,
    drawElement: raw?.drawElement === true,
    goal: raw?.goal === 'farm' ? 'farm' : 'poly',
    tier: TIERS[raw?.tier] ? raw.tier : 'leveling',
    pool: { mode, keys: mode === 'all' ? [] : keepKnown(raw?.pool?.keys, new Set(TEAM_CLASSES)) },
    slots: ordered.slice(0, finalSize),
    rerolls: Number.isInteger(raw?.rerolls) && raw.rerolls >= 0 ? raw.rerolls : 0,
  };
}

/** Reprise de l'ancienne roue des classes : ses classes retirées deviennent « Toutes, sauf… ». */
export function fromOldClassSave(raw) {
  const off = keepKnown(raw?.off, new Set(TEAM_CLASSES));
  if (!off.length) return null;
  return { ...createTeam(), pool: { mode: 'except', keys: off } };
}
