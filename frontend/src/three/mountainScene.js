// Scène Three.js de la montagne d'Erebor v2 : portage du module de référence
// (docs/design/maquettes/montagne-v2.reference.js). Les shaders, la géométrie et la caméra
// sont repris tels quels ; Three.js gère le contexte, les buffers et les états de rendu.
// Seul changement dans les shaders : l'attribut de position s'appelle `position` (Three.js
// en a besoin pour compter les sommets).
//
// Différences d'usage par rapport à la référence :
// - setRunning(bool) : met la boucle en pause (hors écran, onglet caché) ;
// - reducedMotion : la scène est figée et ne se redessine qu'au besoin (survol, visite,
//   redimensionnement, atlas chargé) ; la souris ne la fait pas pivoter ;
// - setCurrentRank(i) : change le jalon du membre sans recréer la scène ;
// - onFrame(markers, pois) : positions écran des jalons et des deux étiquettes (porte, autel).
import {
  BufferAttribute, BufferGeometry, CustomBlending, DoubleSide, LinearFilter, LinearMipmapLinearFilter,
  Matrix4, Mesh, OneFactor, OneMinusSrcAlphaFactor, PerspectiveCamera, Points, RawShaderMaterial,
  Scene, SrcAlphaFactor, TextureLoader, Vector2, WebGLRenderer,
} from 'three';
import { buildMarkers, buildMotes, buildProps, buildRibbon, buildTerrain, markerT, MARKER_COUNT } from './mountainData';
import rankAtlasUrl from '@/assets/rangs/rangs-atlas.png';

