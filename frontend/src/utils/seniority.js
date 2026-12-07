// Calculs d'ancienneté côté front (thème Royaume : RankList, RankStaircase, montagne).
// Même règle que le serveur (HomeDashboardQueries::myProgress) : le rang d'ancienneté
// est le rang classique au seuil (required_days) le plus haut atteint, avec au moins
// 1 jour d'ancienneté le jour de l'arrivée.

const DAY_MS = 24 * 60 * 60 * 1000;

/** Rangs classiques (non lead, avec un seuil), triés par seuil croissant. */
export function classicRanks(ranks) {
  return (ranks || [])
    .filter(r => !r.lead && r.requiredDays !== null && r.requiredDays !== undefined)
    .slice()
    .sort((a, b) => a.requiredDays - b.requiredDays);
}

/** Nombre de jours entre la date d'arrivée et aujourd'hui (dates calendaires, au moins 1). */
export function seniorityDays(recruitedAt, today = new Date()) {
  if (!recruitedAt) return null;
  const start = toUtcDay(recruitedAt);
  const end = toUtcDay(today);
  if (start === null || end === null) return null;
  return Math.max(1, Math.round((end - start) / DAY_MS));
}

/** Index du rang d'ancienneté dans la liste triée, ou -1 si aucun seuil n'est atteint. */
export function seniorityRankIndex(days, sortedRanks) {
  if (days === null || days === undefined) return -1;
  let index = -1;
  sortedRanks.forEach((r, i) => {
    if (days >= r.requiredDays) index = i;
  });
  return index;
}

/** Statut d'un palier par rapport au palier du membre : 'done' | 'current' | 'upcoming'. */
export function tierState(index, currentIndex) {
  if (currentIndex < 0) return 'upcoming';
  if (index < currentIndex) return 'done';
  if (index === currentIndex) return 'current';
  return 'upcoming';
}

/**
 * Condition courte d'un palier à partir de son seuil en jours :
 * 1 → « 1 jour », 14 → « 14 jours », 61 → « 2 mois », 365 → « 1 an », 547 → « 18 mois »,
 * 730 → « 2 ans », 912 → « 2 ans ½ ».
 */
export function formatRequiredDays(days) {
  if (days === null || days === undefined) return '';
  if (days < 30) return `${days} jour${days > 1 ? 's' : ''}`;
  if (days < 360) {
    const months = Math.max(1, Math.round(days / 30.44));
    return `${months} mois`;
  }
  const halfYears = Math.round(days / 182.625);
  const years = Math.floor(halfYears / 2);
  const half = halfYears % 2 === 1;
  if (!half) return `${years} an${years > 1 ? 's' : ''}`;
  if (years === 1) return '18 mois';
  return `${years} ans ½`;
}

/** Condition longue (« Après 4 mois dans la guilde. »), « Dès ton arrivée » pour le premier palier. */
export function longCondition(rank, index) {
  if (index === 0 || rank.requiredDays <= 1) return 'Dès ton arrivée dans la guilde.';
  return `Après ${formatRequiredDays(rank.requiredDays)} dans la guilde.`;
}

/**
 * Durée lisible en jours : « 43 jours », « 2 mois », « 7 mois et demi », « 1 an et 1 mois ».
 * Sert aux statuts « Dans … » et « Tu es ici depuis … ».
 */
export function formatDuration(days) {
  if (days === null || days === undefined) return '';
  const d = Math.max(0, Math.round(days));
  if (d < 60) return `${d} jour${d > 1 ? 's' : ''}`;
  const totalMonths = d / 30.44;
  if (totalMonths < 12) {
    const whole = Math.floor(totalMonths);
    const rest = totalMonths - whole;
    if (rest >= 0.375 && rest < 0.875) return `${whole} mois et demi`;
    return `${rest >= 0.875 ? whole + 1 : whole} mois`;
  }
  let years = Math.floor(totalMonths / 12);
  let months = Math.round(totalMonths - years * 12);
  if (months === 12) {
    years += 1;
    months = 0;
  }
  const y = `${years} an${years > 1 ? 's' : ''}`;
  return months ? `${y} et ${months} mois` : y;
}

/**
 * Statut affiché pour un palier : « Palier franchi », « Tu es ici depuis 6 mois »,
 * « Tu y seras dans 43 jours » (palier suivant), « Dans 7 mois et demi ».
 */
export function tierStatus(index, currentIndex, sortedRanks, days) {
  const state = tierState(index, currentIndex);
  if (state === 'done') return 'Palier franchi';
  if (days === null || days === undefined || currentIndex < 0) return longCondition(sortedRanks[index], index);
  const rank = sortedRanks[index];
  if (state === 'current') return `Tu es ici depuis ${formatDuration(days - rank.requiredDays)}`;
  const left = rank.requiredDays - days;
  if (index === currentIndex + 1) return `Tu y seras dans ${formatDuration(left)}`;
  return `Dans ${formatDuration(left)}`;
}

/** Pluriel simple d'un nom de rang (« Gardien » → « Gardiens », « Héro » → « Héros »). */
export function pluralRank(name) {
  if (!name) return '';
  return /[sx]$/i.test(name) ? name : `${name}s`;
}

function toUtcDay(value) {
  const date = value instanceof Date ? value : new Date(typeof value === 'string' && value.length === 10 ? `${value}T00:00:00` : value);
  if (Number.isNaN(date.getTime())) return null;
  return Date.UTC(date.getFullYear(), date.getMonth(), date.getDate());
}
