// La roue des classes (spec 11, § 5) : les 20 classes dans l'ordre du jeu, leur rôle (affiché
// au survol), la part de la roue et la sauvegarde des classes retirées.
import { keepKnown } from '@/composables/useWheelSave';
import { BREED_IDS, CLASS_KEYS, classIcon, classLabel } from '@/utils/classes';

export const SAVE_KEY = 'erebor.roues.classes.v1';
export const HISTORY_SIZE = 6;

/** Le rôle de chaque classe, en quelques mots. */
export const CLASS_ROLES = {
  feca: 'Protection, glyphes',
  osamodas: 'Invocations',
  enutrof: 'Retrait de PM, prospection',
  sram: 'Pièges, invisibilité',
  xelor: 'Retrait de PA, téléportation',
  ecaflip: 'Hasard',
  eniripsa: 'Soins',
  iop: 'Dommages au corps à corps',
  cra: 'Distance',
  sadida: 'Poupées, poisons',
  sacrieur: 'Châtiments',
  pandawa: 'Placement, porter',
  roublard: 'Bombes',
  zobal: 'Masques',
  steamer: 'Tourelles',
  eliotrope: 'Portails',
  huppermage: 'Runes élémentaires',
  ouginak: 'Proies, rage',
  forgelance: 'Lance, élan',
  bellaphone: 'Musique, notes',
};

/** Les classes dans l'ordre du jeu (Féca, Osamodas… Bellaphone). */
export const WHEEL_CLASSES = [...CLASS_KEYS]
  .sort((a, b) => BREED_IDS[a] - BREED_IDS[b])
  .map((key) => ({ key, label: classLabel(key), role: CLASS_ROLES[key] ?? '', breedId: BREED_IDS[key] }));

const KNOWN = new Set(CLASS_KEYS);

/** « Iop · Dommages au corps à corps ». */
export function classTitle(cls) {
  return cls.role ? `${cls.label} · ${cls.role}` : cls.label;
}

/** La part de la roue : le portrait (homme) et le nom. */
export function classSegment(cls) {
  return { key: cls.key, label: cls.label, image: classIcon(cls.key) };
}

/** La sauvegarde ne garde que des classes connues, sans doublon. */
export function sanitizeClassSave(raw) {
  return { off: keepKnown(raw?.off, KNOWN) };
}

/** La ligne d'état sous la roue (le résultat y est annoncé). */
export function classStatus({ count, spinning, result }) {
  if (spinning) return 'La roue tourne…';
  if (count < 2) return 'Garde au moins 2 classes.';
  if (result) return `Classe tirée : ${result.label}`;
  return `${count} classes sur la roue`;
}
