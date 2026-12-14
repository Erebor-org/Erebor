// Géométrie de la salle de l'armée d'Erebor, reprise du module de référence
// (docs/design/maquettes/salle-armee.reference.js, buildScene()) : sol dallé et tapis,
// estrade et grande porte, murs de roche, voûte et stalactites, piliers, braseros, rais de
// lumière, 8 bataillons (un par palier) avec leurs étendards, la table ronde et le registre
// des enrôleurs. Aucun appel à WebGL ou Three.js ici : tableaux prêts pour des buffers.
//
// Différences avec la référence :
// - les membres viennent de l'API : { classIndex, tier, role, days } ;
// - les bataillons se resserrent quand ils sont trop nombreux pour tenir entre l'entrée et
//   les marches de la porte (la maquette n'avait pas plus de 37 membres par palier) ;
// - les enrôleurs au-delà de quatre forment une rangée derrière le pupitre ;
// - les sprites sont triés une seule fois (la caméra est fixe) : aucun scintillement.

import { displaySex } from '@/utils/classes';

export const TIER_COUNT = 8;
/** Couleurs des paliers dans la scène (liserés des estrades, toiles des étendards). */
export const TIER_COLORS = [[0.45, 0.58, 0.36], [0.33, 0.55, 0.6], [0.42, 0.44, 0.66], [0.83, 0.62, 0.24], [0.66, 0.2, 0.22], [0.55, 0.3, 0.58], [0.85, 0.42, 0.18], [0.94, 0.86, 0.62]];
/** Hauteur d'un personnage (TS de la référence). */
export const SPRITE_SIZE = 0.82;
/** Atlas des personnages : cases de 128 × 256 px, 16 par ligne, 2 images par classe. */
export const ATLAS = { width: 2048, height: 1024, cell: [128, 256], perRow: 16 };

const Z0 = 9, ZD = -16, XW = 9.5;
const RTZ = -10.6, RTY = 0.02; // table ronde
const EZ = 3.9; // pupitre des enrôleurs
const SX = 0.64, SZ = 0.74, GAP = 2.5; // espacement des personnages, écart entre bataillons
const MIN_SZ = 0.42, MIN_GAP = 1.4;
const FRONT = [3.4, 2.6]; // premier rang des bataillons, à gauche et à droite
const BACK = -11.6; // dernier rang possible (avant les marches de la porte)
const MAX_COLS = 8;
const PILLARS_Z = [6, 1.8, -2.4, -6.6, -10.8, -15];

export const CAMERA = { target: [0, 0.2, -4.6], dist: 17.5, pitch: 0.4, fov: 0.75, fogA: 16, fogB: 34 };
/** Caméra plus haute et plus reculée sur un écran étroit (la salle doit tenir en largeur). */
export function cameraFor(aspect) {
  if (aspect >= 1.45) return { ...CAMERA };
  const k = Math.min(1.75, 1.45 / Math.max(aspect, 0.4));
  // la cible recule avec la caméra : le bas du cadre reste sur le sol de la salle (pas de vide devant l'entrée)
  return { ...CAMERA, dist: CAMERA.dist * k, pitch: CAMERA.pitch + 0.12 * (k - 1), target: [0, 0.2, CAMERA.target[2] - 2.2 * (k - 1)] };
}

export const hash = (i, j) => { const x = Math.sin(i * 127.1 + j * 311.7) * 43758.5453; return x - Math.floor(x); };
const vn = (x, y) => {
  const i = Math.floor(x), j = Math.floor(y), fx = x - i, fy = y - j;
  const u = fx * fx * (3 - 2 * fx), v = fy * fy * (3 - 2 * fy);
  const a = hash(i, j), b = hash(i + 1, j), c = hash(i, j + 1), d = hash(i + 1, j + 1);
  return a + (b - a) * u + (c - a) * v + (a - b - c + d) * u * v;
};
const fbm = (x, y) => { let s = 0, a = 0.5, f = 1; for (let o = 0; o < 5; o++) { s += a * vn(x * f, y * f); f *= 2.03; a *= 0.5; } return s; };
const mix = (a, b, k) => [a[0] + (b[0] - a[0]) * k, a[1] + (b[1] - a[1]) * k, a[2] + (b[2] - a[2]) * k];
const vaultY = (x, z) => 8.2 + 3.2 * Math.cos(Math.min(1, Math.abs(x) / 11) * Math.PI / 2) + (fbm(x * 0.45 + 3, z * 0.45 + 7) - 0.5) * 2.2;

