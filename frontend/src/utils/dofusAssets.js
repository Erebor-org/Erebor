// Les visuels du jeu (pack dofus-assets, extrait du client Dofus 3, © Ankama Games).
// Une seule source pour leurs adresses : aucun composant n'écrit « /dofus/… » à la main.
//
// Le pack est servi sous /dofus/ (Vite en local après `make dofus-assets`, nginx en
// production) avec l'arborescence du zip : images/<catégorie>/…, ornaments/<assetId>/….
// Le paramètre ?v=<version> change à chaque nouveau pack, pour vider les caches.
//
// Le pack peut manquer (dev sans `make dofus-assets`) : probeDofusAssets(), lancé au démarrage
// en même temps que le montage de l'application (il ne le retarde plus : audit des lenteurs,
// docs/audits/performance-etape0.md), le vérifie une fois. On part du pack présent ; l'état est
// réactif, donc une réponse « absent » refait les adresses déjà affichées. Sans pack, les
// helpers renvoient null et les appelants prennent leur image de secours (les anciens fichiers
// du dépôt). Un fichier absent du pack est rattrapé par le composant DofusImage (« error »).
import { ref } from 'vue';
import meta from '@/data/dofus-assets.json';

export const DOFUS_ASSETS_VERSION = meta.version;
const BASE = '/dofus';

const state = ref(true);

/** Indique si le pack est servi (mis par probeDofusAssets, ou par les tests). */
export function setDofusAssetsAvailable(value) {
  state.value = Boolean(value);
}

export function dofusAssetsAvailable() {
  return state.value;
}

/**
 * Vérifie une fois que le pack attendu est servi (fichier VERSION écrit par fetch.sh).
 * Ne lève jamais : en cas de doute (réseau, délai), on considère le pack absent.
 */
export async function probeDofusAssets({ fetchImpl = globalThis.fetch, timeoutMs = 5000 } = {}) {
  if (typeof fetchImpl !== 'function') {
    state.value = false;
    return state.value;
  }
  const controller = typeof AbortController === 'function' ? new AbortController() : null;
  const timer = controller ? setTimeout(() => controller.abort(), timeoutMs) : null;
  try {
    const res = await fetchImpl(`${BASE}/VERSION?v=${DOFUS_ASSETS_VERSION}`, { signal: controller?.signal });
    const text = res && res.ok ? (await res.text()).trim() : '';
    state.value = text === DOFUS_ASSETS_VERSION;
  } catch {
    state.value = false;
  } finally {
    if (timer) clearTimeout(timer);
  }
  return state.value;
}

const isId = (v) => v !== null && v !== undefined && v !== '' && Number.isFinite(Number(v)) && Number(v) >= 0;

/** Adresse d'un fichier du pack (chemin relatif à la racine du zip), ou null sans pack. */
export function dofusFile(path) {
  if (!state.value || !path) return null;
  return `${BASE}/${String(path).replace(/^\/+/, '')}?v=${DOFUS_ASSETS_VERSION}`;
}

/** Sexe du jeu : 0 homme, 1 femme (toute autre valeur = homme). */
const sexDigit = (sex) => (Number(sex) === 1 ? 1 : 0);

/** Portrait de classe : Head_<breed×10+sexe>, `small` (54 × 56) ou `big` (101 × 108). */
export function classHead(breedId, sex = 0, size = 'big') {
  if (!isId(breedId) || Number(breedId) === 0) return null;
  const dir = size === 'small' ? 'small' : 'big';
  return dofusFile(`images/classes/heads/${dir}/Head_${Number(breedId) * 10 + sexDigit(sex)}.webp`);
}

/** Symbole de classe : `small`, `large` (symbol_<id>) ou `transparent` (logo_<id>). */
export function classSymbol(breedId, kind = 'small') {
  if (!isId(breedId) || Number(breedId) === 0) return null;
  if (kind === 'transparent') return dofusFile(`images/classes/symbols/transparent/logo_${Number(breedId)}.webp`);
  const dir = kind === 'large' ? 'large' : 'small';
  return dofusFile(`images/classes/symbols/${dir}/symbol_${Number(breedId)}.webp`);
}

/** Personnage en pied (pose d'attente du jeu) : <breed×10+sexe>_<n>. */
export function idle(breedId, sex = 0, n = 0) {
  if (!isId(breedId) || Number(breedId) === 0 || !isId(n)) return null;
  return dofusFile(`images/cosmetics/idles/${Number(breedId) * 10 + sexDigit(sex)}_${Number(n)}.webp`);
}

/** Monstre (et boss de donjon) par son gfxId. */
export function monsterImg(gfxId) {
  return isId(gfxId) ? dofusFile(`images/monsters/${Number(gfxId)}.webp`) : null;
}

/** Métier par son iconId (attention : pas l'id du métier). */
export function jobIcon(iconId) {
  return isId(iconId) ? dofusFile(`images/jobs/${Number(iconId)}.webp`) : null;
}

/** Succès par son iconId. */
export function achievementIcon(iconId) {
  return isId(iconId) ? dofusFile(`images/achievements/${Number(iconId)}.webp`) : null;
}

/** Sort par son iconId (sort_<iconId>). Catégorie servie à partir du lot 10b. */
export function spellIcon(iconId) {
  return isId(iconId) ? dofusFile(`images/spells/sort_${Number(iconId)}.webp`) : null;
}

/** Objet par son iconId. Catégorie servie à partir du lot 10b. */
export function itemIcon(iconId) {
  return isId(iconId) ? dofusFile(`images/items/${Number(iconId)}.webp`) : null;
}

/** Icône d'ornement (couronne) par son numéro. */
export function ornamentIcon(iconId) {
  return isId(iconId) ? dofusFile(`images/ornament-icons/${Number(iconId)}.webp`) : null;
}

/** Notice de montage des ornements (ornaments/ornaments.json). */
export function ornamentsManifest() {
  return dofusFile('ornaments/ornaments.json');
}

/** Pièce d'ornement : `file` tel qu'écrit dans ornaments.json (« ornaments/1/bg.webp »). */
export function ornamentPart(file) {
  return file && /^ornaments\/\d+\/[\w.~-]+\.webp$/.test(file) ? dofusFile(file) : null;
}

/** Icône du Kolizéum (icon_kolizeum02 … 07, 1vs1, tx_illu_arena_02…). */
export function kolizeumIcon(name) {
  return name && /^[\w-]+$/.test(name) ? dofusFile(`images/kolizeum/${name}.webp`) : null;
}

// Images de secours : les fichiers du dépôt d'avant le pack (gardés, voir la spec 10 § 2).

/** Boss de donjon : le pack, sinon l'ancienne image du dépôt (même gfxId). */
export function bossImg(gfxId) {
  if (!isId(gfxId)) return null;
  return monsterImg(gfxId) || `/img/donjons/${Number(gfxId)}.png`;
}

/** Métier : le pack (iconId), sinon l'ancienne image du dépôt (rangée par id du métier). */
export function jobImg({ id, iconId } = {}) {
  return jobIcon(iconId) || (isId(id) ? `/img/metiers/${Number(id)}.png` : null);
}
