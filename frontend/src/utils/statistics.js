// Calculs de la page Statistiques (« Le recensement d'Erebor », spec 07), sans Vue : testables.
// Le serveur (GET /statistics) fournit les comptes ; ce fichier les met en forme pour l'affichage.
import { CLASS_KEYS, classKey, classLabel } from './classes';
import { classicRanks, formatDuration, formatRequiredDays } from './seniority';

const pad = (n) => String(n).padStart(2, '0');

/** Date locale au format AAAA-MM-JJ. */
export function isoDay(date) {
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** Les choix du filtre « Arrivés ». */
export const PERIODS = [
  { value: 'all', label: 'Depuis toujours' },
  { value: 12, label: '12 mois' },
  { value: 6, label: '6 mois' },
  { value: 3, label: '3 mois' },
  { value: 'custom', label: 'Dates…' },
];

/**
 * Bornes d'arrivée envoyées à l'API pour une période : { startDate, endDate } (AAAA-MM-JJ ou null).
 * « 12 mois » = arrivés depuis le même jour, 12 mois plus tôt.
 */
export function periodRange(period, custom = {}, today = new Date()) {
  if (period === 'custom') {
    return { startDate: custom.start || null, endDate: custom.end || null };
  }
  if (typeof period === 'number') {
    const start = new Date(today.getFullYear(), today.getMonth() - period, today.getDate());
    return { startDate: isoDay(start), endDate: null };
  }
  return { startDate: null, endDate: null };
}

const longDate = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' });
const shortDay = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });

function parseDay(value) {
  if (!value) return null;
  const [y, m, d] = value.slice(0, 10).split('-').map(Number);
  return new Date(y, m - 1, d);
}

/** « 10 décembre 2026 » (le 1er en toutes lettres : « 1er mars 2026 »). */
export function formatLongDate(value) {
  const date = value instanceof Date ? value : parseDay(value);
  if (!date) return '';
  return longDate.format(date).replace(/^1 /, '1er ');
}

/** Libellé de la puce « Arrivés : … ». */
export function periodChipLabel(period, custom = {}) {
  if (typeof period === 'number') return `Arrivés : ces ${period} derniers mois`;
  if (period !== 'custom') return '';
  const s = parseDay(custom.start);
  const e = parseDay(custom.end);
  if (s && e) return `Arrivés : du ${shortDay.format(s)} au ${shortDay.format(e)}`;
  if (s) return `Arrivés : depuis le ${shortDay.format(s)}`;
  if (e) return `Arrivés : jusqu'au ${shortDay.format(e)}`;
  return '';
}

/** Pourcentage entier (« 9 »), 0 si le total est nul. */
export function percent(value, total) {
  return total > 0 ? Math.round((100 * value) / total) : 0;
}

/** « 1,4 » : nombre à une décimale, à la française. */
export function decimal(value) {
  return (Math.round(value * 10) / 10).toLocaleString('fr-FR', { maximumFractionDigits: 1 });
}

export const plural = (n, one, many = `${one}s`) => `${n} ${n > 1 ? many : one}`;

/**
 * Les paliers d'ancienneté (rangs classiques, triés par seuil, même à 0) et les rangs de fonction.
 * Les comptes viennent de memberRolesDistribution (indexé par nom de rang).
 */
export function rankBreakdown(ranks, distribution = {}, total = 0) {
  const tiers = classicRanks(ranks).map((rank, index) => {
    const count = distribution[rank.name] || 0;
    return {
      id: rank.id,
      name: rank.name,
      index,
      rank,
      condition: index === 0 || rank.requiredDays <= 1 ? 'dès l’arrivée' : `à partir de ${formatRequiredDays(rank.requiredDays)}`,
      count,
      pct: percent(count, total),
    };
  });
  const classicIds = new Set(tiers.map((t) => t.id));
  const functions = (ranks || [])
    .filter((r) => !classicIds.has(r.id))
    .map((rank) => ({ id: rank.id, name: rank.name, rank, count: distribution[rank.name] || 0 }));
  return { tiers, functions };
}

/**
 * Les classes : les 20 connues (même à 0) plus toute classe inconnue présente, regroupées par clé
 * (« Iop » et « iop » ne font qu'une), triées par effectif puis par nom.
 */