/** Rangs de la table ronde, dans l'ordre de placement, et rang des enrôleurs (noms sans accents). */
export const ROUND_TABLE_RANKS = ['vieux roi', 'main du roi', 'conseiller'];
export const ENROLLER_RANK = 'enroleur';
const plain = (s) => (s || '').toString().normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();

/** Place d'un membre dans la salle : 'table', 'enrol' ou null (son bataillon). */
export function hallRole(rankName) {
  const n = plain(rankName);
  if (ROUND_TABLE_RANKS.includes(n)) return 'table';
  if (n === ENROLLER_RANK) return 'enrol';
  return null;
}

/**
 * Membres du registre → membres de la salle (même ordre).
 * @param {{ classKey: string, tierIndex: number, rank?: { name: string }, days: number|null }[]} list
 * @param {string[]} classKeys ordre des classes = ordre des cases de l'atlas
 */
export function toHallMembers(list, classKeys) {
  return list.map((m) => ({
    classIndex: classKeys.indexOf(m.classKey),
    // Pose de l'atlas : femme (case paire) ou homme (case impaire), comme le portrait du membre.
    female: displaySex(m) === 1,
    tier: Math.max(0, m.tierIndex ?? 0),
    role: hallRole(m.rank?.name),
    rankKey: plain(m.rank?.name),
    days: m.days ?? 0,
  }));
}

/**
 * Bataillons d'un côté de l'allée : colonnes, rangées, espacements. Si l'ensemble dépasse la
 * profondeur disponible, on réduit d'abord les écarts entre bataillons, puis l'espacement
 * des rangées.
 */
export function sideLayout(counts, front) {
  const shapes = counts.map((n) => {
    const cols = Math.min(MAX_COLS, Math.max(3, Math.ceil(Math.sqrt(n * 1.4))));
    return { n, cols, rows: Math.max(1, Math.ceil(n / cols)) };
  });
  const avail = front - BACK;
  const rowSteps = shapes.reduce((s, g) => s + g.rows - 1, 0);
  const gaps = Math.max(0, shapes.length - 1);
  let gap = GAP, sz = SZ;
  if (rowSteps * sz + gaps * gap > avail) {
    gap = Math.max(MIN_GAP, (avail - rowSteps * sz) / Math.max(gaps, 1));
    if (rowSteps * sz + gaps * gap > avail) sz = Math.max(MIN_SZ, (avail - gaps * gap) / Math.max(rowSteps, 1));
  }
  let z = front;
  return shapes.map((g) => {
    const d = (g.rows - 1) * sz;
    const out = { ...g, sz, zf: z, d };
    z -= d + gap;
    return out;
  });
}

