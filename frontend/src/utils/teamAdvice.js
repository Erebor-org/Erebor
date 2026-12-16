// Les conseils pour une équipe (spec 11, §§ 5.6 et 5.7). Des règles DÉCLARATIVES : un
// identifiant, un type (synergie, vigilance, information), une condition sur les classes, la
// taille ou le but, un texte, et une source. On n'invente aucun conseil : une règle sans source
// n'entre pas dans ce fichier.
//
// Les sources sont citées par leur nom, sans lien (décision de Damien, 16 décembre 2026). Les
// textes sont écrits avec nos mots.
//
// Les conseils de la table ronde se rangent ici, avec la même forme et la source
// « Conseil de la table ronde » (une page d'administration viendra plus tard, § 10).
import { ELEMENTS, rolesOf, starsOf } from '@/utils/classRoles';
import { classLabel } from '@/utils/classes';
import { joinFr, teamDifficulty } from '@/utils/teamReport';
import { slotElement } from '@/utils/teamState';

/** Le nombre de conseils affichés, au plus. */
export const MAX_ADVICE = 8;

export const ADVICE_TYPES = {
  synergie: { label: 'Synergie', icon: '✓' },
  vigilance: { label: 'Vigilance', icon: '!' },
  info: { label: 'Information', icon: 'i' },
};

const SRC = {
  duo: { label: 'Breakflip, « Choisir son duo de classe »' },
  classe: { label: 'Breakflip, « Comment choisir sa classe »' },
  etoiles: { label: 'Étoiles de complexité du jeu' },
  team4: { label: 'Huzounet, « La team de 4 »' },
  elements: { label: 'Huzounet, « Les éléments des classes »' },
  tier4: { label: 'Huzounet, tierlist « Team de 4 » (Dofus 2.73 : à revoir à chaque grosse mise à jour)' },
  team8: { label: 'Huzounet, « Les teams de 8 »' },
};

const PLACEURS = ['pandawa', 'xelor', 'eliotrope'];
const RALENTISSEURS = ['enutrof', 'sadida'];
const TENEURS = ['feca', 'zobal', 'pandawa'];
const COGNEURS = ['iop', 'sacrieur', 'ouginak', 'ecaflip'];
const SOLITAIRES = ['ouginak', 'xelor', 'huppermage', 'sram'];
const DE_GROUPE = ['roublard', 'pandawa', 'eliotrope', 'zobal', 'eniripsa'];
const AUTONOMES = ['sram', 'ouginak', 'xelor', 'huppermage'];
// Le modèle de B4 (§ 5.7).
const PLACEUR_TANK = ['pandawa', 'sacrieur', 'zobal', 'forgelance', 'feca'];
const SOUTIEN = ['eniripsa', 'enutrof', 'osamodas', 'sadida', 'steamer', 'ecaflip'];
const GROS_DPT = ['cra', 'sadida', 'iop', 'sram', 'xelor', 'roublard'];
const isGrosDpt = (k) => rolesOf(k)[0] === 'degats' || GROS_DPT.includes(k);
// Les classes de mêlée, pour le repère d'archétype.
const MELEE = ['iop', 'sacrieur', 'ouginak', 'zobal', 'pandawa', 'forgelance', 'ecaflip', 'feca'];

const L = classLabel;
const firstIn = (classes, list) => list.find((k) => classes.includes(k));
const allIn = (classes, list) => list.filter((k) => classes.includes(k));

/**
 * Le modèle de B4 : un placeur-tank, un soutien polyvalent et un gros DPT, chacun tenu par un
 * personnage différent. Rend les trois rôles avec la classe trouvée (ou null).
 */
export function b4Model(classes) {
  const pieces = [
    { key: 'placeurTank', label: 'un placeur-tank', test: (k) => PLACEUR_TANK.includes(k), list: PLACEUR_TANK },
    { key: 'soutien', label: 'un soutien polyvalent', test: (k) => SOUTIEN.includes(k), list: SOUTIEN },
    { key: 'dpt', label: 'un gros DPT', test: isGrosDpt, list: GROS_DPT },
  ];
  // Toutes les façons d'attribuer des personnages distincts : on garde la plus complète.
  let best = pieces.map(() => null);
  const score = (a) => a.filter((x) => x !== null).length;
  const walk = (i, used, acc) => {
    if (i === pieces.length) {
      if (score(acc) > score(best)) best = [...acc];
      return;
    }
    classes.forEach((k, idx) => {
      if (!used.has(idx) && pieces[i].test(k)) walk(i + 1, new Set([...used, idx]), [...acc, k]);
    });
    walk(i + 1, used, [...acc, null]);
  };
  walk(0, new Set(), []);
  return pieces.map((p, i) => ({ key: p.key, label: p.label, cls: best[i], list: p.list }));
}

