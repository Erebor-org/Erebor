// Le bilan d'une équipe (spec 11, § 5.3), en fonction pure : les rôles essentiels selon la
// taille, le verdict, ce qui manque, les points forts, les personnages à relancer, les classes
// qui combleraient un manque, la difficulté et le compte des éléments.
import { ELEMENTS, ROLES, ROLE_KEYS, TEAM_CLASSES, classInfo, hasRole, rolesOf, starsOf } from '@/utils/classRoles';
import { classLabel } from '@/utils/classes';
import { drawPool, rerollPool, slotElement } from '@/utils/teamState';

// Un essentiel : une ou plusieurs façons de le couvrir (un rôle suffit), son nom avec l'article
// (« du soin ») et la phrase qui dit ce que son absence coûte.
const E = {
  degats: { key: 'degats', roles: ['degats'], label: 'des dégâts', head: 'Des dégâts', why: 'personne ne frappe fort, les combats vont traîner.' },
  survie: { key: 'survie', roles: ['soin', 'tank', 'protection'], label: 'de la survie', head: 'De la survie', why: 'ni soin, ni tank, ni protection : la moindre erreur coûtera cher.' },
  soinProt: { key: 'soinProt', roles: ['soin', 'protection'], label: 'du soin ou de la protection', head: 'Du soin ou de la protection', why: 'personne ne garde l’équipe en vie.' },
  controle: { key: 'controle', roles: ['placement', 'entrave'], label: 'du contrôle', head: 'Du contrôle', why: 'personne ne place ni ne gêne les monstres.' },
  soin: { key: 'soin', roles: ['soin'], label: 'du soin', head: 'Du soin', why: 'personne ne soigne, les longs combats et les boss coûteront cher en potions.' },
  tankProt: { key: 'tankProt', roles: ['tank', 'protection'], label: 'un tank ou de la protection', head: 'Un tank ou de la protection', why: 'personne n’encaisse pour les autres.' },
  placement: { key: 'placement', roles: ['placement'], label: 'du placement', head: 'Du placement', why: 'personne ne pousse ni n’attire les monstres.' },
  entrave: { key: 'entrave', roles: ['entrave'], label: 'de l’entrave', head: 'De l’entrave', why: 'personne ne retire de PA ni de PM aux monstres.' },
  amelioration: { key: 'amelioration', roles: ['amelioration'], label: 'de l’amélioration', head: 'De l’amélioration', why: 'personne ne renforce l’équipe.' },
};

/** Les rôles essentiels d'une équipe de cette taille (§ 5.3). */
export function essentialsFor(size) {
  if (size <= 1) return [E.degats, E.survie];
  if (size === 2) return [E.degats, E.soinProt, E.controle];
  if (size === 3) return [E.degats, E.soinProt, E.placement, E.entrave];
  if (size === 4) return [E.degats, E.soin, E.tankProt, E.placement, E.entrave];
  return [E.degats, E.soin, E.tankProt, E.placement, E.entrave, E.amelioration];
}

// Ce qu'un rôle tenu deux fois ou plus apporte (« Points forts »).
const STRENGTH = {
  degats: 'de quoi finir les combats vite.',
  tank: 'la ligne de front tient.',
  protection: 'l’équipe encaisse sans fléchir.',
  soin: 'les longs combats ne font pas peur.',
  placement: 'les monstres vont où tu veux.',
  entrave: 'les monstres jouent à moitié.',
  amelioration: 'chaque coup porte plus loin.',
  invocation: 'du monde en plus sur le terrain.',
};

/** « a », « a et b », « a, b et c » (ou « a, b ou c »). */
export function joinFr(list, last = 'et') {
  if (list.length <= 1) return list.join('');
  return `${list.slice(0, -1).join(', ')} ${last} ${list[list.length - 1]}`;
}

/** Le compte de chaque rôle dans l'équipe. */
export function roleCounts(slots) {
  const counts = Object.fromEntries(ROLE_KEYS.map((r) => [r, 0]));
  for (const s of slots) for (const r of rolesOf(s.cls)) counts[r] += 1;
  return counts;
}

/** « 2,3 » : un chiffre après la virgule. */
export const frNumber = (n) => (Math.round(n * 10) / 10).toString().replace('.', ',');