export function classRows(classCounts = {}, total = 0) {
  const counts = new Map(CLASS_KEYS.map((k) => [k, 0]));
  for (const [name, count] of Object.entries(classCounts)) {
    const key = classKey(name) || name;
    counts.set(key, (counts.get(key) || 0) + count);
  }
  return [...counts.entries()]
    .map(([key, count]) => ({ key, label: classLabel(key), count, pct: percent(count, total) }))
    .sort((a, b) => b.count - a.count || a.label.localeCompare(b.label, 'fr'));
}

/** La classe la plus jouée et la plus rare (parmi celles qui ont au moins un membre). */
export function classExtremes(rows) {
  const present = rows.filter((r) => r.count > 0);
  if (!present.length) return { top: null, rare: null };
  return { top: present[0], rare: present.length > 1 ? present[present.length - 1] : null };
}

const TEAM_NAMES = ['Seul', 'Duo', 'Trio'];

/** La taille des équipes : B1 à B8 au moins (au-delà si besoin), avec un libellé humain. */
export function teamRows(bootyCounts = {}, total = 0) {
  const sizes = Object.keys(bootyCounts).map((k) => Number(k.replace(/^B/, ''))).filter(Number.isFinite);
  const max = Math.max(8, ...sizes);
  return Array.from({ length: max }, (_, i) => {
    const size = i + 1;
    const count = bootyCounts[`B${size}`] || 0;
    return { key: `B${size}`, size, label: TEAM_NAMES[i] || `Team de ${size}`, count, pct: percent(count, total) };
  });
}

/** Les recruteurs, dans l'ordre du serveur, avec leur position et leur part des recrues. */
export function recruiterRows(performance = {}) {
  const entries = Object.entries(performance).map(([pseudo, item]) => ({
    pseudo,
    id: item.id ?? null,
    class: item.class || '',
    count: typeof item === 'object' ? item.count : item,
  }));
  const total = entries.reduce((sum, e) => sum + e.count, 0);
  let position = 0;
  let previous = null;
  return entries.map((e, i) => {
    if (e.count !== previous) position = i + 1;
    previous = e.count;
    return { ...e, position, pct: percent(e.count, total) };
  });
}

/** Graduations « rondes » et entières d'un axe de 0 à au moins max : 12 → [0, 5, 10, 15]. */
export function niceTicks(max, target = 4) {
  if (!(max > 0)) return [0, 1];
  const raw = max / target;
  const magnitude = 10 ** Math.floor(Math.log10(raw));
  // Des effectifs : pas entier (1, 2, 5, 10, 20…).
  const step = Math.max(1, [1, 2, 5, 10].map((m) => m * magnitude).find((s) => s >= raw));
  const top = Math.ceil(max / step) * step;
  const ticks = [];
  for (let v = 0; v <= top; v += step) ticks.push(v);
  return ticks;
}

const monthShort = new Intl.DateTimeFormat('fr-FR', { month: 'short' });
const monthLong = new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' });

/**
 * Les 12 mois des arrivées et départs, prêts pour ColumnChart et la vue tableau.
 * departures = null : mois antérieur au journal (« pas encore suivi »).
 */
export function flowMonths(flows) {
  return (flows?.months || []).map((m) => {
    const date = parseDay(`${m.month}-01`);
    const net = m.departures === null ? null : m.arrivals - m.departures;
    return {
      key: m.month,
      label: monthShort.format(date),
      title: monthLong.format(date),
      arrivals: m.arrivals,
      departures: m.departures,
      net,
    };
  });
}

/** Totaux affichés dans la légende : les départs ne comptent que les mois suivis. */
export function flowTotals(months) {
  return {
    arrivals: months.reduce((s, m) => s + m.arrivals, 0),
    departures: months.reduce((s, m) => s + (m.departures ?? 0), 0),
    tracked: months.some((m) => m.departures !== null),
  };
}

/** « solde +3 », « solde −2 », « solde 0 ». */
export function signedNet(value) {
  if (value > 0) return `+${value}`;
  if (value < 0) return `−${Math.abs(value)}`;
  return '0';
}

/** Ancienneté médiane lisible (« 7 mois »), ou « — ». */
export function medianLabel(days) {
  return days === null || days === undefined ? '—' : formatDuration(days);
}
