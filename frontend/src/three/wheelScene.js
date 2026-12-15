// La roue de la fortune d'Erebor (spec 11, § 3.2), portée en Three.js depuis la maquette
// `docs/design/maquettes/roues-roue3d.reference.js` en gardant son shader, sa géométrie et sa
// caméra, pour que le rendu reste identique (comme la montagne).
//
// La face est une texture : le canvas 2D dessiné par `utils/wheelFace.js`. La scène ne tourne pas
// seule : le composant (`WheelStage3D`) tient l'unique boucle et appelle `render(theta)`.
// Comme la montagne et le socle, la roue est une « fenêtre » sombre dans tous les thèmes : ses
// teintes (or, pierre, gemme rouge) sont celles de la maquette validée, en valeurs fixes.
import * as THREE from 'three';

const TAU = Math.PI * 2;
const GOLD = [0.64, 0.49, 0.26];
const STONE = [0.34, 0.26, 0.24];
const GEM = [0.62, 0.08, 0.12];
const PEG = [0.86, 0.7, 0.4];
// Inclinaison de la roue : un peu tournée et penchée vers l'arrière, pour voir l'épaisseur du bord.
export const WHEEL_TURN = 0.3;
export const WHEEL_LEAN = -0.11;
// Le canvas est plus haut que large : la roue, puis son pied et son socle.
export const WHEEL_ASPECT = 1.22;

const VERTEX = /* glsl */ `
varying vec3 vn; varying vec3 vw; varying vec3 vl;
void main() {
  vec4 w = modelMatrix * vec4(position, 1.0);
  vw = w.xyz; vl = position;
  vn = mat3(modelMatrix) * normal;
  gl_Position = projectionMatrix * viewMatrix * w;
}`;

// Le shader de la maquette : trois lumières (chaude de face, contre-jour rouge, reflet bas),
// reflet spéculaire, liseré rouge sur les bords ; mode 1 = la face (texture), mode 2 = la pierre
// appareillée du pied et du socle.
const FRAGMENT = /* glsl */ `
uniform sampler2D tx; uniform float mode; uniform vec3 col; uniform float spec;
varying vec3 vn; varying vec3 vw; varying vec3 vl;
void main() {
  vec3 N = normalize(vn); vec3 V = normalize(cameraPosition - vw); vec3 base = col;
  if (mode > .5 && mode < 1.5) { base = texture2D(tx, vec2(.5 + vl.x * .5, .5 - vl.y * .5)).rgb; }
  if (mode > 1.5) {
    vec2 u = abs(N.y) > .5 ? vw.xz * vec2(1., 1.4) : (abs(N.x) > .5 ? vw.zy : vw.xy);
    vec2 q = floor(u * vec2(7., 12.) + vec2(floor(u.y * 12.) * .5, 0.));
    float h = fract(sin(dot(q, vec2(12.9898, 78.233))) * 43758.5453);
    float m = step(.05, fract(u.y * 12.)) * step(.03, fract(u.x * 7. + floor(u.y * 12.) * .5));
    if (N.y > .5) { m = 1.; h = .5 + .25 * h; }
    base = col * (.8 + .28 * h) * (.7 + .3 * m);
  }
  vec3 L1 = normalize(vec3(.45, .8, .95)); vec3 L2 = normalize(vec3(-.85, .3, -.45)); vec3 L3 = normalize(vec3(.1, -.7, .6));
  vec3 c = base * (vec3(.26, .19, .17) + max(dot(N, L1), 0.) * vec3(.9, .78, .62) + max(dot(N, L2), 0.) * vec3(.6, .14, .1) + max(dot(N, L3), 0.) * vec3(.16, .09, .07));
  vec3 H = normalize(L1 + V); c += pow(max(dot(N, H), 0.), 44.) * spec * vec3(1., .9, .66);
  c += pow(1. - max(dot(N, V), 0.), 3.) * vec3(.45, .1, .07) * .5;
  gl_FragColor = vec4(c, 1.);
}`;

