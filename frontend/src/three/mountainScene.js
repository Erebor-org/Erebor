// Scène Three.js de la montagne d'Erebor : portage fidèle du module de référence
// (docs/design/maquettes/montagne3d.reference.js). Les shaders, la géométrie et la caméra
// sont repris tels quels ; Three.js gère le contexte, les buffers et les états de rendu.
// Seul changement dans les shaders : l'attribut de position s'appelle `position` (Three.js
// en a besoin pour compter les sommets).
//
// Différences d'usage par rapport à la référence :
// - setRunning(bool) : met la boucle en pause (hors écran, onglet caché) ;
// - reducedMotion : la scène est figée et ne se redessine qu'au besoin (survol, visite,
//   redimensionnement) ; la souris ne la fait pas pivoter ;
// - setCurrentRank(i) : change le jalon du membre sans recréer la scène.
import {
  BufferAttribute, BufferGeometry, CustomBlending, DoubleSide, Matrix4, Mesh,
  OneFactor, OneMinusSrcAlphaFactor, PerspectiveCamera, Points, RawShaderMaterial,
  Scene, SrcAlphaFactor, Vector2, WebGLRenderer,
} from 'three';
import { buildMarkers, buildMotes, buildRibbon, buildTerrain, markerT, MARKER_COUNT } from './mountainData';

const TERRAIN_VS = 'attribute vec3 position;attribute vec3 n;attribute vec3 c;uniform mat4 M;uniform mat4 VP;varying vec3 vn;varying vec3 vc;varying float vd;varying float vy;void main(){vec4 w=M*vec4(position,1.);vn=(M*vec4(n,0.)).xyz;vc=c;vy=position.y;vec4 q=VP*w;vd=q.w;gl_Position=q;}';
// Soleil couchant chaud (S) + contre-jour rouge (B) + ciel + brume lointaine + teinte chaude du dessous
const TERRAIN_FS = 'precision mediump float;varying vec3 vn;varying vec3 vc;varying float vd;varying float vy;void main(){vec3 N=normalize(vn);vec3 S=normalize(vec3(.78,.5,.38));vec3 B=normalize(vec3(-.65,.2,-.7));float d=max(dot(N,S),0.);float b=pow(max(dot(N,B),0.),1.4);float sky=.5+.5*N.y;vec3 col=vc*(vec3(.16,.1,.12)*sky+vec3(.10,.07,.09)+vec3(1.2,.9,.62)*d)+vec3(.7,.2,.22)*b*.4;col=mix(col,vec3(.11,.05,.06),smoothstep(11.,17.,vd)*.55);col=mix(col,vec3(.35,.14,.12),smoothstep(-.2,-2.6,vy)*.25);gl_FragColor=vec4(col,1.);}';
const TRAIL_VS = 'attribute vec3 position;attribute float u;attribute float sd;uniform mat4 M;uniform mat4 VP;varying float vu;varying float vs;void main(){vu=u;vs=sd;gl_Position=VP*(M*vec4(position,1.));}';
// glow=1 : halo large additif. Sinon ruban : or plein jusqu'au rang actuel (ucur), tirets clairs qui montent ensuite
const TRAIL_FS = 'precision mediump float;varying float vu;varying float vs;uniform float t;uniform float ucur;uniform float glow;void main(){float e=1.-abs(vs);if(glow>.5){gl_FragColor=vec4(1.,.66,.28,e*e*.42);return;}float done=step(vu,ucur);float dash=step(.42,fract(vu*48.-t*.7));vec3 col=mix(vec3(.98,.9,.76),vec3(1.,.8,.36),done);float a=done>.5?1.:(.3+.6*dash);a*=smoothstep(0.,.45,e);gl_FragColor=vec4(col,a);}';
const MARK_VS = 'attribute vec3 position;attribute vec3 c;attribute float id;uniform mat4 M;uniform mat4 VP;uniform float dpr;uniform float t;uniform float hov;uniform float cur;uniform float vis;varying vec3 vc;void main(){vc=c;gl_Position=VP*(M*vec4(position,1.));float s=id<cur-.5?16.:(abs(id-cur)<.5?26.:15.);if(abs(id-hov)<.5||abs(id-vis)<.5)s*=1.55;if(abs(id-cur)<.5)s*=1.+.16*sin(t*3.);gl_PointSize=s*dpr;}';
const MARK_FS = 'precision mediump float;varying vec3 vc;void main(){vec2 d=gl_PointCoord-.5;float r=length(d);if(r>.5)discard;float ring=smoothstep(.5,.43,r)*smoothstep(.3,.37,r);float core=smoothstep(.29,.08,r);vec3 col=mix(vec3(.12,.05,.06),vc,core)+vec3(1.,.88,.55)*ring;gl_FragColor=vec4(col,max(max(core,ring),.55));}';
const MOTE_VS = 'attribute vec3 position;attribute float s;uniform mat4 M;uniform mat4 VP;uniform float t;uniform float dpr;varying float a;void main(){float h=mod(position.y+t*s,5.);vec3 q=vec3(position.x+sin(t*.6+position.z*3.)*.2,-1.+h,position.z);gl_Position=VP*(M*vec4(q,1.));a=sin(h/5.*3.1416);gl_PointSize=(1.5+s*4.)*dpr;}';
const MOTE_FS = 'precision mediump float;varying float a;void main(){vec2 d=gl_PointCoord-.5;float r=length(d);if(r>.5)discard;gl_FragColor=vec4(1.,.72,.35,(1.-r*2.)*a*.8);}';

