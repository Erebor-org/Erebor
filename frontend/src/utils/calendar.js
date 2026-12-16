// Le calendrier des champs de date (ErDateField). Les valeurs sont des heures « murales » de Paris,
// au format des anciens champs natifs : « 2026-12-20 » ou « 2026-12-20T21:00 ». Aucun fuseau ici :
// on calcule en UTC pour que l'heure d'été du navigateur ne décale jamais un jour.

export const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
export const MONTHS_SHORT = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
export const WEEKDAYS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

const pad = (n) => String(n).padStart(2, '0');

/** « 2026-12-20T21:00 » → { y, m (1-12), d, h, mi } ; null si la valeur n'est pas une date. */
export function parseWall(value) {
  const m = /^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}))?/.exec(value ?? '');
  if (!m) return null;
  const [y, mo, d] = [Number(m[1]), Number(m[2]), Number(m[3])];
  const check = new Date(Date.UTC(y, mo - 1, d));
  if (check.getUTCMonth() !== mo - 1 || check.getUTCDate() !== d) return null;
  return { y, m: mo, d, h: m[4] !== undefined ? Number(m[4]) : null, mi: m[5] !== undefined ? Number(m[5]) : null };
}

export const dayKey = ({ y, m, d }) => `${y}-${pad(m)}-${pad(d)}`;

/** La valeur à renvoyer : une date seule, ou une date et une heure. */
export function wallValue(day, time = null) {
  return time ? `${dayKey(day)}T${pad(time.h)}:${pad(time.mi)}` : dayKey(day);
}

/** Le jour de la semaine, lundi = 0. */
const weekday = ({ y, m, d }) => (new Date(Date.UTC(y, m - 1, d)).getUTCDay() + 6) % 7;

export function addDays(day, n) {
  const t = new Date(Date.UTC(day.y, day.m - 1, day.d + n));
  return { y: t.getUTCFullYear(), m: t.getUTCMonth() + 1, d: t.getUTCDate() };
}

/** Même jour du mois précédent ou suivant, ramené au dernier jour si besoin (31 → 30). */
export function addMonths(day, n) {
  const first = new Date(Date.UTC(day.y, day.m - 1 + n, 1));
  const y = first.getUTCFullYear();
  const m = first.getUTCMonth() + 1;
  const last = new Date(Date.UTC(y, m, 0)).getUTCDate();
  return { y, m, d: Math.min(day.d, last) };
}

/** Les 6 semaines affichées pour un mois, du lundi au dimanche. */
export function monthGrid(y, m) {
  const start = addDays({ y, m, d: 1 }, -weekday({ y, m, d: 1 }));
  return Array.from({ length: 42 }, (_, i) => {
    const day = addDays(start, i);
    return { ...day, key: dayKey(day), inMonth: day.m === m };
  });
}

/** Comparaison de deux jours (« AAAA-MM-JJ » se compare comme du texte). */
export const compareDays = (a, b) => (dayKey(a) < dayKey(b) ? -1 : dayKey(a) > dayKey(b) ? 1 : 0);

/** Un jour hors des bornes min / max (valeurs au même format, l'heure est ignorée). */
export function outOfRange(day, min, max) {
  const lo = parseWall(min);
  const hi = parseWall(max);
  return Boolean((lo && compareDays(day, lo) < 0) || (hi && compareDays(day, hi) > 0));
}

/** « aujourd'hui » à Paris. */
export function todayParis(now = new Date()) {
  const parts = Object.fromEntries(
    new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Paris', year: 'numeric', month: '2-digit', day: '2-digit' })
      .formatToParts(now).map((p) => [p.type, p.value]),
  );
  return { y: Number(parts.year), m: Number(parts.month), d: Number(parts.day) };
}

export const timeText = ({ h, mi }) => `${h} h${mi ? ` ${pad(mi)}` : ''}`;

/** Le texte du champ : « sam. 20 déc. 2026 », suivi de « · 21 h » ou « · 21 h 30 ». */
export function fieldText(value) {
  const v = parseWall(value);
  if (!v) return '';
  const day = `${WEEKDAYS[weekday(v)].slice(0, 3)}. ${v.d} ${MONTHS_SHORT[v.m - 1]} ${v.y}`;
  return v.h !== null ? `${day} · ${timeText(v)}` : day;
}

/** Le nom complet d'un jour pour les lecteurs d'écran : « samedi 20 décembre 2026 ». */
export const dayLabel = (day) => `${WEEKDAYS[weekday(day)]} ${day.d} ${MONTHS[day.m - 1]} ${day.y}`;
