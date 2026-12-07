// Géométrie de la montagne d'Erebor, reprise telle quelle du module de référence
// (docs/design/maquettes/montagne3d.reference.js) : relief procédural déterministe,
// île flottante, sentier en lacets, 8 jalons et braises. Aucun appel à WebGL ou Three.js
// ici : ce module renvoie des tableaux prêts à mettre dans des buffers (et se teste seul).

export const MARKER_COUNT = 8;
export const SCALE = 3.3; // échelle horizontale (S de la référence)
const HS = 2.6; // échelle verticale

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

// Côte irrégulière de l'île
const edge = (x, z) => Math.hypot(x, z) + (fbm(x * 3 + 7, z * 3 + 3) - 0.5) * 0.18;
const g = (x, z, cx, cz, s, a) => a * Math.exp(-((x - cx) ** 2 + (z - cz) ** 2) / s);

/** Hauteur du dessus : pic principal, 4 sommets secondaires et arêtes. */
export const hTop = (x, z) => {
  const r = edge(x, z), m = sm(1.0, 0.7, r);
  const base = g(x, z, 0, -0.02, 0.15, 1.0) + g(x, z, 0.36, -0.24, 0.045, 0.42) + g(x, z, -0.4, -0.1, 0.055, 0.36) + g(x, z, 0.14, 0.3, 0.035, 0.2) + g(x, z, -0.22, 0.34, 0.045, 0.18);
  const rd = ridge(x * 2.7 + 1.3, z * 2.7 + 0.7);
  return m * (0.06 + base * 0.95 + rd * 0.24 * (0.3 + base)) * HS;
};
/** Hauteur du dessous rocheux de l'île. */
const hBot = (x, z) => {
  const r = edge(x, z);
  if (r >= 1) return 0;
  const k = Math.pow(1 - Math.min(1, r * r), 0.55);
  return -k * (1.7 + 1.5 * fbm(x * 2.4 + 5, z * 2.4 + 9));
};

/** Position sur le sentier (0 en bas, 1 au sommet) d'un jalon. */
export const markerT = (k) => 0.04 + k / (MARKER_COUNT - 1) * 0.92;
/** Coordonnées (x, z) normalisées du sentier en lacets. */
export const pathXZ = (t) => {
  const r = 0.84 * (1 - t) + 0.03, ph = 0.1 + Math.sin(t * Math.PI * 3.2) * 0.72;
  return [r * Math.sin(ph), r * Math.cos(ph)];
};

/** Maillage du terrain (dessus et dessous), couleurs suivant le relief. */
export function buildTerrain(gridSize = 150) {
  const NG = gridSize, step = 2 / NG, E = 0.004, S = SCALE;
  const verts = (NG + 1) * (NG + 1) * 2;
  const position = new Float32Array(verts * 3), normal = new Float32Array(verts * 3), color = new Float32Array(verts * 3);
  const I = [], inside = [];
  const low = [0.16, 0.18, 0.11], earth = [0.34, 0.27, 0.21], rockD = [0.27, 0.22, 0.21], rockL = [0.47, 0.41, 0.38], snow = [0.94, 0.92, 0.89];
  for (let j = 0; j <= NG; j++) for (let i = 0; i <= NG; i++) inside.push(edge(-1 + i * step, -1 + j * step) < 1.0);
  let v = 0;
  const build = (top, off) => {
    const f = top ? hTop : hBot;
    for (let j = 0; j <= NG; j++) for (let i = 0; i <= NG; i++) {
      const x = -1 + i * step, z = -1 + j * step, y = f(x, z);
      const dx = (f(x + E, z) - f(x - E, z)) / (2 * E * S), dz = (f(x, z + E) - f(x, z - E)) / (2 * E * S);
      let n = top ? [-dx, 1, -dz] : [dx, -1, dz];
      const l = Math.hypot(n[0], n[1], n[2]);
      n = n.map((q) => q / l);
      const nz = fbm(x * 9 + 2, z * 9 + 4);
      let col;
      if (top) { // herbe et terre en bas, roche sur les pentes, neige en altitude sauf parois raides
        const slope = 1 - n[1];
        col = mix(mix(low, earth, sm(0.3, 1.5, y)), mix(rockD, rockL, nz), sm(0.2, 0.48, slope));
        col = mix(col, snow, sm(1.75, 2.35, y + (nz - 0.5) * 0.7) * (1 - sm(0.5, 0.75, slope)));
      } else { // dessous rocheux de l'île
        col = mix(mix([0.24, 0.16, 0.13], [0.11, 0.07, 0.07], sm(-0.2, -2.4, y)), [0.32, 0.22, 0.17], (nz - 0.4) * 0.6);
      }
      position.set([x * S, y, z * S], v * 3);
      normal.set(n, v * 3);
      color.set(col, v * 3);
      v++;
    }
    for (let j = 0; j < NG; j++) for (let i = 0; i < NG; i++) {
      const a = j * (NG + 1) + i, b = a + 1, c = a + NG + 1, d = c + 1;
      if (!(inside[a] && inside[b] && inside[c] && inside[d])) continue;
      if (top) I.push(off + a, off + c, off + b, off + b, off + c, off + d);
      else I.push(off + a, off + b, off + c, off + b, off + d, off + c);
    }
  };
  build(true, 0);
  build(false, (NG + 1) * (NG + 1));
  return { position, normal, color, index: new Uint32Array(I) };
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
      position.set([x * S, hTop(x, z) + 0.05, z * S], v * 3);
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

/** Braises dorées qui montent autour de l'île. */
export function buildMotes(count = 60) {
  const position = new Float32Array(count * 3), speed = new Float32Array(count);
  for (let i = 0; i < count; i++) {
    const a = hash(i, 3) * 6.28, r = 1.2 + hash(i, 7) * 2.6;
    position.set([r * Math.cos(a), hash(i, 11) * 5, r * Math.sin(a)], i * 3);
    speed[i] = 0.12 + hash(i, 13) * 0.3;
  }
  return { position, speed };
}