/** La difficulté (§ 5.3) : moyenne des étoiles, un mot et des alertes. */
export function teamDifficulty(slots, size) {
  if (!slots.length) return { avg: 0, avgText: '0', word: 'accessible', alerts: [] };
  const avg = slots.reduce((t, s) => t + starsOf(s.cls), 0) / slots.length;
  const word = avg <= 2 ? 'accessible' : avg <= 3.4 ? 'intermédiaire' : 'exigeante';
  const alerts = [];
  const label = (s) => classLabel(s.cls);
  if (size <= 1) {
    const s = slots[0];
    if (starsOf(s.cls) >= 4) {
      alerts.push(`${label(s)} est ${starsOf(s.cls) === 5 ? 'très complexe' : 'exigeant'} : compte du temps pour le maîtriser.`);
    }
  } else {
    const hard = slots.filter((s) => starsOf(s.cls) >= 4);
    if (hard.length >= 2) {
      alerts.push(`${hard.length} classes exigeantes à jouer ensemble : ${hard.map((s) => `${label(s)} (${starsOf(s.cls)}★)`).join(', ')}.`);
    } else {
      const top = slots.filter((s) => starsOf(s.cls) === 5);
      if (top.length === 1) alerts.push(`${label(top[0])} (5★) demandera le plus d’attention.`);
    }
  }
  return { avg, avgText: frNumber(avg), word, alerts };
}

/** « Feu ×2, Terre ×1 » : les éléments de l'équipe, du plus fréquent au moins fréquent. */
export function elementCounts(slots, tier) {
  const counts = new Map();
  for (const s of slots) {
    const key = slotElement(s, tier).key;
    if (key) counts.set(key, (counts.get(key) ?? 0) + 1);
  }
  return [...counts.entries()]
    .sort((a, b) => b[1] - a[1])
    .map(([key, n]) => ({ key, label: ELEMENTS[key].label, n }));
}

/**
 * Le bilan d'une équipe. `state` est l'état de teamState. Le verdict n'a de sens qu'une fois
 * l'équipe complète (`complete`).
 */
export function teamReport(state) {
  const { slots, size } = state;
  const complete = slots.length >= size && size > 0;
  const counts = roleCounts(slots);
  const missing = essentialsFor(size).filter((e) => !e.roles.some((r) => counts[r] > 0));

  const verdict = missing.length === 0 ? 'ok' : missing.length === 1 ? 'almost' : 'bad';
  const verdictLabel = { ok: 'Équipe complète', almost: 'Presque', bad: 'Il manque des rôles' }[verdict];
  const title = missing.length ? `Il manque ${joinFr(missing.map((e) => e.label))}` : 'Rien ne manque';

  const strengths = ROLE_KEYS
    .filter((r) => counts[r] >= 2)
    .map((r) => ({ role: r, n: counts[r], text: `${ROLES[r].label} ×${counts[r]} : ${STRENGTH[r]}` }));

  // Doublons : un personnage tiré dont aucun rôle n'est unique dans l'équipe (3 au plus).
  // Les classes choisies par le joueur ne sont jamais proposées.
  const rerollable = slots
    .map((s, index) => ({ ...s, index }))
    .filter((s) => !s.chosen && rolesOf(s.cls).every((r) => counts[r] >= 2))
    .slice(0, 3)
    .map((s) => ({ index: s.index, cls: s.cls, label: classLabel(s.cls) }));

  // Les classes encore sur la roue qui apporteraient ce qui manque.
  const onWheel = drawPool(state);
  // Sinon, des classes à remettre sur la roue (étape 3) qui couvriraient le manque.
  const fillers = missing.map((e) => ({
    key: e.key,
    label: e.label,
    classes: onWheel.filter((k) => e.roles.some((r) => hasRole(k, r))),
    suggest: TEAM_CLASSES
      .filter((k) => e.roles.some((r) => hasRole(k, r)) && (state.dupes || !slots.some((s) => s.cls === k)))
      .slice(0, 3),
  }));

  // La relance orientée (§ 5.3) : un personnage tiré (un doublon d'abord, sinon le dernier tiré)
  // repart sur la roue parmi les classes qui apportent le premier rôle manquant qui en a.
  let oriented = null;
  const drawnIdx = slots.map((s, i) => (s.chosen ? -1 : i)).filter((i) => i >= 0);
  const target = rerollable[0]?.index ?? drawnIdx[drawnIdx.length - 1];
  if (complete && missing.length && target !== undefined) {
    for (const e of missing) {
      const role = e.roles.find((r) => rerollPool(state, target, r).length >= 2);
      if (role) {
        oriented = { index: target, cls: slots[target].cls, label: classLabel(slots[target].cls), role, roleLabel: ROLES[role].label, count: rerollPool(state, target, role).length };
        break;
      }
    }
  }

  return {
    complete,
    counts,
    missing: missing.map((e) => ({ key: e.key, label: e.label, text: `${e.head} : ${e.why}` })),
    verdict,
    verdictLabel,
    title,
    strengths,
    rerollable,
    fillers,
    oriented,
    difficulty: teamDifficulty(slots, size),
    elements: elementCounts(slots, state.tier),
    classes: slots.map((s) => classInfo(s.cls)),
  };
}