/** Géométrie à facettes : chaque triangle a sa normale, sa couleur, un id (-1 : décor) et une ondulation. */
function geometryBuilder() {
  const P = [], N = [], C = [], I = [], W = [];
  const tri = (a, b, c, col, id, w, ref) => {
    const ux = b[0] - a[0], uy = b[1] - a[1], uz = b[2] - a[2], vx = c[0] - a[0], vy = c[1] - a[1], vz = c[2] - a[2];
    let nx = uy * vz - uz * vy, ny = uz * vx - ux * vz, nz = ux * vy - uy * vx;
    const l = Math.hypot(nx, ny, nz);
    if (l < 1e-9) return;
    nx /= l; ny /= l; nz /= l;
    if (ref) {
      const cx = (a[0] + b[0] + c[0]) / 3 - ref[0], cy = (a[1] + b[1] + c[1]) / 3 - ref[1], cz = (a[2] + b[2] + c[2]) / 3 - ref[2];
      if (nx * cx + ny * cy + nz * cz < 0) { nx = -nx; ny = -ny; nz = -nz; }
    }
    const ws = Array.isArray(w) ? w : [w || 0, w || 0, w || 0];
    [a, b, c].forEach((v, i) => { P.push(v[0], v[1], v[2]); N.push(nx, ny, nz); C.push(col[0], col[1], col[2]); I.push(id); W.push(ws[i]); });
  };
  const up = (a, b, c, col, id) => {
    const ux = b[0] - a[0], uz = b[2] - a[2], vx = c[0] - a[0], vz = c[2] - a[2];
    if (uz * vx - ux * vz >= 0) tri(a, b, c, col, id); else tri(a, c, b, col, id);
  };
  const lathe = (prof, seg, col, o, id, ref, ph) => {
    const rf = ref || [o[0], o[1] + (prof[0][1] + prof[prof.length - 1][1]) / 2, o[2]];
    const a0 = ph || 0;
    for (let i = 0; i < prof.length - 1; i++) {
      const [r0, y0] = prof[i], [r1, y1] = prof[i + 1];
      const cc = prof[i][2] || col;
      for (let j = 0; j < seg; j++) {
        const A = a0 + j / seg * Math.PI * 2, B = a0 + (j + 1) / seg * Math.PI * 2;
        const p00 = [o[0] + r0 * Math.cos(A), o[1] + y0, o[2] + r0 * Math.sin(A)], p01 = [o[0] + r0 * Math.cos(B), o[1] + y0, o[2] + r0 * Math.sin(B)];
        const p10 = [o[0] + r1 * Math.cos(A), o[1] + y1, o[2] + r1 * Math.sin(A)], p11 = [o[0] + r1 * Math.cos(B), o[1] + y1, o[2] + r1 * Math.sin(B)];
        tri(p00, p01, p11, cc, id, 0, rf);
        tri(p00, p11, p10, cc, id, 0, rf);
      }
    }
  };
  const box = (c, s, col, id, ang, w) => {
    const ca = Math.cos(ang || 0), sa = Math.sin(ang || 0);
    const Pt = (x, y, z) => [c[0] + x * ca - z * sa, c[1] + y, c[2] + x * sa + z * ca];
    const hx = s[0] / 2, hy = s[1] / 2, hz = s[2] / 2;
    const v = [Pt(-hx, -hy, -hz), Pt(hx, -hy, -hz), Pt(hx, hy, -hz), Pt(-hx, hy, -hz), Pt(-hx, -hy, hz), Pt(hx, -hy, hz), Pt(hx, hy, hz), Pt(-hx, hy, hz)];
    [[0, 1, 2, 3], [4, 5, 6, 7], [0, 1, 5, 4], [3, 2, 6, 7], [0, 3, 7, 4], [1, 2, 6, 5]]
      .forEach((q) => { tri(v[q[0]], v[q[1]], v[q[2]], col, id, w, c); tri(v[q[0]], v[q[2]], v[q[3]], col, id, w, c); });
  };
  const done = () => ({
    position: new Float32Array(P), normal: new Float32Array(N), color: new Float32Array(C), id: new Float32Array(I), wave: new Float32Array(W),
  });
  return { tri, up, lathe, box, done };
}

/** Étendard d'un palier : hampe, pointe dorée, traverse et toile ondulante. Renvoie le centre de la toile. */
function banner(H, bid, k, x, y, z, hgt, face, sc) {
  const col0 = TIER_COLORS[k], g0 = (col0[0] + col0[1] + col0[2]) / 3;
  const col = col0.map((v) => (v * 0.6 + g0 * 0.4) * 0.85), ca = Math.cos(face), sa = Math.sin(face);
  H.box([x, y + hgt / 2, z], [0.035 * sc, hgt, 0.035 * sc], [0.32, 0.22, 0.13], bid, 0);
  H.lathe([[0, hgt + 0.01 * sc], [0.04 * sc, hgt + 0.01 * sc], [0, hgt + 0.09 * sc]], 6, [0.95, 0.76, 0.32], [x, y, z], bid);
  const fw = 0.56 * sc, fh = 0.72 * sc, nx = 6, ny = 6, top = y + hgt - 0.04 * sc;
  H.box([x + fw / 2 * ca, top + 0.01 * sc, z + fw / 2 * sa], [fw + 0.06 * sc, 0.025 * sc, 0.025 * sc], [0.45, 0.31, 0.17], bid, face);
  const Q = (u, v) => { const notch = v > 0.999 ? 0.22 * fh * (1 - Math.abs(u - 0.5) * 2) : 0; return [x + u * fw * ca, top - v * fh + notch, z + u * fw * sa]; };
  const ref = [x + fw / 2 * ca, top - fh / 2, z + fw / 2 * sa - 5];
  for (let i = 0; i < nx; i++) for (let j = 0; j < ny; j++) {
    const u0 = i / nx, u1 = (i + 1) / nx, v0 = j / ny, v1 = (j + 1) / ny;
    const c = j === 0 ? [0.95, 0.76, 0.32] : (i === 0 || i === nx - 1 ? col.map((q) => q * 0.8) : col);
    const a = Q(u0, v0), b = Q(u1, v0), cc = Q(u1, v1), d = Q(u0, v1);
    H.tri(a, b, cc, c, bid, [u0, u1, u1], ref);
    H.tri(a, cc, d, c, bid, [u0, u1, u0], ref);
  }
  return [x + fw / 2 * ca, top - fh * 0.42, z + fw / 2 * sa];
}