// Le repère d'archétype d'une B4 complète : le premier qui correspond.
function archetype(classes, counts) {
  const has = (...ks) => ks.every((k) => classes.includes(k));
  if (has('eliotrope', 'iop')) return 'une « team Eliotrope-Iop »';
  if (has('pandawa', 'huppermage')) return 'une « team Pandawa-Huppermage »';
  if (has('pandawa', 'forgelance')) return 'une « team Pandawa-Forgelance »';
  if (has('pandawa', 'roublard')) return 'une « team Pandawa-Roublard »';
  if (has('pandawa', 'sadida')) return 'une « team Pandawa-Sadida »';
  if (has('pandawa', 'cra', 'enutrof')) return 'une « team Crâ », la solution la plus stable et polyvalente';
  if (classes.filter((k) => MELEE.includes(k)).length >= 3) return 'une « team mêlée », trois personnages au contact';
  if (!classes.includes('pandawa') && counts.placement + counts.entrave >= 5) return 'une « team contrôle », sans Pandawa mais pleine de placement et d’entrave';
  return null;
}

/**
 * Les règles, dans l'ordre d'affichage à type égal. `when(ctx)` rend une valeur vraie (passée à
 * `text`) quand la règle se déclenche.
 */
export const ADVICE_RULES = [
  {
    id: 'roublard-placeur', type: 'synergie', source: SRC.duo,
    when: (c) => c.group && c.has('roublard') && firstIn(c.classes, PLACEURS),
    text: (c, p) => `Roublard + ${L(p)} : de quoi pousser les monstres dans le mur de bombes.`,
  },
  {
    id: 'roublard-sans-placeur', type: 'vigilance', source: SRC.duo,
    when: (c) => c.group && c.has('roublard') && !firstIn(c.classes, PLACEURS),
    text: () => 'Ton Roublard n’a pas de placeur (Pandawa, Xélor ou Eliotrope) pour envoyer les monstres dans ses bombes.',
  },
  {
    id: 'cra-ralentisseur', type: 'synergie', source: SRC.duo,
    when: (c) => c.has('cra') && firstIn(c.classes, RALENTISSEURS),
    text: (c, k) => `Crâ + ${L(k)} : les monstres avancent au ralenti pendant que le Crâ tire de loin.`,
  },
  {
    id: 'melee-tenue', type: 'synergie', source: SRC.duo,
    when: (c) => {
      const t = firstIn(c.classes, TENEURS);
      const f = firstIn(c.classes, COGNEURS);
      return t && f ? [t, f] : null;
    },
    text: (c, [t, f]) => `${L(t)} tient la mêlée pendant que ${L(f)} frappe.`,
  },
  {
    id: 'proteger-frapper', type: 'synergie', source: SRC.duo,
    when: (c) => c.has('eniripsa') && c.classes.find((k) => k !== 'eniripsa' && rolesOf(k).includes('degats')),
    text: (c, k) => `Eniripsa + ${L(k)} : l’un frappe, l’autre le garde en vie.`,
  },
  {
    id: 'trop-solitaires', type: 'vigilance', source: SRC.classe,
    when: (c) => {
      const s = allIn(c.classes, SOLITAIRES);
      return c.classes.length >= 3 && s.length >= 2 ? s : null;
    },
    text: (c, s) => `${joinFr(s.map(L))} jouent surtout pour eux-mêmes : vérifie qui soutient les autres.`,
  },
  {
    id: 'classes-de-groupe', type: 'synergie', source: SRC.classe,
    when: (c) => {
      const g = allIn(c.classes, DE_GROUPE);
      return c.group && g.length >= 2 ? g : null;
    },
    text: (c, g) => `${joinFr(g.map(L))} donnent leur pleine mesure en groupe.`,
  },
  {
    id: 'groupe-joue-seul', type: 'vigilance', source: SRC.classe,
    when: (c) => !c.group && firstIn(c.classes, DE_GROUPE),
    text: (c, k) => `${L(k)} brille surtout avec des alliés : en solo, il te manquera de l’autonomie au début.`,
  },
  {
    id: 'classe-autonome', type: 'synergie', source: SRC.classe,
    when: (c) => !c.group && firstIn(c.classes, AUTONOMES),
    text: (c, k) => `${L(k)} se débrouille très bien seul.`,
  },
  {
    id: 'equipe-facile', type: 'info', source: SRC.etoiles,
    when: (c) => c.group && c.difficulty.avg <= 2 && !c.difficulty.alerts.length,
    text: () => 'Équipe facile à prendre en main : idéale pour découvrir ou jouer à plusieurs écrans.',
  },
  {
    id: 'modele-b4', type: 'info', source: SRC.team4,
    when: (c) => c.size === 4 && c.classes.length === 4 && b4Model(c.classes),
    text: (c, model) => {
      const gaps = model.filter((m) => !m.cls);
      if (!gaps.length) {
        const [pt, so, dpt] = model;
        return `Ta B4 suit le modèle classique : ${pt.label} (${L(pt.cls)}), ${so.label} (${L(so.cls)}), ${dpt.label} (${L(dpt.cls)}), plus un personnage hybride.`;
      }
      const g = gaps[0];
      return `Ta B4 s’écarte du modèle classique : il lui manque ${g.label} (par exemple ${joinFr(g.list.slice(0, 3).map(L))}).`;
    },
  },
  {
    id: 'un-seul-element', type: 'vigilance', source: SRC.elements,
    when: (c) => {
      const els = c.elements.filter((e) => e && e !== 'multi');
      return c.group && els.length === c.classes.length && new Set(els).size === 1 ? els[0] : null;
    },
    text: (c, e) => `Tout le monde frappe en ${ELEMENTS[e].label} : les monstres qui résistent à cet élément te bloqueront. Varie les éléments au début.`,
  },
  {
    id: 'elements-varies', type: 'synergie', source: SRC.elements,
    when: (c) => {
      const set = [...new Set(c.elements.filter((e) => e && e !== 'multi'))];
      return set.length >= 3 ? set : null;
    },
    text: (c, set) => `${set.length} éléments couverts (${set.map((e) => ELEMENTS[e].label).join(', ')}) : tu t’adaptes aux monstres très résistants.`,
  },
  {
    id: 'soin-par-element', type: 'info', source: SRC.elements,
    when: (c) => !c.counts.soin && (c.has('enutrof') ? 'enutrof' : c.has('sram') ? 'sram' : null),
    text: (c, k) => (k === 'enutrof'
      ? 'Pas de soigneur ? Ton Enutrof peut jouer Feu : ses sorts soignent en masse.'
      : 'Pas de soigneur ? Ton Sram peut jouer Eau : il soigne en zone au corps à corps.'),
  },
  {
    id: 'archetype-b4', type: 'info', source: SRC.tier4,
    when: (c) => c.size === 4 && c.classes.length === 4 && archetype(c.classes, c.counts),
    text: (c, a) => `Ta B4 ressemble à ${a}.`,
  },
  {
    id: 'farm-technique', type: 'vigilance', source: SRC.team8,
    when: (c) => {
      const hard = [...new Set(c.classes.filter((k) => starsOf(k) >= 4))];
      return c.size >= 6 && c.goal === 'farm' && hard.length ? hard : null;
    },
    text: (c, hard) => `Pour une team de farm, mieux vaut des classes simples : ${joinFr(hard.map(L))} ${hard.length > 1 ? 'demandent' : 'demande'} de l’attention à chaque tour.`,
  },
  {
    id: 'farm-simple', type: 'synergie', source: SRC.team8,
    when: (c) => c.size >= 6 && c.goal === 'farm' && c.classes.length && !c.classes.some((k) => starsOf(k) >= 4),
    text: () => 'Des classes simples à jouer : parfait pour farmer à plusieurs sans prise de tête.',
  },
];

