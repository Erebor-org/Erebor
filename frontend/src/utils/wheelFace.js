// La face des Roues (spec 11, § 3.3) : un dessin canvas 2D, pur et testable, repris de `paint()`
// dans `docs/design/maquettes/roues-roue3d.reference.js`. Il sert de texture à la roue 3D et
// d'image à plat au repli 2D.
//
// La roue est une « fenêtre » de la scène, comme la montagne : ses teintes reprennent les tokens
// et la maquette validée en valeurs fixes (bordeaux, pierre sombre, bronze, or --er-gold).
//
// Lisible de 2 à 200 parts :
//   - 2 à 48 : portrait et libellé ;
//   - 49 à 80 : portrait seul ;
//   - au-delà : parts colorées seules, sans séparations dorées au-delà de 120.
// Sans aucune image (roue des nombres), le libellé suit les mêmes seuils et prend tout le rayon.

export const FACE_SIZE = 1024;
export const MAX_LABELS = 48;
export const MAX_IMAGES = 80;
export const MAX_SEPARATORS = 120;
export const MAX_PEGS = 60;

export const FACE_COLORS = {
  wine: '#7c1828',
  stone: '#2c1c1d',
  bronze: '#4c2a16',
  gold: '#d4a648',
  hub: '#1a0e0a',
  text: '#f6eedd',
  textOnGold: '#3a1408',
  portraitBg: '#e6e6d9',
  initial: '#5a3418',
};

const FONT = 'Cinzel, Georgia, serif';

/** Ce que la face montre pour n parts. */
export function faceLayout(n, hasImages = false) {
  return {
    showImages: Boolean(hasImages) && n <= MAX_IMAGES,
    showLabels: n <= MAX_LABELS,
    showSeparators: n <= MAX_SEPARATORS,
    pegs: n <= MAX_PEGS ? n : 0,
  };
}

/** Couleur de la part i sur n : bordeaux et pierre en alternance, la dernière en bronze si n est impair. */
export function sliceColor(i, n) {
  if (n % 2 === 1 && n > 1 && i === n - 1) return FACE_COLORS.bronze;
  return i % 2 === 0 ? FACE_COLORS.wine : FACE_COLORS.stone;
}

/** Libellé tronqué avec « … » pour tenir dans maxW (mesuré par ctx). */
export function fitLabel(ctx, label, maxW) {
  let t = String(label ?? '');
  if (ctx.measureText(t).width <= maxW) return t;
  while (t.length > 1 && ctx.measureText(`${t}…`).width > maxW) t = t.slice(0, -1);
  return `${t}…`;
}

/** Clé de la face : on ne redessine que si elle change. */
export function faceKey(segments, highlight, loaded = '') {
  return `${segments.map((s) => `${s.label}~${s.image || ''}`).join('|')}#${highlight}#${loaded}`;
}

/**
 * Dessine la face dans ctx (un canvas carré de `size` px).
 * @param {CanvasRenderingContext2D} ctx
 * @param {{ label: string, image?: string|null }[]} segments
 * @param {{ size?: number, highlight?: number, image?: (url: string) => (CanvasImageSource|null) }} options
 *   `image(url)` rend l'image chargée, ou null tant qu'elle ne l'est pas (on dessine l'initiale).
 * @returns {ReturnType<typeof faceLayout>}
 */
