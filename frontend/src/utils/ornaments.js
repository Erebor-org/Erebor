// Montage des ornements du jeu (pack dofus-assets, ornaments/ornaments.json), selon la notice de
// tools/dofus-assets/README.md (« Monter un ornement ») : plaque en 9 parties autour du texte,
// pièces haut, bas, gauche et droite placées autour. Fonctions pures, sauf loadOrnaments.
import { ornamentPart, ornamentsManifest } from './dofusAssets';

/** Taille du texte dans la plaque, avant le padding de l'ornement (comme le jeu et la maquette). */
export const PLATE_TEXT = { w: 300, h: 70 };

const SIDES = ['top', 'bottom', 'left', 'right'];
// animationDuration et animationDelay : x, y, z, w = gauche, haut, droite, bas (comme padding).
const ANIM_AXIS = { left: 'x', top: 'y', right: 'z', bottom: 'w' };

let pending = null;

/** La notice de tous les ornements, chargée une fois ; null sans pack ou en cas d'erreur. */
export function loadOrnaments(fetchImpl = (...a) => fetch(...a)) {
  const url = ornamentsManifest();
  if (!url) return Promise.resolve(null);
  if (!pending) {
    pending = fetchImpl(url)
      .then((r) => (r.ok ? r.json() : null))
      .catch(() => null)
      .then((json) => {
        if (!json) pending = null; // nouvel essai au prochain affichage
        return json;
      });
  }
  return pending;
}

/** Pour les tests : oublie la notice chargée. */
export function resetOrnaments() {
  pending = null;
}

/**
 * Dessin d'un ornement à sa taille d'origine : coordonnées depuis le coin haut gauche du bloc.
 * Les pièces teintées aux couleurs de la guilde (`*-color<n>-…`) sont laissées de côté : leur
 * repère n'est pas calé (spec 10, § 6).
 * @returns {{ natW, natH, plate: { x, y, w, h, src, slice, borderWidth }, text: { x, y, w, h }, pieces: object[] }}
 */
export function ornamentLayout(entry) {
  const parts = entry?.parts || {};
  const pad = entry?.padding || [0, 0, 0, 0];
  const pw = PLATE_TEXT.w + pad[0] + pad[2];
  const ph = PLATE_TEXT.h + pad[1] + pad[3];
  const sideY = (p) => (p.anchor === 0 ? -ph / 2 : p.anchor === 2 ? ph / 2 - p.h : -p.h / 2) + (p.dy || 0);

  const raw = [];
  SIDES.forEach((part) => {
    const p = parts[part];
    const src = p && ornamentPart(p.file);
    if (!src) return;
    const dx = p.dx || 0;
    const dy = p.dy || 0;
    let x;
    let y;
    if (part === 'top') { x = -p.w / 2 + dx; y = -ph / 2 - p.h + dy; }
    else if (part === 'bottom') { x = -p.w / 2 + dx; y = ph / 2 + dy; }
    else { x = part === 'left' ? -pw / 2 - p.w + dx : pw / 2 + dx; y = sideY(p); }
    const axis = ANIM_AXIS[part];
    raw.push({
      part, src, x, y, w: p.w, h: p.h,
      frames: p.frames > 1 ? p.frames : 1,
      duration: p.frames > 1 ? Number(entry.animationDuration?.[axis] || 0) : 0,
      delay: p.frames > 1 ? Number(entry.animationDelay?.[axis] || 0) : 0,
    });
  });

  let minX = -pw / 2;
  let minY = -ph / 2;
  let maxX = pw / 2;
  let maxY = ph / 2;
  raw.forEach((p) => {
    minX = Math.min(minX, p.x); minY = Math.min(minY, p.y);
    maxX = Math.max(maxX, p.x + p.w); maxY = Math.max(maxY, p.y + p.h);
  });

  const bg = parts.bg;
  const [L, B, R, T] = (bg?.border || [0, 0, 0, 0]).map((v) => Math.round(v));
  // Bords dessinés : ceux de la découpe, réduits ensemble si le haut et le bas prennent plus de
  // 60 % de la hauteur de la plaque (plaques à grands bords comme Honorable ou Remarquable :
  // sinon le cadre écrase la zone du texte). Les plaques ordinaires (bords de 22) ne changent pas.
  const k = T + B > 0 ? Math.min(1, (ph * 0.6) / (T + B)) : 1;
  const [dl, db, dr, dt] = [L, B, R, T].map((v) => Math.round(v * k));
  return {
    natW: Math.ceil(maxX - minX),
    natH: Math.ceil(maxY - minY),
    plate: {
      x: Math.round(-pw / 2 - minX), y: Math.round(-ph / 2 - minY), w: Math.round(pw), h: Math.round(ph),
      src: (bg && ornamentPart(bg.file)) || null,
      slice: `${T} ${R} ${B} ${L}`,
      borderWidth: `${dt}px ${dr}px ${db}px ${dl}px`,
    },
    // Zone du texte : la plaque moins son padding (le texte que la plaque entoure).
    text: { x: Math.round(-pw / 2 - minX + pad[0]), y: Math.round(-ph / 2 - minY + pad[1]), w: PLATE_TEXT.w, h: PLATE_TEXT.h },
    pieces: raw.map((p) => ({ ...p, x: Math.round(p.x - minX), y: Math.round(p.y - minY) })),
  };
}

/**
 * Les variables CSS du défilement d'une pièce animée (spec 10.1, § 6), selon le mode de lecture :
 * - `loop` : steps(frames) jusqu'après la dernière image, puis on recommence ;
 * - `once` et `none` : steps(frames - 1) jusqu'à la dernière image, où l'on reste
 *   (animation-fill-mode: forwards ; viser au-delà s'arrêterait sur du vide).
 * `--orn-last` est la position de la dernière image (mouvement réduit, mode `none`).
 *
 * @param {{ w: number, frames: number, duration: number, delay: number }} p
 * @param {'once'|'loop'|'none'} play
 */
export function stripVars(p, play = 'once') {
  const last = -p.w * (p.frames - 1);
  const loop = play === 'loop';
  return {
    '--orn-end': `${loop ? -p.w * p.frames : last}px`,
    '--orn-last': `${last}px`,
    '--orn-steps': loop ? p.frames : Math.max(1, p.frames - 1),
    '--orn-duration': `${p.duration}s`,
    '--orn-delay': `${p.delay}s`,
  };
}
