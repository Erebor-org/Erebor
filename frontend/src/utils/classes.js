// Les classes jouables : clé (comme en base), libellé, portrait rond et figure en pied.
// Ordre de la salle 3D (salle-armee.reference.js → meta().classes) : il sert aussi d'index
// dans l'atlas des personnages. Une classe sans visuel (Bellaphone, ou inconnue) reçoit une
// silhouette générique grisée.
import unknownIcon from '@/assets/icon_classe/inconnue.svg';
import silhouette from '@/assets/personnages/silhouette.svg';

export const CLASS_KEYS = [
  'iop', 'cra', 'eniripsa', 'sram', 'xelor', 'ecaflip', 'enutrof', 'sadida', 'osamodas', 'feca',
  'sacrieur', 'pandawa', 'roublard', 'zobal', 'steamer', 'eliotrope', 'huppermage', 'ouginak', 'forgelance',
];

const LABELS = {
  iop: 'Iop', cra: 'Crâ', eniripsa: 'Eniripsa', sram: 'Sram', xelor: 'Xélor', ecaflip: 'Ecaflip',
  enutrof: 'Enutrof', sadida: 'Sadida', osamodas: 'Osamodas', feca: 'Féca', sacrieur: 'Sacrieur',
  pandawa: 'Pandawa', roublard: 'Roublard', zobal: 'Zobal', steamer: 'Steamer', eliotrope: 'Eliotrope',
  huppermage: 'Huppermage', ouginak: 'Ouginak', forgelance: 'Forgelance', bellaphone: 'Bellaphone',
};

const ICONS = import.meta.glob('@/assets/icon_classe/*.avif', { eager: true, import: 'default' });
const FIGURES = import.meta.glob('@/assets/personnages/perso-*.webp', { eager: true, import: 'default' });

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

/** Portrait rond de la classe, ou le portrait générique grisé. */
export function classIcon(value) {
  return ICONS[`/src/assets/icon_classe/${classKey(value)}.avif`] || unknownIcon;
}

/** Figure en pied (2 poses côte à côte), ou la silhouette générique grisée. */
export function classFigure(value) {
  return FIGURES[`/src/assets/personnages/perso-${classKey(value)}.webp`] || null;
}

export const FALLBACK_FIGURE = silhouette;

/** Vrai si la classe a ses visuels (portrait et figure). */
export function hasClassVisuals(value) {
  return CLASS_KEYS.includes(classKey(value));
}