// Roche éclairée par un soleil froid, contre-jour rose, deux lumières chaudes (porte, autel), brume lointaine
const TERRAIN_VS = 'attribute vec3 position;attribute vec3 n;attribute vec3 c;uniform mat4 M;uniform mat4 VP;varying vec3 vn;varying vec3 vc;varying float vd;varying float vy;varying vec3 vw;void main(){vec4 w=M*vec4(position,1.);vn=(M*vec4(n,0.)).xyz;vc=c;vy=position.y;vw=position;vec4 q=VP*w;vd=q.w;gl_Position=q;}';
const TERRAIN_FS = 'precision mediump float;uniform vec3 lp[2];uniform vec3 lc[2];uniform float fl;varying vec3 vn;varying vec3 vc;varying float vd;varying float vy;varying vec3 vw;void main(){vec3 N=normalize(vn);vec3 S=normalize(vec3(.78,.5,.38));vec3 B=normalize(vec3(-.65,.2,-.7));float d=max(dot(N,S),0.);float b=pow(max(dot(N,B),0.),1.4);float sky=.5+.5*N.y;vec3 col=vc*(vec3(.17,.19,.26)*sky+vec3(.08,.08,.11)+vec3(1.12,1.0,.88)*d)+vec3(.55,.22,.3)*b*.3;for(int i=0;i<2;i++){vec3 L=lp[i]-vw;float dd=length(L);float a=max(dot(N,L/max(dd,.001)),0.)*.8+.2;col+=vc*lc[i]*a*fl/(1.+dd*dd*2.2);}col=mix(col,vec3(.2,.12,.14),smoothstep(14.,34.,vd)*.75);gl_FragColor=vec4(col,1.);}';
// Porte, autel, plan d'eau : e = part émissive (porte lumineuse, flammes)
const OBJ_VS = 'attribute vec3 position;attribute vec3 n;attribute vec3 c;attribute float e;uniform mat4 M;uniform mat4 VP;varying vec3 vn;varying vec3 vc;varying float ve;varying float vd;varying vec3 vw;void main(){vec4 w=M*vec4(position,1.);vn=(M*vec4(n,0.)).xyz;vc=c;ve=e;vw=position;vec4 q=VP*w;vd=q.w;gl_Position=q;}';
const OBJ_FS = 'precision mediump float;uniform vec3 lp[2];uniform vec3 lc[2];uniform float fl;varying vec3 vn;varying vec3 vc;varying float ve;varying float vd;varying vec3 vw;void main(){vec3 N=normalize(vn);vec3 S=normalize(vec3(.78,.5,.38));float d=max(dot(N,S),0.);float sky=.5+.5*N.y;vec3 col=vc*(vec3(.18,.12,.13)*sky+vec3(.1,.07,.08)+vec3(1.15,.88,.62)*d);for(int i=0;i<2;i++){vec3 L=lp[i]-vw;float dd=length(L);float a=max(dot(N,L/max(dd,.001)),0.)*.8+.2;col+=vc*lc[i]*a*fl/(1.+dd*dd*2.2);}col=mix(col,vc*1.7*fl,ve);col=mix(col,vec3(.2,.12,.14),smoothstep(14.,34.,vd)*.75*(1.-ve));gl_FragColor=vec4(col,1.);}';
// Lueurs : points additifs dont la taille suit la perspective
const GLOW_VS = 'attribute vec3 position;attribute vec3 c;attribute float s;attribute float ph;uniform mat4 M;uniform mat4 VP;uniform float psz;uniform float tg;varying vec3 vc;void main(){vec4 q=VP*(M*vec4(position,1.));gl_Position=q;vc=c*(.82+.18*sin(tg*2.2+ph));gl_PointSize=s*psz/q.w*(1.+.06*sin(tg*1.7+ph));}';
const GLOW_FS = 'precision mediump float;varying vec3 vc;void main(){vec2 d=gl_PointCoord-.5;float r=length(d)*2.;if(r>1.)discard;float a=pow(1.-r,2.2);gl_FragColor=vec4(vc*a,a);}';
// Rai de lumière de l'autel
const BEAM_VS = 'attribute vec3 position;attribute vec2 v;uniform mat4 M;uniform mat4 VP;varying vec2 vv;void main(){vv=v;gl_Position=VP*(M*vec4(position,1.));}';
const BEAM_FS = 'precision mediump float;uniform float tb;varying vec2 vv;void main(){float e=1.-abs(vv.y);float a=e*e*pow(1.-vv.x,1.6)*(.5+.12*sin(tb*3.+vv.x*14.));gl_FragColor=vec4(vec3(1.,.86,.6)*a,a);}';
// glow=1 : halo large additif. Sinon ruban : or plein jusqu'au rang actuel (ucur), tirets ensuite, liseré sombre
const TRAIL_VS = 'attribute vec3 position;attribute float u;attribute float sd;uniform mat4 M;uniform mat4 VP;varying float vu;varying float vs;void main(){vu=u;vs=sd;gl_Position=VP*(M*vec4(position,1.));}';
const TRAIL_FS = 'precision mediump float;varying float vu;varying float vs;uniform float t;uniform float ucur;uniform float glow;void main(){float e=1.-abs(vs);if(glow>.5){gl_FragColor=vec4(1.,.6,.22,e*e*.55);return;}float done=step(vu,ucur);float dash=step(.42,fract(vu*48.-t*.7));vec3 col=mix(vec3(.95,.62,.22),vec3(1.,.76,.26),done);col=mix(col,vec3(1.,.95,.7),smoothstep(.55,.95,e)*.6);col*=mix(.28,1.,smoothstep(.12,.32,e));float a=done>.5?1.:(.7+.3*dash);a*=smoothstep(0.,.12,e);gl_FragColor=vec4(col,a);}';
// Jalons : pastille sombre, icône du rang (atlas de 8 cases), anneau doré. Passé et actuel en couleur, à venir grisé.
const MARK_VS = 'attribute vec3 position;attribute vec3 c;attribute float id;uniform mat4 M;uniform mat4 VP;uniform float dpr;uniform float t;uniform float hov;uniform float cur;uniform float vis;varying vec3 vc;varying float vid;varying float vst;void main(){vc=c;vid=id;vst=id<cur+.5?1.:.6;gl_Position=VP*(M*vec4(position,1.));float s=id<cur-.5?28.:(abs(id-cur)<.5?40.:26.);if(abs(id-hov)<.5||abs(id-vis)<.5)s*=1.45;if(abs(id-cur)<.5)s*=1.+.1*sin(t*3.);gl_PointSize=s*dpr;}';
const MARK_FS = 'precision mediump float;uniform sampler2D tx;uniform float rdy;varying vec3 vc;varying float vid;varying float vst;void main(){vec2 d=gl_PointCoord-.5;float r=length(d);if(r>.5)discard;float ring=smoothstep(.5,.44,r)*smoothstep(.36,.42,r);vec3 col=mix(vec3(.13,.05,.07),vc*.3,.4);vec2 q=(gl_PointCoord-.5)*1.3+.5;float inside=step(0.,q.x)*step(q.x,1.)*step(0.,q.y)*step(q.y,1.);vec4 ic=texture2D(tx,vec2((vid+clamp(q.x,0.,1.))/8.,clamp(q.y,0.,1.)));float g=dot(ic.rgb,vec3(.3,.59,.11));vec3 icc=mix(vec3(g)*.8,ic.rgb,vst>.9?1.:.25);col=mix(col,icc,ic.a*inside*rdy*(vst>.9?1.:.75));col+=vec3(1.,.88,.55)*ring;gl_FragColor=vec4(col,1.);}';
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

