// Registre (page /membres) : préparation des membres, filtres et tri. Fonctions pures,
// partagées par la liste, le tableau, la fiche et la salle 3D (une seule liste filtrée).
import { classIcon, classKey, classLabel } from './classes';
import { seniorityDays, seniorityRankIndex } from './seniority';

/** Texte comparable : minuscules, sans accents ni espaces autour. */
export function normalize(value) {
  return (value || '').toString().normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
}

/** Les rangs de fonction, dans l'ordre du registre (décision de Damien, 15 décembre 2026). */
const FUNCTION_ORDER = ['vieux roi', 'main du roi', 'conseiller', 'enroleur', 'troubadour'];
const FUNCTION_ALIASES = { conseillere: 'conseiller', enroleuse: 'enroleur' };

/**
 * L'ordre des rangs du registre : la direction (Vieux roi, Main du roi, Conseiller), Enrôleur,
 * Troubadour, un autre rang de fonction éventuel, puis les rangs d'ancienneté du plus ancien
 * (Légende) au plus récent (Néophyte). Renvoie les noms, tels que l'API les donne.
 */
export function rankHierarchy(ranks) {
  const fnPos = (r) => {
    const key = normalize(r.name);
    const i = FUNCTION_ORDER.indexOf(FUNCTION_ALIASES[key] || key);
    return i < 0 ? FUNCTION_ORDER.length : i;
  };
  const weight = (r) => (isFunctionRank(r) ? [0, fnPos(r), 0] : [1, 0, -r.requiredDays]);
  return (ranks || []).slice()
    .sort((a, b) => {
      const [x, y] = [weight(a), weight(b)];
      return x[0] - y[0] || x[1] - y[1] || x[2] - y[2] || a.name.localeCompare(b.name, 'fr');
    })
    .map((r) => r.name);
}

/** Un rang de fonction : lead, ou sans seuil d'ancienneté (Enrôleur, Troubadour…). */
export function isFunctionRank(rank) {
  return !!rank && (rank.lead === true || rank.requiredDays === null || rank.requiredDays === undefined);
}

/**
 * Membre prêt à afficher à partir de la réponse de GET /characters/.
 * tiers : rangs d'ancienneté triés par seuil ; counts : { warnings: {id: n}, ghosts: {id: n} }.
 */
export function buildMember(c, tiers, counts = {}, today = new Date()) {
  const days = seniorityDays(c.createdAt, today);
  const tierIndex = seniorityRankIndex(days, tiers);
  const mules = (c.mules || []).map((m) => ({ ...m, classKey: classKey(m.class), classLabel: classLabel(m.class), icon: classIcon(m.class, m) }));
  return {
    id: c.id,
    pseudo: c.pseudo,
    ankamaPseudo: c.ankamaPseudo || '',
    classKey: classKey(c.class),
    classLabel: classLabel(c.class),
    sex: c.sex ?? null,
    icon: classIcon(c.class, c),
    createdAt: c.createdAt || null,
    days,
    tierIndex,
    tierName: tierIndex >= 0 ? tiers[tierIndex].name : null,
    rank: c.rank || null,
    title: isFunctionRank(c.rank) ? c.rank.name : null,
    recruiter: c.recruiter || null,
    // La couronne des champions du mois d'avant (spec 10.1, § 11), donnée par le serveur.
    crown: c.crown || null,
    mules,
    activeMules: mules.filter((m) => !m.isArchived),
    isArchived: !!c.isArchived,
    notes: c.notes,
    warnings: counts.warnings ? counts.warnings[c.id] || 0 : null,
    ghosts: counts.ghosts ? counts.ghosts[c.id] || 0 : null,
  };
}

export const DEFAULT_FILTERS = Object.freeze({
  q: '', cls: '', recruiter: '', tier: '', rank: '', from: '', to: '',
  mulesMin: null, mulesMax: null, warnMin: null, warnMax: null, ghostMin: null, ghostMax: null,
  withMules: false, warned: false, ghosted: false,
  sort: 'rank', reverse: false,
});