/** Le décor fixe : sol, tapis, estrade, porte, roche, voûte, stalactites, piliers, braseros. */
function buildRoom(H) {
  const gold = [0.66, 0.52, 0.3], stone = [0.27, 0.22, 0.21], stoneD = [0.17, 0.13, 0.13];
  const T = 1.25;
  for (let x = -XW; x < XW; x += T) for (let z = ZD; z < Z0; z += T) {
    const h = hash(Math.round(x * 4), Math.round(z * 4)), c = mix(stoneD, stone, 0.25 + h * 0.5);
    H.up([x, 0, z], [x + T, 0, z], [x + T, 0, z + T], c, -1);
    H.up([x, 0, z], [x + T, 0, z + T], [x, 0, z + T], c, -1);
  }
  for (let z = ZD; z <= Z0; z += T * 3) H.box([0, 0.006, z], [XW * 2, 0.012, 0.05], [0.55, 0.4, 0.18], -1, 0);
  H.box([0, 0.012, (Z0 + ZD) / 2 + 1.5], [2.1, 0.02, Z0 - ZD - 3], [0.3, 0.1, 0.1], -1, 0);
  [-1.08, 1.08].forEach((x) => H.box([x, 0.016, (Z0 + ZD) / 2 + 1.5], [0.09, 0.03, Z0 - ZD - 3], gold, -1, 0));
  // l'estrade et la grande porte
  for (let i = 0; i < 4; i++) H.box([0, 0.09 + i * 0.18, ZD + 3.4 - i * 0.7], [8 - i * 1.2, 0.18 + i * 0.36, 1.4], i % 2 ? stone : [0.31, 0.24, 0.22], -1, 0);
  H.box([0, 3.9, ZD + 0.25], [5.6, 7.4, 0.3], [0.36, 0.25, 0.14], -1, 0);
  H.box([0, 3.6, ZD + 0.42], [4.4, 6.6, 0.12], [0.55, 0.38, 0.17], -1, 0);
  H.box([0, 3.6, ZD + 0.5], [0.12, 6.4, 0.06], gold, -1, 0);
  for (let i = 0; i < 4; i++) {
    H.box([-1.1, 1.4 + i * 1.5, ZD + 0.52], [1.6, 0.08, 0.05], gold, -1, 0);
    H.box([1.1, 1.4 + i * 1.5, ZD + 0.52], [1.6, 0.08, 0.05], gold, -1, 0);
  }
  H.tri([-3.2, 7.6, ZD + 0.3], [3.2, 7.6, ZD + 0.3], [0, 9.6, ZD + 0.3], [0.36, 0.25, 0.14], -1, 0, [0, 8, ZD - 3]);
  H.tri([-2.2, 7.9, ZD + 0.36], [2.2, 7.9, ZD + 0.36], [0, 9.1, ZD + 0.36], gold, -1, 0, [0, 8, ZD - 3]);
  // la roche : murs bruts, fond, voûte et stalactites
  const rockC = (x, y, z) => mix([0.2, 0.14, 0.12], [0.38, 0.29, 0.24], fbm(x * 0.35 + z * 0.21, y * 0.4 + z * 0.13));
  const sheet = (Pf, nu, nv, ref) => {
    const V = [];
    for (let j = 0; j <= nv; j++) { V.push([]); for (let i = 0; i <= nu; i++) V[j].push(Pf(i / nu, j / nv)); }
    for (let j = 0; j < nv; j++) for (let i = 0; i < nu; i++) {
      const a = V[j][i], b = V[j][i + 1], c = V[j + 1][i], d = V[j + 1][i + 1];
      const m = [(a[0] + d[0]) / 2, (a[1] + d[1]) / 2, (a[2] + d[2]) / 2];
      const col = rockC(m[0], m[1], m[2]);
      H.tri(a, b, c, col, -1, 0, ref(m));
      H.tri(b, d, c, col, -1, 0, ref(m));
    }
  };
  [-1, 1].forEach((sd) => sheet((u, v) => {
    const z = ZD - 1 + u * (Z0 - ZD + 4), y = v * 9.5;
    return [sd * (XW + 0.4 + (fbm(z * 0.5 + 11 * sd, y * 0.5) - 0.5) * 2.4 + Math.pow(v, 2) * -0.8), y, z];
  }, 34, 12, (m) => [sd * 40, m[1], m[2]]));
  sheet((u, v) => { const x = -XW - 1.5 + u * (2 * XW + 3), y = v * 11; return [x, y, ZD - 0.7 - (fbm(x * 0.5 + 2, y * 0.5 + 9) - 0.2) * 1.6]; }, 30, 14, (m) => [m[0], m[1], ZD - 30]);
  sheet((u, v) => { const x = -XW - 1.5 + u * (2 * XW + 3), z = ZD - 1.2 + v * (Z0 - ZD + 5); return [x, vaultY(x, z), z]; }, 30, 30, (m) => [m[0], 60, m[2]]);
  for (let i = 0; i < 46; i++) {
    const x = (hash(i, 61) - 0.5) * 2 * (XW - 1), z = ZD + 1 + hash(i, 67) * (Z0 - ZD - 2), y0 = vaultY(x, z) + 0.3, len = 0.8 + hash(i, 71) * 2.2, r = 0.18 + hash(i, 73) * 0.3;
    H.lathe([[r, 0, [0.3, 0.22, 0.19]], [r * 0.55, -len * 0.5], [0, -len]], 6, [0.24, 0.17, 0.15], [x, y0, z], -1);
  }
  // le cadre de la porte, taillé dans la roche
  H.box([-3.2, 3.9, ZD + 0.2], [0.8, 8, 0.6], stone, -1, 0);
  H.box([3.2, 3.9, ZD + 0.2], [0.8, 8, 0.6], stone, -1, 0);
  H.box([0, 7.9, ZD + 0.2], [7.2, 0.7, 0.6], stone, -1, 0);
  // les piliers
  for (let z = 6; z > ZD + 2; z -= 4.2) [-7.3, 7.3].forEach((x) => {
    H.lathe([[0.95, 0], [0.95, 0.4], [0.75, 0.5], [0.66, 0.7], [0.62, 8.6], [0.82, 8.9], [1.0, 9.4], [1.0, 10]], 8, stone, [x, 0, z], -1, null, Math.PI / 8);
    [1.7, 6.2].forEach((y) => H.lathe([[0.665, y], [0.665, y + 0.22]], 8, gold, [x, 0, z], -1, [x, y + 0.11, z], Math.PI / 8));
  });
  // les braseros le long de l'allée
  const fires = [];
  for (let z = 6.5; z > ZD + 5; z -= 5) [-1.7, 1.7].forEach((x) => fires.push([x, z]));
  fires.forEach((f) => {
    H.lathe([[0.22, 0], [0.16, 0.08], [0.07, 0.15], [0.06, 0.95], [0.32, 1.05], [0.38, 1.25], [0, 1.25]], 8, [0.32, 0.24, 0.16], [f[0], 0, f[1]], -1);
    H.lathe([[0.3, 1.24, [1, 0.5, 0.15]], [0.18, 1.55, [1, 0.7, 0.25]], [0, 1.95]], 7, [0.95, 0.72, 0.42], [f[0], 0, f[1]], -1);
  });
  // la table ronde
  H.lathe([[0.1, RTY], [0.08, RTY + 0.08], [0.07, RTY + 0.3], [0.55, RTY + 0.32, [0.42, 0.24, 0.13]], [0.58, RTY + 0.37, [0.5, 0.3, 0.16]], [0, RTY + 0.38, [0.5, 0.3, 0.16]]], 24, [0.3, 0.2, 0.12], [0, 0, RTZ], -1);
  H.lathe([[0.46, RTY + 0.385], [0.51, RTY + 0.385]], 36, gold, [0, 0, RTZ], -1, [0, RTY, RTZ]);
  H.lathe([[0.1, RTY + 0.38, [1, 0.6, 0.2]], [0.06, RTY + 0.48], [0, RTY + 0.58]], 8, [1, 0.86, 0.42], [0, 0, RTZ], -1);
  // le registre des enrôleurs : pupitre, livre ouvert, encrier
  H.box([0, 0.42, EZ], [1.5, 0.84, 0.6], [0.32, 0.21, 0.13], -1, 0);
  H.box([0, 0.86, EZ], [1.62, 0.05, 0.7], [0.45, 0.3, 0.17], -1, 0);
  H.box([-0.2, 0.92, EZ], [0.42, 0.06, 0.32], [0.9, 0.86, 0.74], -1, -0.15);
  H.box([0.2, 0.92, EZ], [0.42, 0.06, 0.32], [0.88, 0.84, 0.72], -1, 0.15);
  H.box([0, 0.93, EZ], [0.04, 0.07, 0.34], [0.5, 0.12, 0.12], -1, 0);
  H.lathe([[0.06, 0.89], [0.06, 1.0], [0.02, 1.03], [0, 1.05]], 8, [0.12, 0.12, 0.16], [0.62, 0, EZ - 0.1], -1);
  return fires;
}

