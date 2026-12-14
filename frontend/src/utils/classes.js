// Les classes jouables : clé (comme en base), libellé, id du jeu, portrait rond et figure en pied.
// Ordre de la salle 3D (salle-armee.reference.js → meta().classes) : il sert aussi d'index
// dans l'atlas des personnages (case 2·i : femme, 2·i + 1 : homme).
//
// Visuels d'une classe, du meilleur au repli :
// - portrait : le portrait du jeu (pack dofus-assets, homme ou femme, voir utils/dofusAssets.js),
//   sinon icon_classe/{clé}.avif ou .webp (dépôt), sinon inconnue.svg ;
// - figure   : personnages/perso-{clé}.webp (deux poses : femme à gauche, homme à droite),
//   sinon silhouette.svg.
import unknownIcon from '@/assets/icon_classe/inconnue.svg';
import silhouette from '@/assets/personnages/silhouette.svg';
import { classHead } from '@/utils/dofusAssets';

export const CLASS_KEYS = [
  'iop', 'cra', 'eniripsa', 'sram', 'xelor', 'ecaflip', 'enutrof', 'sadida', 'osamodas', 'feca',
  'sacrieur', 'pandawa', 'roublard', 'zobal', 'steamer', 'eliotrope', 'huppermage', 'ouginak', 'forgelance',
  'bellaphone',
];

// Classes présentes dans l'atlas de la salle 3D (armee-atlas.webp), dans l'ordre des cases.
export const ATLAS_CLASS_KEYS = CLASS_KEYS;

// Identifiant de la classe dans le jeu (breed dofusdb) : clé des images du pack.
export const BREED_IDS = {
  feca: 1, osamodas: 2, enutrof: 3, sram: 4, xelor: 5, ecaflip: 6, eniripsa: 7, iop: 8, cra: 9,
  sadida: 10, sacrieur: 11, pandawa: 12, roublard: 13, zobal: 14, steamer: 15, eliotrope: 16,
  huppermage: 17, ouginak: 18, forgelance: 20, bellaphone: 21,
};

const LABELS = {
  iop: 'Iop', cra: 'Crâ', eniripsa: 'Eniripsa', sram: 'Sram', xelor: 'Xélor', ecaflip: 'Ecaflip',
  enutrof: 'Enutrof', sadida: 'Sadida', osamodas: 'Osamodas', feca: 'Féca', sacrieur: 'Sacrieur',
  pandawa: 'Pandawa', roublard: 'Roublard', zobal: 'Zobal', steamer: 'Steamer', eliotrope: 'Eliotrope',
  huppermage: 'Huppermage', ouginak: 'Ouginak', forgelance: 'Forgelance', bellaphone: 'Bellaphone',
};

const ICONS = import.meta.glob('@/assets/icon_classe/*.{avif,webp,svg}', { eager: true, import: 'default' });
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

/** Id de la classe dans le jeu (1 Féca … 21 Bellaphone), ou null. */
export function breedId(value) {
  return BREED_IDS[classKey(value)] ?? null;
}

/**
 * Sexe affiché d'un personnage ou d'une mule : 0 homme, 1 femme.
 * Le choix du membre (champ `sex`) d'abord ; sinon un tirage stable par l'id, le même que la
 * figure de la fiche a toujours fait (id impair : homme, id pair : femme) ; sans id, homme.
 */
export function displaySex(who) {
  if (!who || typeof who !== 'object') return 0;
  const sex = who.sex === null || who.sex === undefined || who.sex === '' ? NaN : Number(who.sex);
  if (sex === 0 || sex === 1) return sex;
  const id = Number(who.id);
  if (!Number.isInteger(id)) return 0;
  return Math.abs(id) % 2 === 1 ? 0 : 1;
}

/**
 * Portrait rond de la classe. `who` (facultatif) est le personnage ou la mule affiché
 * ({ id, sex }) : il choisit le portrait homme ou femme. Sans `who`, le portrait homme
 * (filtres, frise des classes…).
 */
export function classIcon(value, who = null) {
  const key = classKey(value);
  if (!key) return unknownIcon;
  const fromPack = BREED_IDS[key] ? classHead(BREED_IDS[key], displaySex(who)) : null;
  return fromPack || pick(ICONS, `/src/assets/icon_classe/${key}`, ['avif', 'webp', 'svg']) || unknownIcon;
}

/** Figure en pied (2 poses côte à côte : femme à gauche, homme à droite), ou null (silhouette). */
export function classFigure(value) {
  const key = classKey(value);
  return (key && pick(FIGURES, `/src/assets/personnages/perso-${key}`, ['webp', 'svg'])) || null;
}

/** Position de la pose dans la figure : `object-position` de la femme (gauche) ou de l'homme (droite). */
export function figurePosition(who) {
  return displaySex(who) === 1 ? '0 0' : '100% 0';
}

export const FALLBACK_FIGURE = silhouette;

/** Vrai si la classe a ses visuels du dépôt (portrait et figure), donc des secours sans le pack. */
export function hasClassVisuals(value) {
  const key = classKey(value);
  return CLASS_KEYS.includes(key)
    && Boolean(pick(ICONS, `/src/assets/icon_classe/${key}`, ['avif', 'webp']))
    && Boolean(FIGURES[`/src/assets/personnages/perso-${key}.webp`]);
}