const isSet = (v) => v !== null && v !== undefined && v !== '';
const between = (value, min, max) => (!isSet(min) || value >= Number(min)) && (!isSet(max) || value <= Number(max));

/** Recherche : pseudo, mules actives, pseudo du recruteur, nom du rang (sans accents). */
export function matchesQuery(member, q, { withMules = true } = {}) {
  const needle = normalize(q);
  if (!needle) return true;
  if (normalize(member.pseudo).includes(needle)) return true;
  if (normalize(member.recruiter?.pseudo).includes(needle)) return true;
  if (normalize(member.rank?.name).includes(needle)) return true;
  return withMules && member.activeMules.some((m) => normalize(m.pseudo).includes(needle));
}

/** Filtre les membres. Les compteurs absents (null : pas le droit) ne filtrent rien. */
export function filterMembers(members, f) {
  return members.filter((m) => {
    if (!matchesQuery(m, f.q)) return false;
    if (f.cls && m.classKey !== f.cls) return false;
    if (f.recruiter && m.recruiter?.pseudo !== f.recruiter) return false;
    if (f.tier && m.tierName !== f.tier) return false;
    if (f.rank && m.rank?.name !== f.rank) return false;
    if (f.from && (!m.createdAt || m.createdAt < f.from)) return false;
    if (f.to && (!m.createdAt || m.createdAt > f.to)) return false; // dates AAAA-MM-JJ : borne incluse
    if (!between(m.activeMules.length, f.mulesMin, f.mulesMax)) return false;
    if (f.withMules && !m.activeMules.length) return false;
    if (m.warnings !== null) {
      if (!between(m.warnings, f.warnMin, f.warnMax)) return false;
      if (f.warned && !m.warnings) return false;
    }
    if (m.ghosts !== null) {
      if (!between(m.ghosts, f.ghostMin, f.ghostMax)) return false;
      if (f.ghosted && !m.ghosts) return false;
    }
    return true;
  });
}

/** Les tris proposés. warn et ghost ne sont offerts qu'à qui voit ces compteurs. */
export const SORTS = [
  { value: 'rank', label: 'Rang : direction, puis ancienneté' },
  { value: 'old', label: 'Plus anciens d’abord' },
  { value: 'new', label: 'Derniers arrivés d’abord' },
  { value: 'az', label: 'Pseudo, de A à Z' },
  { value: 'mules', label: 'Nombre de mules' },
  { value: 'recruiter', label: 'Recruteur' },
  { value: 'warn', label: 'Avertissements', needs: 'warnings' },
  { value: 'ghost', label: 'Signalements (veille)', needs: 'ghosts' },
];

const byPseudo = (a, b) => a.pseudo.localeCompare(b.pseudo, 'fr', { sensitivity: 'base' });

/**
 * Tri stable (départage par pseudo puis id). rankOrder : noms de rangs dans l'ordre du registre
 * (rankHierarchy) ; dans un même rang, les plus anciens d'abord.
 */
export function sortMembers(members, sort, reverse = false, rankOrder = []) {
  const date = (m) => m.createdAt || '9999-99-99';
  const rankPos = (m) => { const i = rankOrder.indexOf(m.rank?.name); return i < 0 ? rankOrder.length : i; };
  const cmp = {
    old: (a, b) => date(a).localeCompare(date(b)),
    new: (a, b) => date(b).localeCompare(date(a)),
    az: () => 0,
    mules: (a, b) => b.activeMules.length - a.activeMules.length,
    rank: (a, b) => rankPos(a) - rankPos(b) || date(a).localeCompare(date(b)),
    recruiter: (a, b) => (a.recruiter?.pseudo || '￿').localeCompare(b.recruiter?.pseudo || '￿', 'fr', { sensitivity: 'base' }),
    warn: (a, b) => (b.warnings || 0) - (a.warnings || 0),
    ghost: (a, b) => (b.ghosts || 0) - (a.ghosts || 0),
  }[sort] || (() => 0);
  const sorted = members.slice().sort((a, b) => cmp(a, b) || byPseudo(a, b) || a.id - b.id);
  return reverse ? sorted.reverse() : sorted;
}

