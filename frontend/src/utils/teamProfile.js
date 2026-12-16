// Le profil de l'équipe (spec 11, § 5.6) : une petite carte à deux axes, calculée par nous
// d'après les rôles Ankama de classRoles.js.
//   vertical   : Dégâts en haut (y > 0), Soutien en bas ;
//   horizontal : Contrôle à gauche, Encaisse à droite (x > 0).
// L'idée de la carte vient de la « matrice » du Team Builder de yusonara.com, mais on n'en
// reprend aucune donnée ni aucun texte.
import { rolesOf } from '@/utils/classRoles';
import { classLabel } from '@/utils/classes';

/** Sous ce seuil (en valeur absolue), un axe est dit « équilibré ». */
export const BALANCED = 0.2;

const clamp = (v) => Math.max(-1, Math.min(1, v));

/** La position d'un groupe de classes (une seule pour un personnage). */
export function profilePoint(classes) {
  const n = classes.length;
  if (!n) return { x: 0, y: 0 };
  const c = { degats: 0, tank: 0, protection: 0, soin: 0, placement: 0, entrave: 0, amelioration: 0, invocation: 0 };
  for (const k of classes) for (const r of rolesOf(k)) c[r] += 1;
  const x = ((c.tank + c.protection) - 0.6 * (c.placement + c.entrave + c.invocation)) / (1.2 * n);
  const y = (c.degats - c.soin - 0.5 * c.amelioration) / (1.1 * n);
  // + 0 : jamais de « -0 ».
  return { x: clamp(x) + 0, y: clamp(y) + 0 };
}

/** La phrase sous la carte. */
export function profileSentence({ x, y }) {
  const parts = [];
  if (y > BALANCED) parts.push('les dégâts');
  else if (y < -BALANCED) parts.push('le soutien');
  if (x > BALANCED) parts.push('l’encaisse');
  else if (x < -BALANCED) parts.push('le contrôle');
  if (!parts.length) return 'Ton équipe est équilibrée.';
  return `Ton équipe penche vers ${parts.join(' et ')}.`;
}

/** Les points des personnages, celui de l'équipe et la phrase. */
export function teamProfile(slots) {
  const classes = slots.map((s) => s.cls);
  const team = profilePoint(classes);
  return {
    points: classes.map((k, i) => ({ ...profilePoint([k]), key: `${k}-${i}`, label: classLabel(k) })),
    team,
    sentence: profileSentence(team),
  };
}
