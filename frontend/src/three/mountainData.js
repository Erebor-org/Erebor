// Géométrie de la montagne d'Erebor v2, reprise du module de référence
// (docs/design/maquettes/montagne-v2.reference.js, méthode init()) : massif enneigé qui
// remplit la largeur, porte d'Erebor au pied, autel des légendes au sommet, sentier en
// lacets sur la face avant, 8 jalons et braises. Relief procédural déterministe.
// Aucun appel à WebGL ou Three.js ici : ce module renvoie des tableaux prêts à mettre dans
// des buffers (et se teste seul).

export const MARKER_COUNT = 8;
export const SCALE = 3.3; // échelle horizontale (S de la référence)
const HS = 4.6; // hauteur du pic
/** Centre du pic, en coordonnées normalisées (x, z). */
export const PEAK = [0, -0.45];
/** Emprise du massif, en coordonnées normalisées. */
const X0 = -2.8, X1 = 2.8, Z0 = -1.7, Z1 = 1.15;
/** Rapport lignes / colonnes de la grille (240 × 130 dans la référence). */
const GRID_RATIO = 130 / 240;

const hash = (i, j) => { const x = Math.sin(i * 127.1 + j * 311.7) * 43758.5453; return x - Math.floor(x); };
const vn = (x, y) => {
  const i = Math.floor(x), j = Math.floor(y), fx = x - i, fy = y - j;
  const u = fx * fx * (3 - 2 * fx), v = fy * fy * (3 - 2 * fy);
  const a = hash(i, j), b = hash(i + 1, j), c = hash(i, j + 1), d = hash(i + 1, j + 1);
  return a + (b - a) * u + (c - a) * v + (a - b - c + d) * u * v;
};
const fbm = (x, y) => { let s = 0, a = 0.5, f = 1; for (let k = 0; k < 5; k++) { s += a * vn(x * f, y * f); f *= 2.03; a *= 0.5; } return s; };
const ridge = (x, y) => { let s = 0, a = 0.5, f = 1; for (let k = 0; k < 5; k++) { let n = 1 - Math.abs(vn(x * f, y * f) * 2 - 1); n *= n; s += a * n; f *= 2.1; a *= 0.5; } return s; };
const sm = (a, b, t) => { let k = (t - a) / (b - a); k = k < 0 ? 0 : (k > 1 ? 1 : k); return k * k * (3 - 2 * k); };
const mix = (a, b, k) => [a[0] + (b[0] - a[0]) * k, a[1] + (b[1] - a[1]) * k, a[2] + (b[2] - a[2]) * k];

/**
 * Hauteur du massif : grand pic concave au centre-arrière, contreforts de part et d'autre,
 * chaînes en arrière-plan, creux de lac devant.
 */
export const hTop = (x, z) => {
  const dx = x - PEAK[0], dz = (z - PEAK[1]) * 1.15, rr = Math.hypot(dx, dz) + (fbm(x * 3 + 1, z * 3 + 5) - 0.5) * 0.06;
  const k = Math.max(0, 1 - rr / 1.15);
  let peak = HS * Math.pow(k, 1.75) + ridge(x * 3.1 + 1.3, z * 3.1 + 0.7) * 0.6 * Math.min(1, k * 2.2) * (1 - k * 0.5);
  const cap = HS * 0.97;
  if (peak > cap) peak = cap + (peak - cap) * 0.15;
  const ax = Math.abs(x);
  const hills = (0.35 + ridge(x * 1.25 + 5.3, z * 1.5 + 2.1) * 1.5 + (fbm(x * 2.4, z * 2.4) - 0.5) * 0.4) * sm(0.12, 0.7, ax + Math.max(0, -z) * 0.6) * sm(1.05, 0.45, z);
  const back = (1.2 + ridge(x * 0.9 + 11, z * 0.9 + 4) * 2.2) * sm(-0.7, -1.3, z);
  let h = Math.max(peak, hills, back * 0.9) + (fbm(x * 5 + 3, z * 5 + 8) - 0.5) * 0.08;
  h -= sm(0.55, 0.95, z) * 1.1;
  return h;
};