const shortDate = (iso) => (iso ? iso.split('-').reverse().join('/') : '');

/** Puces des filtres actifs : [{ key, label }] (key = champ(s) à remettre à zéro). */
export function filterChips(f, { classLabelOf = classLabel } = {}) {
  const chips = [];
  const range = (min, max, name, keys) => {
    if (isSet(min) && isSet(max)) chips.push({ keys, label: `${name} : ${min} à ${max}` });
    else if (isSet(min)) chips.push({ keys, label: `${name} ≥ ${min}` });
    else if (isSet(max)) chips.push({ keys, label: `${name} ≤ ${max}` });
  };
  if (f.q) chips.push({ keys: ['q'], label: `« ${f.q} »` });
  if (f.tier) chips.push({ keys: ['tier'], label: `Palier : ${f.tier}` });
  if (f.cls) chips.push({ keys: ['cls'], label: `Classe : ${classLabelOf(f.cls)}` });
  if (f.recruiter) chips.push({ keys: ['recruiter'], label: `Recruté par ${f.recruiter}` });
  if (f.rank) chips.push({ keys: ['rank'], label: `Rang : ${f.rank}` });
  if (f.from && f.to) chips.push({ keys: ['from', 'to'], label: `Arrivée du ${shortDate(f.from)} au ${shortDate(f.to)}` });
  else if (f.from) chips.push({ keys: ['from'], label: `Arrivée depuis le ${shortDate(f.from)}` });
  else if (f.to) chips.push({ keys: ['to'], label: `Arrivée jusqu’au ${shortDate(f.to)}` });
  if (f.withMules) chips.push({ keys: ['withMules'], label: 'Avec mules' });
  range(f.mulesMin, f.mulesMax, 'Mules', ['mulesMin', 'mulesMax']);
  if (f.warned) chips.push({ keys: ['warned'], label: 'Avertis' });
  range(f.warnMin, f.warnMax, 'Avertissements', ['warnMin', 'warnMax']);
  if (f.ghosted) chips.push({ keys: ['ghosted'], label: 'Sous veille' });
  range(f.ghostMin, f.ghostMax, 'Signalements (veille)', ['ghostMin', 'ghostMax']);
  if (f.reverse) chips.push({ keys: ['reverse'], label: 'Ordre inversé' });
  return chips;
}

/**
 * Qui porte déjà ce pseudo dans le registre chargé ? Retour immédiat des formulaires ; le
 * serveur reste juge (409 à l'envoi, GET /characters/lookup pour l'enrôlement).
 * Renvoie { kind: 'character'|'mule', member, mule? } ou null. except : { character, mule } (ids).
 */
export function pseudoOwner(pseudo, members, except = {}) {
  const needle = (pseudo || '').trim().toLowerCase();
  if (!needle) return null;
  const same = (p) => (p || '').trim().toLowerCase() === needle;
  const character = members.find((m) => m.id !== except.character && same(m.pseudo));
  if (character) return { kind: 'character', member: character };
  for (const m of members) {
    const mule = m.mules.find((x) => x.id !== except.mule && same(x.pseudo));
    if (mule) return { kind: 'mule', member: m, mule };
  }
  return null;
}

/** Phrase d'erreur d'un pseudo déjà pris, ou '' s'il est libre. */
export function pseudoTakenText(owner) {
  if (!owner) return '';
  if (owner.kind === 'mule') return `Ce pseudo est déjà celui d’une mule de ${owner.member.pseudo}.`;
  return owner.member.isArchived
    ? `${owner.member.pseudo} a déjà été membre et a été archivé.`
    : `${owner.member.pseudo} est déjà dans le registre.`;
}