/** Un profil tourné autour de l'axe Z : segments [r0, z0, r1, z1, (nr, nz)] (repris de `lathe()`). */
export function latheArrays(profile, steps, out = { p: [], n: [] }) {
  for (const g of profile) {
    const [r0, z0, r1, z1] = g;
    let nr = g[4];
    let nz = g[5];
    if (nr === undefined) {
      nr = -(z1 - z0);
      nz = r1 - r0;
    }
    const l = Math.hypot(nr, nz) || 1;
    nr /= l;
    nz /= l;
    for (let i = 0; i < steps; i++) {
      const a = (i / steps) * TAU;
      const b = ((i + 1) / steps) * TAU;
      const P = (r, z, t) => [Math.cos(t) * r, Math.sin(t) * r, z, Math.cos(t) * nr, Math.sin(t) * nr, nz];
      const q = [P(r0, z0, a), P(r1, z1, a), P(r1, z1, b), P(r0, z0, b)];
      for (const k of [0, 1, 2, 0, 2, 3]) {
        out.p.push(q[k][0], q[k][1], q[k][2]);
        out.n.push(q[k][3], q[k][4], q[k][5]);
      }
    }
  }
  return out;
}

/** Un pavé (repris de `box()`). */
export function boxArrays(x0, x1, y0, y1, z0, z1, out = { p: [], n: [] }) {
  const f = (a, b, c, d, nn) => {
    for (const p of [a, b, c, a, c, d]) {
      out.p.push(p[0], p[1], p[2]);
      out.n.push(nn[0], nn[1], nn[2]);
    }
  };
  const A = [x0, y0, z1]; const B = [x1, y0, z1]; const C = [x1, y1, z1]; const D = [x0, y1, z1];
  const E = [x0, y0, z0]; const F = [x1, y0, z0]; const G = [x1, y1, z0]; const H = [x0, y1, z0];
  f(A, B, C, D, [0, 0, 1]); f(F, E, H, G, [0, 0, -1]); f(B, F, G, C, [1, 0, 0]);
  f(E, A, D, H, [-1, 0, 0]); f(D, C, G, H, [0, 1, 0]); f(E, F, B, A, [0, -1, 0]);
  return out;
}

function geometry({ p, n }) {
  const g = new THREE.BufferGeometry();
  g.setAttribute('position', new THREE.Float32BufferAttribute(p, 3));
  g.setAttribute('normal', new THREE.Float32BufferAttribute(n, 3));
  return g;
}

/** Les clous d'or, un par séparation (rien au-delà de 60 parts). */
export function pegArrays(count) {
  const one = latheArrays([[0.022, 0.24, 0.022, 0.12, 1, 0], [0, 0.26, 0.022, 0.24]], 10);
  const out = { p: [], n: [] };
  for (let i = 0; i < count; i++) {
    const a = Math.PI / 2 - (i * TAU) / count;
    const cx = Math.cos(a) * 1.035;
    const cy = Math.sin(a) * 1.035;
    for (let k = 0; k < one.p.length; k += 3) out.p.push(one.p[k] + cx, one.p[k + 1] + cy, one.p[k + 2]);
    out.n.push(...one.n);
  }
  return out;
}

/**
 * @param {HTMLCanvasElement} canvas  le canvas WebGL (dans le DOM, à sa taille CSS)
 * @param {{ face: HTMLCanvasElement, onError?: (reason: string) => void }} opts
 */