/** Position sur le sentier (0 en bas, 1 au sommet) d'un jalon. */
export const markerT = (k) => 0.04 + k / (MARKER_COUNT - 1) * 0.92;
/** Coordonnées (x, z) normalisées du sentier : lacets sur la face avant, de la porte au sommet. */
export const pathXZ = (t) => {
  const tt = Math.pow(t, 0.85);
  return [PEAK[0] + (0.34 * (1 - tt) + 0.012) * Math.sin(tt * Math.PI * 7), 0.36 - tt * (0.36 - PEAK[1])];
};

/** Nombre de lignes de la grille pour un nombre de colonnes donné (240 → 130, 120 → 65). */
export const gridRows = (columns) => Math.round(columns * GRID_RATIO);

/** Maillage du massif (grille rectangulaire, sans dessous), couleurs roche, rouille et neige. */
export function buildTerrain(columns = 240) {
  const NX = columns, NZ = gridRows(columns), E = 0.004, S = SCALE;
  const verts = (NX + 1) * (NZ + 1);
  const position = new Float32Array(verts * 3), normal = new Float32Array(verts * 3), color = new Float32Array(verts * 3);
  const rockD = [0.2, 0.18, 0.21], rockL = [0.44, 0.43, 0.48], rust = [0.42, 0.25, 0.19], rustL = [0.56, 0.36, 0.26], snow = [0.9, 0.93, 0.99];
  let v = 0;
  for (let j = 0; j <= NZ; j++) for (let i = 0; i <= NX; i++) {
    const x = X0 + (X1 - X0) * i / NX, z = Z0 + (Z1 - Z0) * j / NZ, y = hTop(x, z);
    const dx = (hTop(x + E, z) - hTop(x - E, z)) / (2 * E * S), dz = (hTop(x, z + E) - hTop(x, z - E)) / (2 * E * S);
    const l = Math.hypot(dx, 1, dz), n = [-dx / l, 1 / l, -dz / l];
    const nz = fbm(x * 9 + 2, z * 9 + 4), slope = 1 - n[1];
    const onPeak = sm(0.15, 0.5, Math.max(0, 1 - Math.hypot(x - PEAK[0], (z - PEAK[1]) * 1.15) / 1.15));
    const strata = 0.5 + 0.5 * Math.sin(y * 20 + fbm(x * 6, z * 6) * 6);
    let col = mix(mix(rust, rustL, nz), mix(rockD, rockL, nz * 0.5 + strata * 0.4), onPeak);
    const snowAmt = Math.min(1, (1 - sm(0.42, 0.7, slope)) * sm(0.7 - onPeak * 0.4, 1.3 - onPeak * 0.5, y + (nz - 0.5) * 0.7) + sm(3.4, 4.2, y) * 0.8);
    col = mix(col, snow, snowAmt);
    if (y < 0.02) col = mix(col, [0.14, 0.13, 0.16], 0.6);
    position.set([x * S, y, z * S], v * 3);
    normal.set(n, v * 3);
    color.set(col, v * 3);
    v++;
  }
  const index = new Uint32Array(NX * NZ * 6);
  let q = 0;
  for (let j = 0; j < NZ; j++) for (let i = 0; i < NX; i++) {
    const a = j * (NX + 1) + i, b = a + 1, c = a + NX + 1, d = c + 1;
    index.set([a, c, b, b, c, d], q);
    q += 6;
  }
  return { position, normal, color, index };
}

/**
 * Ruban du sentier (largeur w). La référence le dessine en TRIANGLE_STRIP ; Three.js n'a
 * pas ce mode, donc la bande est convertie en triangles indexés (même rendu).
 */