// ---------- Matrices (colonne majeure, comme la référence) ----------
const mul = (a, b) => { const r = new Array(16).fill(0); for (let c = 0; c < 4; c++) for (let rr = 0; rr < 4; rr++) for (let k = 0; k < 4; k++) r[c * 4 + rr] += a[k * 4 + rr] * b[c * 4 + k]; return r; };
const persp = (f, a, nn, ff) => { const t = 1 / Math.tan(f / 2); return [t / a, 0, 0, 0, 0, t, 0, 0, 0, 0, (ff + nn) / (nn - ff), -1, 0, 0, 2 * ff * nn / (nn - ff), 0]; };
const rotY = (a) => { const c = Math.cos(a), s = Math.sin(a); return [c, 0, -s, 0, 0, 1, 0, 0, s, 0, c, 0, 0, 0, 0, 1]; };
const rotX = (a) => { const c = Math.cos(a), s = Math.sin(a); return [1, 0, 0, 0, 0, c, s, 0, 0, -s, c, 0, 0, 0, 0, 1]; };
const tr = (x, y, z) => [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, x, y, z, 1];
const xf = (Mx, q) => [Mx[0] * q[0] + Mx[4] * q[1] + Mx[8] * q[2] + Mx[12], Mx[1] * q[0] + Mx[5] * q[1] + Mx[9] * q[2] + Mx[13], Mx[2] * q[0] + Mx[6] * q[1] + Mx[10] * q[2] + Mx[14]];
const proj = (MVP, q, w, h) => { const v = [0, 0, 0, 0]; for (let r = 0; r < 4; r++) v[r] = MVP[r] * q[0] + MVP[4 + r] * q[1] + MVP[8 + r] * q[2] + MVP[12 + r]; return [(v[0] / v[3] * 0.5 + 0.5) * w, (1 - (v[1] / v[3] * 0.5 + 0.5)) * h]; };

const geometry = (attrs, index) => {
  const geo = new BufferGeometry();
  Object.entries(attrs).forEach(([name, [array, size]]) => geo.setAttribute(name, new BufferAttribute(array, size)));
  if (index) geo.setIndex(new BufferAttribute(index, 1));
  return geo;
};

/**
 * @param {HTMLCanvasElement} canvas
 * @param {{ currentRank?: number, reducedMotion?: boolean, gridSize?: number,
 *   onFrame?: (markers: number[][]) => void, onReady?: () => void,
 *   onError?: (reason: 'no-webgl' | 'context-lost') => void }} opts
 */