export function createWheel(canvas, opts) {
  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true, premultipliedAlpha: true });
  } catch {
    opts.onError?.('no-webgl');
    return null;
  }
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.setClearColor(0x000000, 0);

  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(36, 1 / WHEEL_ASPECT, 0.5, 20);
  camera.position.set(0, 0.32, 4.7);
  camera.lookAt(0, -0.3, 0);

  const texture = new THREE.CanvasTexture(opts.face);
  // Comme la maquette : pas de retournement ni de conversion de couleurs (le shader lit le canvas tel quel).
  texture.flipY = false;
  texture.colorSpace = THREE.NoColorSpace;
  texture.anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());

  const material = (mode, col, spec) => new THREE.ShaderMaterial({
    vertexShader: VERTEX,
    fragmentShader: FRAGMENT,
    uniforms: { tx: { value: texture }, mode: { value: mode }, col: { value: new THREE.Vector3(...col) }, spec: { value: spec } },
  });

  // Le socle et le pied : tournés comme la roue, sans la pencher ni la faire tourner.
  const base = new THREE.Group();
  base.rotation.y = WHEEL_TURN;
  scene.add(base);
  const stand = boxArrays(-0.62, 0.62, -1.78, -1.52, -0.5, 0.3);
  boxArrays(-0.5, 0.5, -1.52, -1.44, -0.42, 0.22, stand);
  boxArrays(-0.15, 0.15, -1.44, -0.9, -0.36, -0.16, stand);
  base.add(new THREE.Mesh(geometry(stand), material(2, STONE, 0.08)));
  const band = boxArrays(-0.635, 0.635, -1.545, -1.505, -0.515, 0.315);
  boxArrays(-0.17, 0.17, -0.98, -0.92, -0.38, -0.14, band);
  base.add(new THREE.Mesh(geometry(band), material(0, GOLD, 0.9)));

  // La roue : tournée, penchée, puis sa rotation propre (θ) autour de son axe.
  const wheel = new THREE.Group();
  wheel.rotation.order = 'YXZ';
  wheel.rotation.y = WHEEL_TURN;
  wheel.rotation.x = WHEEL_LEAN;
  scene.add(wheel);

  const face = { p: [], n: [] };
  const ST = 160;
  for (let i = 0; i < ST; i++) {
    const a = (i / ST) * TAU;
    const b = ((i + 1) / ST) * TAU;
    face.p.push(0, 0, 0.035, Math.cos(a), Math.sin(a), 0.035, Math.cos(b), Math.sin(b), 0.035);
    face.n.push(0, 0, 1, 0, 0, 1, 0, 0, 1);
  }
  wheel.add(new THREE.Mesh(geometry(face), material(1, GOLD, 0.18)));
  wheel.add(new THREE.Mesh(geometry(latheArrays([
    [0.998, 0.02, 0.998, 0.1, -1, 0], [0.998, 0.1, 1.02, 0.135, -0.4, 1], [1.02, 0.135, 1.07, 0.135, 0, 1],
    [1.07, 0.135, 1.095, 0.105, 0.8, 0.7], [1.095, 0.105, 1.095, -0.12, 1, 0], [1.095, -0.12, 1.07, -0.15, 0.7, -0.8],
    [1.07, -0.15, 0.15, -0.15, 0, -1],
  ], 128)), material(0, GOLD, 1.0)));
  wheel.add(new THREE.Mesh(geometry(latheArrays([[0, 0.265, 0.09, 0.25], [0.09, 0.25, 0.16, 0.2], [0.16, 0.2, 0.2, 0.12], [0.2, 0.12, 0.215, 0.035]], 48)), material(0, GOLD, 1.0)));
  wheel.add(new THREE.Mesh(geometry(latheArrays([[0, 0.325, 0.055, 0.31], [0.055, 0.31, 0.075, 0.262]], 12)), material(0, GEM, 1.4)));

  const pegMaterial = material(0, PEG, 1.0);
  let pegs = null;
  let pegCount = -1;
  function setPegs(count) {
    if (count === pegCount) return;
    pegCount = count;
    if (pegs) {
      wheel.remove(pegs);
      pegs.geometry.dispose();
      pegs = null;
    }
    if (count > 0) {
      pegs = new THREE.Mesh(geometry(pegArrays(count)), pegMaterial);
      wheel.add(pegs);
    }
  }

  let theta = 0;
  function render(next = theta) {
    theta = next;
    wheel.rotation.z = -theta;
    renderer.render(scene, camera);
  }

  function resize() {
    const w = canvas.clientWidth || 1;
    const h = canvas.clientHeight || 1;
    renderer.setSize(w, h, false);
    camera.aspect = w / h;
    camera.updateProjectionMatrix();
    render();
  }
  const ro = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(resize) : null;
  ro?.observe(canvas);

  /** Le haut de la roue (où se pose le pointeur), en fraction de la largeur et de la hauteur du canvas. */
  function pointerAnchor() {
    const tip = new THREE.Vector3(0, 1.03, 0.14).applyEuler(new THREE.Euler(WHEEL_LEAN, WHEEL_TURN, 0, 'YXZ'));
    tip.project(camera);
    return { x: tip.x * 0.5 + 0.5, y: 1 - (tip.y * 0.5 + 0.5) };
  }

  const onLost = (e) => {
    e.preventDefault();
    opts.onError?.('context-lost');
  };
  canvas.addEventListener('webglcontextlost', onLost);

  resize();

  return {
    /** La face a été redessinée : la texture sera renvoyée au prochain rendu. */
    markFaceDirty() {
      texture.needsUpdate = true;
    },
    setPegs,
    render,
    resize,
    pointerAnchor,
    destroy() {
      ro?.disconnect();
      canvas.removeEventListener('webglcontextlost', onLost);
      texture.dispose();
      scene.traverse((o) => {
        o.geometry?.dispose?.();
        o.material?.dispose?.();
      });
      pegMaterial.dispose();
      renderer.dispose();
    },
  };
}
