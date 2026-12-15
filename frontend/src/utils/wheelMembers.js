// La roue des membres (spec 11, § 4) : les petites règles sans état, testées à part.
import { classKey, classLabel } from '@/utils/classes';
import { classHead } from '@/utils/dofusAssets';
import { keepKnown } from '@/composables/useWheelSave';

export const MODE_ELIMINATION = 'elimination';
export const MODE_DIRECT = 'direct';
export const MODES = [MODE_ELIMINATION, MODE_DIRECT];
export const SAVE_KEY = 'erebor.roues.membres.v1';

/** Sans casse ni accents (« Crâ » et « cra » se valent). */
export function fold(text) {
  return (text || '').toString().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim();
}

/** La recherche porte sur le pseudo ou la classe (clé ou libellé). */
export function matchesSearch(member, query) {
  const q = fold(query);
  if (!q) return true;
  return fold(member.pseudo).includes(q) || classKey(member.class).includes(q) || fold(classLabel(member.class)).includes(q);
}

/** « sorti 1ᵉʳ », « sorti 3ᵉ ». */
export function outLabel(order) {
  return `sorti ${order}${order === 1 ? 'ᵉʳ' : 'ᵉ'}`;
}

/** Le petit portrait d'un membre (tête de classe du pack, selon le sexe affiché). */
export function memberHead(member, size = 'small') {
  return classHead(member?.breedId, member?.sex ?? 0, size);
}

/** La part de la roue d'un membre. */
export function memberSegment(member) {
  return { key: member.characterId, label: member.pseudo, image: memberHead(member) };
}

/**
 * Ce que la révélation montre (spec 11, § 4.5) : le titre et l'ornement équipés, sinon ceux du
 * rang d'ancienneté (rankLook, calculé par le serveur) ; s'il n'en a équipé qu'un, on complète
 * l'autre. `byDefault` : rien d'équipé, on montre ceux du rang (une ligne le dit).
 */
export function memberLook(member) {
  const a = member?.appearance ?? {};
  const r = member?.rankLook ?? {};
  const equipped = Boolean(a.title) || a.ornament != null;
  return {
    skin: a.skin ?? null,
    title: a.title || r.title || null,
    ornament: a.ornament ?? r.ornament ?? null,
    byDefault: !equipped && Boolean(r.title || r.ornament != null),
  };
}

/** « Classe · Rang ». */
export function memberSub(member) {
  return [classLabel(member.class), member.rank?.name].filter(Boolean).join(' · ');
}

/**
 * L'état sauvegardé, nettoyé : ids connus seulement, éliminés parmi les cochés, mode connu.
 *
 * @param {object} raw ce que la sauvegarde a lu
 * @param {Set<number>} known les ids des membres d'aujourd'hui
 */
export function sanitizeSave(raw, known) {
  const selected = keepKnown(raw?.selected, known);
  const chosen = new Set(selected);
  const eliminated = keepKnown(raw?.eliminated, known).filter((id) => chosen.has(id));
  const mode = MODES.includes(raw?.mode) ? raw.mode : MODE_ELIMINATION;
  return { selected, eliminated, mode };
}