export function createMountain(canvas, opts = {}) {
  const o = { currentRank: 3, reducedMotion: false, gridSize: 150, onFrame: null, onReady: null, onError: null, ...opts };

  let renderer;
  try {
    renderer = new WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'low-power' });
  } catch {
    o.onError?.('no-webgl');
    return null;
  }
  renderer.setClearColor(0x000000, 0);

  let pointer = [0, 0], hov = -1, visit = -1, paused = false, raf = 0, dead = false, running = true, dirty = true, markers2d = [];
  let cur = o.currentRank;

  // ---------- Objets ----------
  const scene = new Scene();
  const camera = new PerspectiveCamera(); // non utilisée par les shaders (matrices M et VP calculées ici)
  const M = new Matrix4(), VP = new Matrix4();
  const shared = () => ({ M: { value: M }, VP: { value: VP } });
  const material = (vertexShader, fragmentShader, uniforms, state) => new RawShaderMaterial({ vertexShader, fragmentShader, uniforms: { ...shared(), ...uniforms }, side: DoubleSide, ...state });
  const blend = (dst) => ({ transparent: true, blending: CustomBlending, blendSrc: SrcAlphaFactor, blendDst: dst, depthWrite: false });
  const add = (obj, order) => { obj.frustumCulled = false; obj.renderOrder = order; scene.add(obj); return obj; };

  const t = buildTerrain(o.gridSize);
  add(new Mesh(
    geometry({ position: [t.position, 3], n: [t.normal, 3], c: [t.color, 3] }, t.index),
    material(TERRAIN_VS, TERRAIN_FS, {}, { depthTest: true, depthWrite: true, transparent: false }),
  ), 0);

  const trailUniforms = (glow) => ({ t: { value: 0 }, ucur: { value: -1 }, glow: { value: glow } });
  const trailState = { polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2, depthTest: true };
  const glw = buildRibbon(0.24), rib = buildRibbon(0.075);
  const glowMat = material(TRAIL_VS, TRAIL_FS, trailUniforms(1), { ...blend(OneFactor), ...trailState });
  const ribMat = material(TRAIL_VS, TRAIL_FS, trailUniforms(0), { ...blend(OneMinusSrcAlphaFactor), ...trailState });
  add(new Mesh(geometry({ position: [glw.position, 3], u: [glw.u, 1], sd: [glw.sd, 1] }, glw.index), glowMat), 1);
  add(new Mesh(geometry({ position: [rib.position, 3], u: [rib.u, 1], sd: [rib.sd, 1] }, rib.index), ribMat), 2);

  let mk = buildMarkers(cur);
  const markGeo = geometry({ position: [mk.position, 3], c: [mk.color, 3], id: [mk.id, 1] });
  const markMat = material(MARK_VS, MARK_FS, { dpr: { value: 1 }, t: { value: 0 }, hov: { value: -1 }, cur: { value: cur }, vis: { value: -1 } }, { ...blend(OneMinusSrcAlphaFactor), depthTest: false });
  add(new Points(markGeo, markMat), 3);

  const em = buildMotes();
  const moteMat = material(MOTE_VS, MOTE_FS, { t: { value: 0 }, dpr: { value: 1 } }, { ...blend(OneFactor), depthTest: false });
  add(new Points(geometry({ position: [em.position, 3], s: [em.speed, 1] }), moteMat), 4);

  const applyRank = () => {
    const ucur = cur >= 0 ? markerT(cur) : -1;
    ribMat.uniforms.ucur.value = ucur;
    glowMat.uniforms.ucur.value = ucur;
    markMat.uniforms.cur.value = cur;
  };
  applyRank();

  // ---------- Boucle ----------
  let last = performance.now(), clock = 0, cy = 0, cp = 0, yaw = -0.25, dist = 12, pitch = 0.3, ready = false;
  const F = [0, 0.5, 0], sizeVec = new Vector2();
  const frame = (now) => {
    raf = 0;
    if (dead || !running) return;
    const dt = Math.min(0.05, (now - last) / 1000);
    last = now;
    if (!o.reducedMotion) clock += (!paused && visit < 0) ? dt : dt * 0.25;

    const dpr = Math.min(2, window.devicePixelRatio || 1), w = canvas.clientWidth, h = canvas.clientHeight;
    if (renderer.getPixelRatio() !== dpr) renderer.setPixelRatio(dpr);
    const size = renderer.getSize(sizeVec);
    if (size.x !== w || size.y !== h) renderer.setSize(w, h, false);

    cy += (pointer[0] * 0.7 - cy) * 0.05;
    cp += (pointer[1] * 0.18 - cp) * 0.05;
    const k = o.reducedMotion ? 1 : 0.06;
    const pts = mk.points;
    const yawT = visit >= 0 ? -Math.atan2(pts[visit][0], pts[visit][2]) + cy * 0.25 : -0.25 + Math.sin(clock * 0.13) * 0.3 + cy;
    yaw += (yawT - yaw) * k;
    dist += ((visit >= 0 ? 5.2 : 12) - dist) * k;
    pitch += ((visit >= 0 ? 0.44 : 0.3 + cp) - pitch) * k;
    const bob = visit >= 0 ? 0 : Math.sin(clock * 0.8) * 0.12;
    const Ma = mul(tr(0, bob, 0), rotY(yaw));
    const FT = visit >= 0 ? xf(Ma, [pts[visit][0], pts[visit][1] + 0.35, pts[visit][2]]) : [0, 0.5, 0];
    for (let i = 0; i < 3; i++) F[i] += (FT[i] - F[i]) * k;
    const V = mul(mul(tr(0, 0, -dist), rotX(pitch)), tr(-F[0], -F[1], -F[2]));
    const VPa = mul(persp(0.62, w / Math.max(h, 1), 0.1, 100), V);
    M.fromArray(Ma);
    VP.fromArray(VPa);

    glowMat.uniforms.t.value = clock;
    ribMat.uniforms.t.value = clock;
    const mu = markMat.uniforms;
    mu.dpr.value = dpr; mu.t.value = clock; mu.hov.value = hov; mu.vis.value = visit; mu.cur.value = cur;
    moteMat.uniforms.t.value = clock;
    moteMat.uniforms.dpr.value = dpr;

    renderer.render(scene, camera);
    dirty = false;

    const MVP = mul(VPa, Ma);
    markers2d = pts.map((q) => proj(MVP, q, w, h));
    o.onFrame?.(markers2d);
    if (!ready) { ready = true; o.onReady?.(); }
    schedule();
  };
  // Animée : une image à chaque rafraîchissement. Figée : seulement quand quelque chose change.
  function schedule() {
    if (dead || !running || raf) return;
    if (o.reducedMotion && !dirty) return;
    raf = requestAnimationFrame(frame);
  }
  const invalidate = () => { dirty = true; schedule(); };

  const onLost = (e) => { e.preventDefault(); cancelAnimationFrame(raf); raf = 0; dead = true; o.onError?.('context-lost'); };
  canvas.addEventListener('webglcontextlost', onLost);
  const resizeObserver = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(invalidate) : null;
  resizeObserver?.observe(canvas);
  schedule();

  return {
    setPointer(nx, ny) { if (!o.reducedMotion) pointer = [nx, ny]; },
    setHover(i) { if (hov !== i) { hov = i; invalidate(); } },
    setVisit(i) { if (visit !== i) { visit = i; invalidate(); } },
    setPaused(b) { paused = !!b; },
    setCurrentRank(i) {
      if (i === cur) return;
      cur = i;
      mk = buildMarkers(cur);
      markGeo.attributes.c.array.set(mk.color);
      markGeo.attributes.c.needsUpdate = true;
      applyRank();
      invalidate();
    },
    /** Met la boucle en pause (bloc hors écran, onglet caché) ou la relance. */
    setRunning(b) {
      running = !!b;
      if (!running) { cancelAnimationFrame(raf); raf = 0; return; }
      last = performance.now();
      invalidate();
    },
    /** Index du jalon le plus proche d'un point écran (px), ou -1. */
    pickMarker(x, y, radius = 22) {
      let best = -1, bd = radius;
      markers2d.forEach((p, i) => { const d = Math.hypot(p[0] - x, p[1] - y); if (d < bd) { bd = d; best = i; } });
      return best;
    },
    get markerCount() { return MARKER_COUNT; },
    destroy() {
      dead = true;
      cancelAnimationFrame(raf);
      canvas.removeEventListener('webglcontextlost', onLost);
      resizeObserver?.disconnect();
      scene.traverse((obj) => { obj.geometry?.dispose(); obj.material?.dispose(); });
      renderer.dispose();
    },
  };
}