const TYPE_ORDER = { vigilance: 0, synergie: 1, info: 2 };

/** Le contexte commun aux règles. */
export function adviceContext(state) {
  const classes = state.slots.map((s) => s.cls);
  const counts = { degats: 0, tank: 0, protection: 0, soin: 0, placement: 0, entrave: 0, amelioration: 0, invocation: 0 };
  for (const k of classes) for (const r of rolesOf(k)) counts[r] += 1;
  return {
    classes,
    size: state.size,
    group: state.size >= 2,
    goal: state.goal,
    counts,
    has: (k) => classes.includes(k),
    elements: state.slots.map((s) => slotElement(s, state.tier).key),
    difficulty: teamDifficulty(state.slots, state.size),
  };
}

/** Les conseils d'une équipe : vigilance d'abord, puis synergies, puis informations ; 8 au plus. */
export function adviceFor(state, rules = ADVICE_RULES) {
  const ctx = adviceContext(state);
  const out = [];
  for (const rule of rules) {
    const hit = rule.when(ctx);
    if (!hit) continue;
    out.push({ id: rule.id, type: rule.type, text: rule.text(ctx, hit), source: rule.source });
  }
  return out
    .map((a, i) => ({ a, i }))
    .sort((p, q) => TYPE_ORDER[p.a.type] - TYPE_ORDER[q.a.type] || p.i - q.i)
    .map((p) => p.a)
    .slice(0, MAX_ADVICE);
}