export function buildRibbon(w) {
  const NS = 260, S = SCALE, n = (NS + 1) * 2;
  const position = new Float32Array(n * 3), u = new Float32Array(n), sd = new Float32Array(n);
  let v = 0;
  for (let k = 0; k <= NS; k++) {
    const t = k / NS, a = pathXZ(Math.max(0, t - 0.002)), b = pathXZ(Math.min(1, t + 0.002)), m = pathXZ(t);
    let tx = b[0] - a[0], tz = b[1] - a[1];
    const tl = Math.hypot(tx, tz) || 1;
    tx /= tl; tz /= tl;
    const sx = -tz, sz = tx, wn = w / S;
    for (const side of [-1, 1]) {
      const x = m[0] + sx * wn * side, z = m[1] + sz * wn * side;
      position.set([x * S, hTop(x, z) + 0.06, z * S], v * 3);
      u[v] = t;
      sd[v] = side;
      v++;
    }
  }
  const index = new Uint32Array((n - 2) * 3);
  for (let i = 0; i < n - 2; i++) index.set([i, i + 1, i + 2], i * 3);
  return { position, u, sd, index };
}

/** Les 8 jalons : positions 3D et couleurs selon le rang actuel. */
export function buildMarkers(currentRank) {
  const S = SCALE, position = new Float32Array(MARKER_COUNT * 3), color = new Float32Array(MARKER_COUNT * 3), id = new Float32Array(MARKER_COUNT);
  const points = [];
  for (let k = 0; k < MARKER_COUNT; k++) {
    const q = pathXZ(markerT(k)), p = [q[0] * S, hTop(q[0], q[1]) + 0.16, q[1] * S];
    points.push(p);
    position.set(p, k * 3);
    color.set(k < currentRank ? [0.9, 0.68, 0.28] : (k === currentRank ? [1, 0.84, 0.44] : [0.82, 0.76, 0.7]), k * 3);
    id[k] = k;
  }
  return { position, color, id, points };
}

/** Braises dorées qui montent devant le massif. */
export function buildMotes(count = 60) {
  const position = new Float32Array(count * 3), speed = new Float32Array(count);
  for (let i = 0; i < count; i++) {
    const a = hash(i, 3) * 6.28, r = 1.2 + hash(i, 7) * 2.6;
    position.set([r * Math.cos(a), hash(i, 11) * 5, r * Math.sin(a)], i * 3);
    speed[i] = 0.12 + hash(i, 13) * 0.3;
  }
  return { position, speed };
}

/**
 * Objets taillés de la référence : la porte d'Erebor au pied du sentier (façade, colonnes,
 * fronton, porte lumineuse, marches, braseros), l'autel des légendes au sommet (dais à
 * colonnes, gemme) et le plan d'eau du lac. Renvoie aussi les lueurs (points additifs),
 * les rais de lumière de l'autel, les deux lumières ponctuelles et les points d'ancrage des
 * étiquettes « La porte d'Erebor » et « L'autel des légendes ».
 */
