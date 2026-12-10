// Mise en forme du tableau du recrutement (spec 07). Fonctions pures, testées dans
// utils/__tests__/recruitment.test.js. Les chiffres viennent tels quels de GET /recruitment/dashboard.
import { decimal, plural, signedNet } from './statistics';
import { milestoneLabel } from './plainLanguage';

const DAY = new Intl.DateTimeFormat('fr-FR', { day: 'numeric' });
const DAY_MONTH = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short' });
const WEEKDAY = new Intl.DateTimeFormat('fr-FR', { weekday: 'short', day: 'numeric', month: 'short' });
const MONTH_YEAR = new Intl.DateTimeFormat('fr-FR', { month: 'short', year: 'numeric' });

const parse = (ymd) => {
  const [y, m, d] = String(ymd).slice(0, 10).split('-').map(Number);
  return new Date(y, m - 1, d);
};
const capitalize = (s) => s.charAt(0).toUpperCase() + s.slice(1);

/** Le délai au-delà duquel un départ n'est plus « trop tôt » (2 mois, comme le classement). */
export const EARLY_DAYS = 61;

/** « Semaine 50 · du 7 au 13 déc. » ; « du 28 déc. au 3 janv. » si la semaine change de mois. */
export function weekTitle(week) {
  const start = parse(week.start);
  const end = parse(week.end);
  const n = Number(String(week.week).split('-W')[1]);
  const from = start.getMonth() === end.getMonth() ? DAY.format(start) : DAY_MONTH.format(start);
  return `Semaine ${n} · du ${from} au ${DAY_MONTH.format(end)}`;
}

/** « mar. 8 déc. » */
export function weekday(ymd) {
  return WEEKDAY.format(parse(ymd));
}

/** « 7 déc. » */
export function dayMonth(ymd) {
  return DAY_MONTH.format(parse(ymd));
}

/** « Nov. 2026 » */
export function monthYear(yyyyMm) {
  const [y, m] = yyyyMm.split('-').map(Number);
  return capitalize(MONTH_YEAR.format(new Date(y, m - 1, 1)));
}

/** Les lignes sous le chiffre des recrues de la semaine. */
export function weekCompare(week, restricted = false) {
  const lines = [`${signedNet(week.deltaPrevious ?? 0)} par rapport à la semaine d’avant`];
  if (restricted) {
    lines.push(`ta moyenne : ${decimal(week.average8 ?? 0)} par semaine`);
  } else if (week.deltaAverage8Percent != null) {
    lines.push(`${signedNet(week.deltaAverage8Percent)} % par rapport à la moyenne des 8 dernières semaines`);
  } else {
    lines.push('aucune recrue les 8 semaines d’avant');
  }
  return lines;
}

/** « 1er », « 4e » */
export const ordinal = (n) => (n === 1 ? '1er' : `${n}e`);

/** Le podium dans l'ordre d'affichage (2e, 1er, 3e), puis le reste de la liste. */
export function podium(entries = []) {
  const top = entries.slice(0, 3);
  const order = [top[1], top[0], top[2]].filter(Boolean);
  const medal = (e) => (e.position === 1 ? 'gold' : e.position === 2 ? 'silver' : 'bronze');
  return {
    steps: order.map((e) => ({ ...e, medal: medal(e), height: e === top[0] ? 'tall' : e === top[1] ? 'mid' : 'low' })),
    rest: entries.slice(3),
  };
}

/** Le texte d'un taux : { pct: '94 %', ratio: '29 / 31' } ou null si le délai n'est pas écoulé. */
export function rateParts(value) {
  if (!value?.n) return null;
  const rate = value.rate ?? Math.round((100 * value.retained) / value.n);
  return { rate, pct: `${rate} %`, ratio: `${value.retained} / ${value.n}` };
}

/** La bulle d'un taux : titre et lignes. */
export function rateTip(value, milestone) {
  const delay = milestoneLabel(milestone);
  if (!value?.n) {
    return { title: `Après ${delay}`, lines: [`Trop tôt : aucune recrue n’est encore arrivée depuis ${delay}.`] };
  }
  return {
    title: `Après ${delay}`,
    lines: [
      `${value.retained} ${value.retained > 1 ? 'sont restées' : 'est restée'} sur ${value.n}`,
      `recrues arrivées depuis plus de ${delay}`,
    ],
  };
}

/**
 * Intensité d'une case de la carte de chaleur : part de --er-chart-rate dans la case. Deux paliers
 * pour que le texte reste lisible (AA) : sous 50 %, de 12 à 46 % d'or avec le texte clair ; à
 * partir de 50 %, de 81 à 100 % d'or avec le texte sombre (ink). La teinte monte toujours avec le taux.
 */
export function heat(rate) {
  const r = Math.max(0, Math.min(100, rate ?? 0));
  if (r < 50) return { mix: Math.round(12 + 0.7 * r), ink: false };
  return { mix: Math.round(62 + 0.38 * r), ink: true };
}

/** Départs avant et après 2 mois, pour la légende de « Quand partent-ils ? ». */
export function departureSplit(buckets = []) {
  return buckets.reduce(
    (acc, b) => {
      if (isEarly(b)) acc.early += b.count;
      else acc.late += b.count;
      return acc;
    },
    { early: 0, late: 0 },
  );
}

/** Un départ de cette tranche est-il « trop tôt » (avant 2 mois) ? */
export const isEarly = (bucket) => (bucket.to ?? Infinity) < EARLY_DAYS;

/** Libellé court sous la colonne (« 1 à 2 sem. ») ; le libellé entier va dans la bulle. */
export const shortBucketLabel = (label) => label.replace(/semaines?/g, 'sem.');

/** « 26 départs sur 12 mois », « 3 départs depuis le début du suivi » */
export function departureHeadline(total, months) {
  return `${plural(total, 'départ')} ${months ? `sur ${months} mois` : 'depuis le début du suivi'}`;
}