const TARGET = [0, 1.9, -0.3]; // point visé par la caméra en vue d'ensemble

const geometry = (attrs, index) => {
  const geo = new BufferGeometry();
  Object.entries(attrs).forEach(([name, [array, size]]) => geo.setAttribute(name, new BufferAttribute(array, size)));
  if (index) geo.setIndex(new BufferAttribute(index, 1));
  return geo;
};

/**
 * @param {HTMLCanvasElement} canvas
 * @param {{ currentRank?: number, reducedMotion?: boolean, gridSize?: number,
 *   onFrame?: (markers: number[][], pois: number[][]) => void, onReady?: () => void,
 *   onError?: (reason: 'no-webgl' | 'context-lost') => void }} opts
 *   gridSize : nombre de colonnes de la grille du relief (240 sur desktop, 120 sur mobile).
 */
export function createMountain(canvas, opts = {}) {
  const o = { currentRank: 3, reducedMotion: false, gridSize: 240, onFrame: null, onReady: null, onError: null, ...opts };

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
  const blend = (src, dst) => ({ transparent: true, blending: CustomBlending, blendSrc: src, blendDst: dst, depthWrite: false });
  const add = (obj, order) => { obj.frustumCulled = false; obj.renderOrder = order; scene.add(obj); return obj; };
  const opaque = { depthTest: true, depthWrite: true, transparent: false };

  const props = buildProps();
  const lights = () => ({ lp: { value: props.lights.position }, lc: { value: props.lights.color }, fl: { value: 1 } });

  const t = buildTerrain(o.gridSize);
  const terrainMat = material(TERRAIN_VS, TERRAIN_FS, lights(), opaque);
  add(new Mesh(geometry({ position: [t.position, 3], n: [t.normal, 3], c: [t.color, 3] }, t.index), terrainMat), 0);

  const ob = props.objects;
  const objMat = material(OBJ_VS, OBJ_FS, lights(), opaque);
  add(new Mesh(geometry({ position: [ob.position, 3], n: [ob.normal, 3], c: [ob.color, 3], e: [ob.emissive, 1] }), objMat), 1);

  const trailUniforms = (glow) => ({ t: { value: 0 }, ucur: { value: -1 }, glow: { value: glow } });
  const trailState = { polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2, depthTest: true };
  const glw = buildRibbon(0.32), rib = buildRibbon(0.1);
  const glowTrailMat = material(TRAIL_VS, TRAIL_FS, trailUniforms(1), { ...blend(SrcAlphaFactor, OneFactor), ...trailState });
  const ribMat = material(TRAIL_VS, TRAIL_FS, trailUniforms(0), { ...blend(SrcAlphaFactor, OneMinusSrcAlphaFactor), ...trailState });
  add(new Mesh(geometry({ position: [glw.position, 3], u: [glw.u, 1], sd: [glw.sd, 1] }, glw.index), glowTrailMat), 2);
  add(new Mesh(geometry({ position: [rib.position, 3], u: [rib.u, 1], sd: [rib.sd, 1] }, rib.index), ribMat), 3);

  // Atlas des icônes de rang : 8 cases de 128 px, Néophyte → Légende. Pas de retournement :
  // gl_PointCoord.y descend, comme les lignes de l'image.
  const markMat = material(MARK_VS, MARK_FS, {
    dpr: { value: 1 }, t: { value: 0 }, hov: { value: -1 }, cur: { value: cur }, vis: { value: -1 }, tx: { value: null }, rdy: { value: 0 },
  }, { ...blend(SrcAlphaFactor, OneMinusSrcAlphaFactor), depthTest: false });
  const atlas = new TextureLoader().load(rankAtlasUrl, () => {
    if (dead) return;
    markMat.uniforms.rdy.value = 1;
    invalidate();
  });
  atlas.flipY = false;
  atlas.minFilter = LinearMipmapLinearFilter;
  atlas.magFilter = LinearFilter;
  markMat.uniforms.tx.value = atlas;

  let mk = buildMarkers(cur);
  const markGeo = geometry({ position: [mk.position, 3], c: [mk.color, 3], id: [mk.id, 1] });
  add(new Points(markGeo, markMat), 4);

  const em = buildMotes();
  const moteMat = material(MOTE_VS, MOTE_FS, { t: { value: 0 }, dpr: { value: 1 } }, { ...blend(SrcAlphaFactor, OneFactor), depthTest: false });
  add(new Points(geometry({ position: [em.position, 3], s: [em.speed, 1] }), moteMat), 5);

  const beamMat = material(BEAM_VS, BEAM_FS, { tb: { value: 0 } }, { ...blend(OneFactor, OneFactor), depthTest: true });
  add(new Mesh(geometry({ position: [props.beams.position, 3], v: [props.beams.uv, 2] }), beamMat), 6);

  const gl = props.glows;
  const glowMat = material(GLOW_VS, GLOW_FS, { tg: { value: 0 }, psz: { value: 1 } }, { ...blend(OneFactor, OneFactor), depthTest: false });
  add(new Points(geometry({ position: [gl.position, 3], c: [gl.color, 3], s: [gl.size, 1], ph: [gl.phase, 1] }), glowMat), 7);

  const applyRank = () => {
    const ucur = cur >= 0 ? markerT(cur) : -1;
    ribMat.uniforms.ucur.value = ucur;
    glowTrailMat.uniforms.ucur.value = ucur;
    markMat.uniforms.cur.value = cur;
  };
  applyRank();

  // ---------- Boucle ----------
  let last = performance.now(), clock = 0, cy = 0, cp = 0, yaw = 0, dist = 12, pitch = 0.08, ready = false;
  const F = [...TARGET], sizeVec = new Vector2();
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
    const yawT = visit >= 0 ? -Math.atan2(pts[visit][0], pts[visit][2]) + cy * 0.25 : Math.sin(clock * 0.11) * 0.07 + cy * 0.25;
    yaw += (yawT - yaw) * k;
    dist += ((visit >= 0 ? 3.8 : 12) - dist) * k;
    pitch += ((visit >= 0 ? 0.42 : 0.08 + cp * 0.6) - pitch) * k;
    const bob = visit >= 0 ? 0 : Math.sin(clock * 0.8) * 0.12;
    const Ma = mul(tr(0, bob, 0), rotY(yaw));
    const FT = visit >= 0 ? xf(Ma, [pts[visit][0], pts[visit][1] + 0.35, pts[visit][2]]) : TARGET;
    for (let i = 0; i < 3; i++) F[i] += (FT[i] - F[i]) * k;
    const V = mul(mul(tr(0, 0, -dist), rotX(pitch)), tr(-F[0], -F[1], -F[2]));
    const PRJ = persp(0.62, w / Math.max(h, 1), 0.1, 100);
    const VPa = mul(PRJ, V);
    M.fromArray(Ma);
    VP.fromArray(VPa);

    const flick = o.reducedMotion ? 1 : 0.92 + 0.08 * Math.sin(clock * 7.3) * Math.sin(clock * 3.1);
    terrainMat.uniforms.fl.value = flick;
    objMat.uniforms.fl.value = flick;
    glowTrailMat.uniforms.t.value = clock;
    ribMat.uniforms.t.value = clock;
    const mu = markMat.uniforms;
    mu.dpr.value = dpr; mu.t.value = clock; mu.hov.value = hov; mu.vis.value = visit; mu.cur.value = cur;
    moteMat.uniforms.t.value = clock;
    moteMat.uniforms.dpr.value = dpr;
    beamMat.uniforms.tb.value = clock;
    glowMat.uniforms.tg.value = clock;
    glowMat.uniforms.psz.value = PRJ[5] * h * dpr * 0.5;

    renderer.render(scene, camera);
    dirty = false;

    const MVP = mul(VPa, Ma);
    markers2d = pts.map((q) => proj(MVP, q, w, h));
    o.onFrame?.(markers2d, props.pois.map((q) => proj(MVP, q, w, h)));
    if (!ready) { ready = true; o.onReady?.(); }
    schedule();
  };
  // Animée : une image à chaque rafraîchissement. Figée : seulement quand quelque chose change.
  function schedule() {
    if (dead || !running || raf) return;
    if (o.reducedMotion && !dirty) return;
    raf = requestAnimationFrame(frame);
  }
  function invalidate() { dirty = true; schedule(); }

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
    pickMarker(x, y, radius = 24) {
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
      atlas.dispose();
      renderer.dispose();
    },
  };
}