/**
 * Place les membres : un bataillon par palier (côtés alternés, du plus jeune devant au plus
 * ancien au fond), la table ronde au fond de l'allée, les enrôleurs autour du registre.
 * @param {{ classIndex: number, tier: number, role: 'table'|'enrol'|null, days: number }[]} members
 * @returns anchors (centre de chaque personnage), slots (position au sol, groupe, case de
 *   l'atlas, phase), groups (effectif et géométrie de chaque bataillon).
 */
export function layoutHall(members) {
  const groups = Array.from({ length: TIER_COUNT }, () => []);
  const table = [], enrol = [];
  members.forEach((m, i) => {
    if (m.role === 'table') table.push(i);
    else if (m.role === 'enrol') enrol.push(i);
    else groups[Math.min(TIER_COUNT - 1, Math.max(0, m.tier))].push(i);
  });
  const anchors = new Array(members.length);
  const slots = [];
  const pose = (i, k) => (typeof members[i].female === 'boolean' ? (members[i].female ? 0 : 1) : (i * 7 + k) % 2);
  const cell = (i, k) => (members[i].classIndex >= 0 ? members[i].classIndex * 2 + pose(i, k) : -1);
  const put = (i, X, Y, Z, k, ph) => {
    anchors[i] = [X, Y + SPRITE_SIZE * 0.5, Z];
    slots.push({ index: i, x: X, y: Y - 0.04, z: Z, cell: cell(i, k), phase: ph });
  };
  const sides = [
    sideLayout(groups.filter((_, k) => k % 2 === 0).map((g) => g.length), FRONT[0]),
    sideLayout(groups.filter((_, k) => k % 2 === 1).map((g) => g.length), FRONT[1]),
  ];
  const battalions = groups.map((gr, k) => {
    gr.sort((a, b) => (members[a].days ?? 0) - (members[b].days ?? 0) || a - b);
    const side = k % 2 ? 1 : -1;
    const { cols, rows, sz, zf, d } = sides[k % 2][Math.floor(k / 2)];
    const w = (cols - 1) * SX;
    const cx = side * Math.max(1.95 + w / 2 + 0.35, 4.6 - w / 2), cz = zf - d / 2;
    const ph = 0.06 + k * 0.05;
    gr.forEach((i, n) => {
      const r = Math.floor(n / cols), inRow = r === rows - 1 ? gr.length - r * cols : cols, c = n % cols;
      const X = cx + (c - (inRow - 1) / 2) * SX + (hash(n, k) - 0.5) * 0.08;
      const Z = zf - r * sz + (hash(k, n) - 0.5) * 0.06;
      put(i, X, ph, Z, k, c * 0.45 + r * 0.9 + k * 1.7);
    });
    return { tier: k, count: gr.length, side, cols, rows, w, d, cx, cz, zf, height: ph };
  });
  table.sort((a, b) => ROUND_TABLE_RANKS.indexOf(members[a].rankKey) - ROUND_TABLE_RANKS.indexOf(members[b].rankKey) || a - b);
  table.forEach((i, n) => {
    const a = Math.PI * 0.5 + (n - (table.length - 1) / 2) * (Math.PI * 2 / Math.max(table.length, 1));
    put(i, Math.cos(a) * 1.05, RTY, RTZ + Math.sin(a) * 0.82 - 0.15, members[i].tier, n * 0.9);
  });
  enrol.forEach((i, n) => {
    if (n < 4) {
      put(i, (n < 2 ? -1 : 1) * (1.15 + (n % 2) * 0.55), 0, EZ - 0.25 - (n % 2) * 0.35, members[i].tier, 2 + n);
    } else { // rangée derrière le pupitre, dans l'allée
      const r = Math.floor((n - 4) / 4), c = (n - 4) % 4;
      put(i, -1.2 + c * 0.8, 0, EZ - 1.05 - r * 0.6, members[i].tier, 2 + n);
    }
  });
  return { anchors, slots, battalions, table, enrol };
}

