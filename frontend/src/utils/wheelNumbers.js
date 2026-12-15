// La roue des nombres (spec 11, § 6) : les bornes (entiers de 0 à 9999), la validation de la
// plage (200 nombres au plus), les raccourcis et les textes.
export const BOUND_MIN = 0;
export const BOUND_MAX = 9999;
export const MAX_COUNT = 200;
export const DEFAULT_RANGE = { min: 6, max: 30 };
export const HISTORY_SIZE = 8;
/** Au-delà, la roue n'écrit plus les nombres (seuil des libellés de wheelFace). */
export const LABEL_LIMIT = 48;

export const PRESETS = [
  { min: 1, max: 6, label: '1 à 6' },
  { min: 1, max: 10, label: '1 à 10' },
  { min: 1, max: 20, label: '1 à 20' },
  { min: 1, max: 100, label: '1 à 100' },
];

/** Une borne saisie : entier de 0 à 9999 ; une saisie vide ou illisible garde `previous`. */
export function clampBound(value, previous = 0) {
  if (value === '' || value === null || value === undefined) return previous;
  const n = Number(value);
  if (!Number.isFinite(n)) return previous;
  return Math.max(BOUND_MIN, Math.min(BOUND_MAX, Math.round(n)));
}

/** Le message d'erreur de la plage, ou '' si elle est bonne. */
export function rangeError(min, max) {
  if (min >= max) return 'La borne « À » doit être plus grande que « De ».';
  const count = max - min + 1;
  if (count > MAX_COUNT) return `La roue prend ${MAX_COUNT} nombres au plus (ici ${count}).`;
  return '';
}

/** Les nombres de la plage, bornes comprises ([] si elle est fausse). */
export function numbersIn(min, max) {
  if (rangeError(min, max)) return [];
  return Array.from({ length: max - min + 1 }, (_, i) => min + i);
}

export function numberSegment(n) {
  return { key: n, label: String(n) };
}

export function rangeHelp(count) {
  return count > LABEL_LIMIT
    ? `Au-delà de ${LABEL_LIMIT} nombres, la roue n’écrit plus chaque nombre : le bandeau « Sous le pointeur » prend le relais.`
    : `Chaque nombre a exactement la même chance. Jusqu’à ${MAX_COUNT} nombres.`;
}

/** La ligne d'état sous la roue (le résultat y est annoncé). */
export function numberStatus({ min, max, error, spinning, result }) {
  if (spinning) return 'La roue tourne…';
  if (error) return 'Corrige la plage pour lancer la roue.';
  if (result) return `Nombre tiré : ${result.item.key}`;
  return `De ${min} à ${max}, bornes comprises`;
}
