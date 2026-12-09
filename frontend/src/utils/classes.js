// Les classes jouables : clé (comme en base), libellé, portrait rond et figure en pied.
// Ordre de la salle 3D (salle-armee.reference.js → meta().classes) : il sert aussi d'index
// dans l'atlas des personnages. Une classe dont le visuel officiel manque encore (Bellaphone)
// a un dessin provisoire en contour grisé ; une classe inconnue reçoit une silhouette générique.
//
// Visuels d'une classe, du meilleur au repli :
// - portrait : icon_classe/{clé}.avif, sinon icon_classe/{clé}.svg (provisoire), sinon inconnue.svg ;
// - figure   : personnages/perso-{clé}.webp, sinon perso-{clé}.svg (provisoire), sinon silhouette.svg.
// Pour remplacer un visuel provisoire, il suffit de déposer le .avif ou le .webp : il passe devant.
import unknownIcon from '@/assets/icon_classe/inconnue.svg';
import silhouette from '@/assets/personnages/silhouette.svg';

export const CLASS_KEYS = [
  'iop', 'cra', 'eniripsa', 'sram', 'xelor', 'ecaflip', 'enutrof', 'sadida', 'osamodas', 'feca',
  'sacrieur', 'pandawa', 'roublard', 'zobal', 'steamer', 'eliotrope', 'huppermage', 'ouginak', 'forgelance',
  'bellaphone',
];

// Classes présentes dans l'atlas de la salle 3D (armee-atlas.webp), dans l'ordre des cases.
// Bellaphone n'y est pas encore : la salle lui donne la silhouette grisée. Quand l'atlas aura
// ses cases 38 et 39, remplacer cette ligne par : export const ATLAS_CLASS_KEYS = CLASS_KEYS;
export const ATLAS_CLASS_KEYS = CLASS_KEYS.filter((k) => k !== 'bellaphone');

const LABELS = {
  iop: 'Iop', cra: 'Crâ', eniripsa: 'Eniripsa', sram: 'Sram', xelor: 'Xélor', ecaflip: 'Ecaflip',
  enutrof: 'Enutrof', sadida: 'Sadida', osamodas: 'Osamodas', feca: 'Féca', sacrieur: 'Sacrieur',
  pandawa: 'Pandawa', roublard: 'Roublard', zobal: 'Zobal', steamer: 'Steamer', eliotrope: 'Eliotrope',
  huppermage: 'Huppermage', ouginak: 'Ouginak', forgelance: 'Forgelance', bellaphone: 'Bellaphone',
};

const ICONS = import.meta.glob('@/assets/icon_classe/*.{avif,svg}', { eager: true, import: 'default' });
const FIGURES = import.meta.glob('@/assets/personnages/perso-*.{webp,svg}', { eager: true, import: 'default' });

// Premier fichier trouvé parmi les extensions, dans l'ordre (visuel officiel d'abord).
const pick = (files, base, exts) => exts.map((ext) => files[`${base}.${ext}`]).find(Boolean);

/** Clé normalisée d'une classe (« Crâ » → « cra »), ou '' si vide. */
export function classKey(value) {
  return (value || '').toString().trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
}

/** Libellé affiché (« cra » → « Crâ »). Une classe inconnue garde son nom, avec une majuscule. */
export function classLabel(value) {
  const key = classKey(value);
  if (!key) return 'Classe inconnue';
  return LABELS[key] || key.charAt(0).toUpperCase() + key.slice(1);
}

/** Portrait rond de la classe (officiel ou provisoire), ou le portrait générique grisé. */
export function classIcon(value) {
  const key = classKey(value);
  return (key && pick(ICONS, `/src/assets/icon_classe/${key}`, ['avif', 'svg'])) || unknownIcon;
}

/** Figure en pied (2 poses côte à côte, officielle ou provisoire), ou null (silhouette générique). */
export function classFigure(value) {
  const key = classKey(value);
  return (key && pick(FIGURES, `/src/assets/personnages/perso-${key}`, ['webp', 'svg'])) || null;
}

export const FALLBACK_FIGURE = silhouette;

/** Vrai si la classe a ses visuels officiels (portrait .avif et figure .webp), pas les provisoires. */
export function hasClassVisuals(value) {
  const key = classKey(value);
  return CLASS_KEYS.includes(key)
    && Boolean(ICONS[`/src/assets/icon_classe/${key}.avif`])
    && Boolean(FIGURES[`/src/assets/personnages/perso-${key}.webp`]);
}