/** Sommets des personnages (6 par quad) dans l'ordre d'affichage : de l'arrière vers l'avant. */
export function spriteBuffers(slots, depthOf) {
  const order = slots.map((s, j) => j);
  const depth = slots.map((s) => depthOf(s));
  order.sort((a, b) => (depth[b] - depth[a]) || (a - b)); // tri stable : profondeur puis rang
  const n = slots.length;
  const position = new Float32Array(n * 18), corner = new Float32Array(n * 12), cell = new Float32Array(n * 6);
  const phase = new Float32Array(n * 6), member = new Float32Array(n * 6);
  const Q = [[-0.5, 0], [0.5, 0], [0.5, 1], [-0.5, 0], [0.5, 1], [-0.5, 1]];
  order.forEach((j, o) => {
    const s = slots[j];
    Q.forEach((q, v) => {
      const k = o * 6 + v;
      position.set([s.x, s.y, s.z], k * 3);
      corner.set(q, k * 2);
      cell[k] = s.cell;
      phase[k] = s.phase;
      member[k] = s.index;
    });
  });
  return { position, corner, cell, phase, member, count: n * 6 };
}

/**
 * Toute la salle pour une liste de membres : décor et étendards (une géométrie), positions
 * des étiquettes, emblèmes, rais de lumière, braises, lumières.
 */