export function drawWheelFace(ctx, segments, { size = FACE_SIZE, highlight = -1, image = () => null } = {}) {
  const n = segments.length;
  const c = size / 2;
  const R = size / 2 - 3;
  ctx.clearRect(0, 0, size, size);
  const hasImages = segments.some((s) => s.image);
  const layout = faceLayout(n, hasImages);
  if (!n) {
    // Personne dans la roue : une face de pierre unie, pour que la roue ne paraisse pas vide.
    ctx.beginPath();
    ctx.arc(c, c, R, 0, Math.PI * 2);
    ctx.fillStyle = FACE_COLORS.stone;
    ctx.fill();
    drawHub(ctx, c, R);
    return layout;
  }
  const seg = (Math.PI * 2) / n;

  // Les parts
  for (let i = 0; i < n; i++) {
    const a0 = i * seg - Math.PI / 2;
    const a1 = (i + 1) * seg - Math.PI / 2;
    ctx.beginPath();
    ctx.moveTo(c, c);
    ctx.arc(c, c, R, a0, a1);
    ctx.closePath();
    if (i === highlight) {
      const g = ctx.createRadialGradient(c, c, R * 0.2, c, c, R);
      g.addColorStop(0, '#fff1c2');
      g.addColorStop(0.55, '#e8c46a');
      g.addColorStop(1, '#a8761f');
      ctx.fillStyle = g;
    } else {
      ctx.fillStyle = sliceColor(i, n);
    }
    ctx.fill();
  }

  // Ombre du creux et reflet du bord
  const sh = ctx.createRadialGradient(c, c, R * 0.15, c, c, R);
  sh.addColorStop(0, 'rgba(0,0,0,.45)');
  sh.addColorStop(0.35, 'rgba(0,0,0,0)');
  sh.addColorStop(0.9, 'rgba(255,220,160,.06)');
  sh.addColorStop(1, 'rgba(0,0,0,.35)');
  ctx.fillStyle = sh;
  ctx.beginPath();
  ctx.arc(c, c, R, 0, Math.PI * 2);
  ctx.fill();

  // Les séparations dorées
  if (layout.showSeparators && n > 1) {
    ctx.strokeStyle = FACE_COLORS.gold;
    ctx.lineWidth = n <= MAX_PEGS ? 3 : 1.6;
    for (let i = 0; i < n; i++) {
      const a = i * seg - Math.PI / 2;
      ctx.beginPath();
      ctx.moveTo(c + Math.cos(a) * R * 0.2, c + Math.sin(a) * R * 0.2);
      ctx.lineTo(c + Math.cos(a) * R, c + Math.sin(a) * R);
      ctx.stroke();
    }
  }

  // Portraits et libellés
  const rp = n > 24 ? R * 0.86 : R * 0.8;
  const ps = Math.min(R * 0.19, 2 * rp * Math.sin(seg / 2) * 0.84);
  const showImg = layout.showImages && ps >= 16;
  for (let i = 0; i < n; i++) {
    const mid = (i + 0.5) * seg - Math.PI / 2;
    const s = segments[i];
    if (showImg) {
      const px = c + Math.cos(mid) * rp;
      const py = c + Math.sin(mid) * rp;
      const im = s.image ? image(s.image) : null;
      ctx.save();
      ctx.beginPath();
      ctx.arc(px, py, ps / 2, 0, Math.PI * 2);
      ctx.closePath();
      ctx.fillStyle = FACE_COLORS.portraitBg;
      ctx.fill();
      if (im) {
        ctx.clip();
        ctx.drawImage(im, px - ps / 2, py - ps / 2, ps, ps);
      } else {
        ctx.fillStyle = FACE_COLORS.initial;
        ctx.font = `700 ${Math.round(ps * 0.5)}px ${FONT}`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText((s.label || '?').charAt(0).toUpperCase(), px, py + 1);
      }
      ctx.restore();
      ctx.beginPath();
      ctx.arc(px, py, ps / 2, 0, Math.PI * 2);
      ctx.lineWidth = Math.max(2, ps * 0.07);
      ctx.strokeStyle = i === highlight ? FACE_COLORS.wine : FACE_COLORS.gold;
      ctx.stroke();
    }
    if (layout.showLabels) {
      const fs = Math.max(15, Math.min(40, R * seg * 0.42));
      const rOut = showImg ? rp - ps / 2 - 12 : R * 0.93;
      const rIn = R * 0.25;
      ctx.save();
      ctx.translate(c, c);
      ctx.rotate(mid);
      ctx.font = `700 ${Math.round(fs)}px ${FONT}`;
      ctx.textAlign = 'right';
      ctx.textBaseline = 'middle';
      const t = fitLabel(ctx, s.label, rOut - rIn);
      ctx.lineWidth = Math.max(3, fs * 0.16);
      ctx.strokeStyle = i === highlight ? 'rgba(255,240,200,.7)' : 'rgba(0,0,0,.65)';
      ctx.strokeText(t, rOut, 0);
      ctx.fillStyle = i === highlight ? FACE_COLORS.textOnGold : FACE_COLORS.text;
      ctx.fillText(t, rOut, 0);
      ctx.restore();
    }
  }

  drawHub(ctx, c, R);
  return { ...layout, showImages: showImg };
}

function drawHub(ctx, c, R) {
  ctx.beginPath();
  ctx.arc(c, c, R * 0.2, 0, Math.PI * 2);
  ctx.fillStyle = FACE_COLORS.hub;
  ctx.fill();
  ctx.lineWidth = 4;
  ctx.strokeStyle = FACE_COLORS.gold;
  ctx.stroke();
}