export function buildProps() {
  const S = SCALE;
  const OP = [], ON = [], OC = [], OE = [];
  const otri = (a, b, c, col, e, ref) => {
    const ux = b[0] - a[0], uy = b[1] - a[1], uz = b[2] - a[2], vx = c[0] - a[0], vy = c[1] - a[1], vz = c[2] - a[2];
    let nx = uy * vz - uz * vy, ny = uz * vx - ux * vz, nz = ux * vy - uy * vx;
    const l = Math.hypot(nx, ny, nz);
    if (l < 1e-9) return;
    nx /= l; ny /= l; nz /= l;
    if (ref) {
      const cx = (a[0] + b[0] + c[0]) / 3 - ref[0], cy = (a[1] + b[1] + c[1]) / 3 - ref[1], cz = (a[2] + b[2] + c[2]) / 3 - ref[2];
      if (nx * cx + ny * cy + nz * cz < 0) { nx = -nx; ny = -ny; nz = -nz; }
    }
    [a, b, c].forEach((p) => { OP.push(p[0], p[1], p[2]); ON.push(nx, ny, nz); OC.push(col[0], col[1], col[2]); OE.push(e || 0); });
  };
  const obox = (c, s, col, ang, e) => {
    const ca = Math.cos(ang || 0), sa = Math.sin(ang || 0), P = (x, y, z) => [c[0] + x * ca - z * sa, c[1] + y, c[2] + x * sa + z * ca];
    const hx = s[0] / 2, hy = s[1] / 2, hz = s[2] / 2;
    const v = [P(-hx, -hy, -hz), P(hx, -hy, -hz), P(hx, hy, -hz), P(-hx, hy, -hz), P(-hx, -hy, hz), P(hx, -hy, hz), P(hx, hy, hz), P(-hx, hy, hz)];
    [[0, 1, 2, 3], [4, 5, 6, 7], [0, 1, 5, 4], [3, 2, 6, 7], [0, 3, 7, 4], [1, 2, 6, 5]].forEach((q) => {
      otri(v[q[0]], v[q[1]], v[q[2]], col, e, c);
      otri(v[q[0]], v[q[2]], v[q[3]], col, e, c);
    });
  };
  const olathe = (prof, seg, col, o, e, ph) => {
    const rf = [o[0], o[1] + (prof[0][1] + prof[prof.length - 1][1]) / 2, o[2]];
    for (let i = 0; i < prof.length - 1; i++) for (let j = 0; j < seg; j++) {
      const A = (ph || 0) + j / seg * 6.2832, B = (ph || 0) + (j + 1) / seg * 6.2832, r0 = prof[i][0], y0 = prof[i][1], r1 = prof[i + 1][0], y1 = prof[i + 1][1];
      const p00 = [o[0] + r0 * Math.cos(A), o[1] + y0, o[2] + r0 * Math.sin(A)], p01 = [o[0] + r0 * Math.cos(B), o[1] + y0, o[2] + r0 * Math.sin(B)];
      const p10 = [o[0] + r1 * Math.cos(A), o[1] + y1, o[2] + r1 * Math.sin(A)], p11 = [o[0] + r1 * Math.cos(B), o[1] + y1, o[2] + r1 * Math.sin(B)];
      otri(p00, p01, p11, prof[i][2] || col, e, rf);
      otri(p00, p11, p10, prof[i][2] || col, e, rf);
    }
  };
  const gold = [0.92, 0.7, 0.3], stoneL = [0.5, 0.43, 0.4], stoneD = [0.27, 0.21, 0.2], fire = [1, 0.62, 0.22];

  // La porte : façade taillée dans le pied du pic, colonnes, fronton, porte lumineuse, braseros
  const GZn = 0.36, GS = 0.42, GX = 0, GZ = GZn * S, GY = hTop(0, GZn + 0.05) - 0.02;
  const GL = (x, y, z) => [GX + x * GS, GY + y * GS, GZ + z * GS];
  const gbox = (c, sz, col, ang, e) => obox(c, sz.map((v) => v * GS), col, ang, e);
  gbox(GL(0, 1.1, -0.75), [2.4, 2.4, 1.3], stoneD, 0);
  gbox(GL(0, 1.08, -0.1), [1.7, 2.16, 0.26], stoneL, 0);
  gbox(GL(0, 2.24, -0.05), [1.95, 0.2, 0.34], stoneL, 0);
  gbox(GL(0, 2.24, 0.125), [1.8, 0.05, 0.02], gold, 0);
  gbox(GL(0, 0.66, 0.04), [0.84, 1.32, 0.06], [0.07, 0.04, 0.04], 0);
  [-0.55, 0.55].forEach((x) => { gbox(GL(x, 0.68, 0.13), [0.17, 1.36, 0.17], stoneL, 0); gbox(GL(x, 1.38, 0.13), [0.25, 0.07, 0.23], gold, 0); });
  gbox(GL(0, 1.47, 0.13), [1.32, 0.16, 0.25], stoneL, 0);
  gbox(GL(0, 1.47, 0.26), [1.15, 0.04, 0.02], gold, 0);
  otri(GL(-0.66, 1.55, 0.14), GL(0.66, 1.55, 0.14), GL(0, 1.88, 0.14), stoneL, 0, GL(0, 1.6, -1));
  otri(GL(-0.4, 1.58, 0.17), GL(0.4, 1.58, 0.17), GL(0, 1.79, 0.17), gold, 0, GL(0, 1.6, -1));
  const dz = 0.085, doorC = [1, 0.8, 0.45], dw = 0.31, dh = 0.8;
  otri(GL(-dw, 0.04, dz), GL(dw, 0.04, dz), GL(dw, dh, dz), doorC, 1, GL(0, 0.5, -1));
  otri(GL(-dw, 0.04, dz), GL(dw, dh, dz), GL(-dw, dh, dz), doorC, 1, GL(0, 0.5, -1));
  for (let i = 0; i < 14; i++) {
    const a0 = i / 14 * Math.PI, a1 = (i + 1) / 14 * Math.PI;
    otri(GL(0, dh, dz), GL(Math.cos(a0) * dw, dh + Math.sin(a0) * dw, dz), GL(Math.cos(a1) * dw, dh + Math.sin(a1) * dw, dz), doorC, 1, GL(0, 0.5, -1));
  }
  gbox(GL(0, 0.58, dz + 0.01), [0.025, 1.08, 0.01], [0.55, 0.3, 0.1], 0, 0.6);
  for (let i = 0; i < 6; i++) gbox(GL(-0.6 + i * 0.24, 1.98, 0.04), [0.05, 0.16, 0.03], [1, 0.72, 0.38], 0, 1);
  gbox(GL(0, 0.02, 0.4), [1.3, 0.1, 0.34], stoneL, 0);
  gbox(GL(0, -0.05, 0.7), [1.55, 0.1, 0.34], stoneL, 0);
  gbox(GL(0, -0.12, 1.0), [1.8, 0.1, 0.34], stoneL, 0);
  [-0.9, 0.9].forEach((x) => {
    const o = GL(x, 0, 0.5);
    const sc = (pr) => pr.map((q) => [q[0] * GS, q[1] * GS, q[2]]);
    olathe(sc([[0.09, 0], [0.06, 0.05], [0.035, 0.08], [0.035, 0.34], [0.11, 0.38], [0.13, 0.46], [0, 0.46]]), 8, [0.35, 0.26, 0.17], o);
    olathe(sc([[0.1, 0.45, [1, 0.5, 0.15]], [0.06, 0.58], [0, 0.72]]), 7, fire, o, 1);
  });

  // L'autel, petit, tout en haut du pic
  const TX = PEAK[0] * S, TZ = PEAK[1] * S, TY = hTop(PEAK[0], PEAK[1]) - 0.02, AK = 0.3;
  olathe([[0, TY + 0.1 * AK, [0.56, 0.49, 0.45]], [0.52 * AK, TY + 0.1 * AK], [0.58 * AK, TY + 0.03 * AK], [0.62 * AK, TY - 0.06]], 14, stoneL, [TX, 0, TZ]);
  olathe([[0.47 * AK, TY + 0.106 * AK], [0.53 * AK, TY + 0.106 * AK]], 28, gold, [TX, 0, TZ]);
  const NPIL = 7, PR = 0.42 * AK, pil = [];
  for (let i = 0; i < NPIL; i++) {
    const a = i / NPIL * 6.2832 + 0.2, px = TX + Math.cos(a) * PR, pz = TZ + Math.sin(a) * PR;
    pil.push([px, pz]);
    obox([px, TY + 0.38 * AK, pz], [0.075 * AK, 0.56 * AK, 0.075 * AK], stoneL, -a);
    obox([px, TY + 0.68 * AK, pz], [0.11 * AK, 0.05 * AK, 0.11 * AK], gold, -a, 0.15);
  }
  for (let i = 0; i < NPIL; i++) {
    const p0 = pil[i], p1 = pil[(i + 1) % NPIL], len = Math.hypot(p1[0] - p0[0], p1[1] - p0[1]);
    obox([(p0[0] + p1[0]) / 2, TY + 0.73 * AK, (p0[1] + p1[1]) / 2], [len + 0.06 * AK, 0.06 * AK, 0.07 * AK], stoneL, Math.atan2(p1[1] - p0[1], p1[0] - p0[0]));
  }
  obox([TX, TY + 0.21 * AK, TZ], [0.26 * AK, 0.22 * AK, 0.17 * AK], stoneD, 0.2);
  obox([TX, TY + 0.335 * AK, TZ], [0.3 * AK, 0.035 * AK, 0.21 * AK], gold, 0.2);
  olathe([[0, 0], [0.075 * AK, 0.11 * AK], [0, 0.23 * AK]], 4, [1, 0.93, 0.72], [TX, TY + 0.44 * AK, TZ], 1, 0.3);

  // Le plan d'eau du lac, devant le massif
  const wc = [0.1, 0.12, 0.17];
  otri([-40, -0.02, 1.2], [40, -0.02, 1.2], [40, -0.02, 30], wc, 0, [0, -5, 5]);
  otri([-40, -0.02, 1.2], [40, -0.02, 30], [-40, -0.02, 30], wc, 0, [0, -5, 5]);

  // Lueurs (points additifs) : porte, braseros, fronton, gemme de l'autel
  const doorW = GL(0, 0.6, 0.45), gemW = [TX, TY + 0.55 * AK, TZ];
  const GLP = [], GLC = [], GLS = [], GLH = [];
  const glow = (p, c, s, ph) => { GLP.push(p[0], p[1], p[2]); GLC.push(c[0], c[1], c[2]); GLS.push(s); GLH.push(ph); };
  glow(GL(0, 0.6, 0.25), [1, 0.7, 0.32], 3.4 * GS, 0);
  glow(GL(0, 0.65, 0.3), [1, 0.85, 0.5], 1.4 * GS, 1.3);
  glow(GL(-0.9, 0.62, 0.5), [1, 0.55, 0.2], 0.7 * GS, 2);
  glow(GL(0.9, 0.62, 0.5), [1, 0.55, 0.2], 0.7 * GS, 3.1);
  glow(GL(0, 1.98, 0.1), [1, 0.7, 0.35], 1.6 * GS, 4);
  glow(gemW, [1, 0.9, 0.62], 1.1, 0.5);
  glow(gemW, [1, 0.97, 0.85], 0.38, 2.4);

  // Rai de lumière de l'autel : 4 plans croisés, étroits en bas
  const BMP = [], BMV = [];
  [[1, 0], [0, 1], [0.7, 0.7], [0.7, -0.7]].forEach((ax) => {
    const q = (sx, y, w) => [TX + ax[0] * sx * w, y, TZ + ax[1] * sx * w];
    const y0 = TY + 0.18, y1 = TY + 3.5;
    const A = q(-1, y0, 0.018), B = q(1, y0, 0.018), C = q(1, y1, 0.12), D = q(-1, y1, 0.12);
    [A, B, C, A, C, D].forEach((p, k) => { BMP.push(p[0], p[1], p[2]); BMV.push([0, 0, 1, 0, 1, 1][k], [-1, 1, 1, -1, 1, -1][k]); });
  });

  const f32 = (a) => new Float32Array(a);
  return {
    objects: { position: f32(OP), normal: f32(ON), color: f32(OC), emissive: f32(OE) },
    glows: { position: f32(GLP), color: f32(GLC), size: f32(GLS), phase: f32(GLH) },
    beams: { position: f32(BMP), uv: f32(BMV) },
    /** Deux lumières ponctuelles : la porte et la gemme de l'autel (position, couleur). */
    lights: { position: f32([...doorW, ...gemW]), color: f32([1.3, 0.75, 0.35, 1.2, 1.0, 0.7]) },
    /** Ancres des étiquettes : [porte, autel]. */
    pois: [GL(0, 2.7, -0.1), [TX, TY + 0.45, TZ]],
  };
}