export function buildHall(members) {
  const H = geometryBuilder();
  const fires = buildRoom(H);
  const layout = layoutHall(members);
  const nm = members.length;
  const banners = [], bannerLabels = [];
  layout.battalions.forEach((b) => {
    const k = b.tier, ph = b.height;
    H.box([b.cx, ph / 2, b.cz], [b.w + 0.9, ph, b.d + 0.9], [0.24, 0.18, 0.17], -1, 0);
    H.box([b.cx, ph + 0.004, b.cz + b.d / 2 + 0.45], [b.w + 0.9, 0.012, 0.05], TIER_COLORS[k], -1, 0);
    // l'étendard : hors du bataillon, côté mur, entre deux piliers, toile tournée vers l'extérieur
    const zm = b.zf - b.d / 2, bx = b.cx + b.side * (b.w / 2 + 0.55), BH = 1.7, BS = 1.05;
    let bz = zm, best = -1e9;
    for (let t = 0; t <= 20; t++) {
      const z = b.zf - b.d * t / 20;
      const dz = Math.min(...PILLARS_Z.map((pz) => Math.abs(z - pz)));
      const score = Math.min(dz, 1.1) - 0.25 * Math.abs(z - zm);
      if (score > best) { best = score; bz = z; }
    }
    banners[k] = banner(H, nm + k, k, bx, 0, bz, BH, b.side > 0 ? 0 : Math.PI, BS);
    bannerLabels[k] = [bx, BH + 0.04 * BS, bz];
  });
  // emblème d'Erebor (porte, sol) et icônes de rang sur les toiles : [x, y, z, u, v] et intensité
  const LG = [], LK = [];
  const quad = (A, B, C, D, k) => {
    [[A, 0, 0], [B, 1, 0], [C, 1, 1], [A, 0, 0], [C, 1, 1], [D, 0, 1]].forEach((q) => { LG.push(q[0][0], q[0][1], q[0][2], q[1], q[2]); LK.push(k); });
  };
  const gz = ZD + 0.62, gy = 4.4, gs = 1.55;
  quad([-gs, gy + gs, gz], [gs, gy + gs, gz], [gs, gy - gs, gz], [-gs, gy - gs, gz], 1);
  const fz = -2, fs = 1.15;
  quad([-fs, 0.035, fz - fs], [fs, 0.035, fz - fs], [fs, 0.035, fz + fs], [-fs, 0.035, fz + fs], 0.72);
  const logoVertices = 12;
  banners.forEach((b, k) => {
    const z = b[2] + 0.08, y = b[1] + 0.02, h = 0.27;
    [[[-h, y + h, z], 0, 0], [[h, y + h, z], 1, 0], [[h, y - h, z], 1, 1], [[-h, y + h, z], 0, 0], [[h, y - h, z], 1, 1], [[-h, y - h, z], 0, 1]]
      .forEach((q) => { LG.push(b[0] + q[0][0], q[0][1], q[0][2], (k + q[1]) / 8, q[2]); LK.push(0.95); });
  });
  const lg = new Float32Array(LG), count = LG.length / 5;
  const emblems = { position: new Float32Array(count * 3), uv: new Float32Array(count * 2), k: new Float32Array(LK), logoVertices };
  for (let v = 0; v < count; v++) { emblems.position.set(lg.subarray(v * 5, v * 5 + 3), v * 3); emblems.uv.set(lg.subarray(v * 5 + 3, v * 5 + 5), v * 2); }
  // rais de lumière tombant de la voûte
  const beamsAt = [[0.4, 1.5], [-0.6, -4.5], [0.8, -10]];
  const BP = [], BV = [];
  beamsAt.forEach((b) => {
    const top = vaultY(b[0], b[1]) + 0.5, w0 = 0.7, w1 = 1.9;
    [[1, 0], [0, 1]].forEach((ax) => {
      const q = (sx, y, w) => [b[0] + ax[0] * sx * w + (top - y) * 0.12, y, b[1] + ax[1] * sx * w + (top - y) * 0.05];
      const A = q(-1, top, w0), B = q(1, top, w0), C = q(1, 0, w1), D = q(-1, 0, w1);
      [A, B, C, A, C, D].forEach((p, k) => { BP.push(p[0], p[1], p[2]); BV.push([0, 0, 1, 0, 1, 1][k], [-1, 1, 1, -1, 1, -1][k]); });
    });
  });
  // braises : au-dessus des braseros, devant la porte, dans les rais
  const EP = [], ES = [];
  fires.forEach((f, j) => { for (let i = 0; i < 14; i++) { EP.push(f[0] + (hash(i, j) - 0.5) * 0.4, hash(j, i) * 3, f[1] + (hash(i + 3, j) - 0.5) * 0.4); ES.push(0.3 + hash(i, j + 9) * 0.5); } });
  for (let i = 0; i < 50; i++) { EP.push((hash(i, 41) - 0.5) * 6, hash(i, 43) * 8, ZD + 1 + hash(i, 47) * 3); ES.push(0.1 + hash(i, 49) * 0.2); }
  beamsAt.forEach((b, j) => { for (let i = 0; i < 24; i++) { EP.push(b[0] + (hash(i, j + 80) - 0.5) * 1.6, hash(i, j + 90), b[1] + (hash(i, j + 95) - 0.5) * 1.6); ES.push(0.05 + hash(i, j + 99) * 0.12); } });
  return {
    room: H.done(),
    layout,
    banners,
    bannerLabels,
    pois: { table: [0, RTY + 1.75, RTZ], enrol: [0, 1.75, EZ] },
    emblems,
    beams: { position: new Float32Array(BP), uv: new Float32Array(BV) },
    motes: { position: new Float32Array(EP), speed: new Float32Array(ES), height: 3.2 },
    lights: new Float32Array(fires.map((f) => [f[0], 1.9, f[1]]).concat([[0, 3, ZD + 2.5]]).flat()),
  };
}
