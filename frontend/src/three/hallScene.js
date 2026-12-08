// Scène Three.js de la salle de l'armée : portage du module de référence
// (docs/design/maquettes/salle-armee.reference.js). Shaders et géométrie repris ; Three.js
// gère le contexte, les buffers et les états de rendu. Les attributs de position s'appellent
// `position` (Three.js en a besoin pour compter les sommets). Uniforms de temps distincts entre
// vertex et fragment (t / tf…) : une précision différente empêcherait la liaison du programme.
//
// - Caméra fixe : aucun mouvement lié à la souris, aucun balancement. Les sprites ne sont donc
//   triés qu'une fois (de l'arrière vers l'avant, départage par rang) : aucun scintillement.
// - setStates(codes) : état de chaque membre (0 normal, 1 estompé, 2 survolé, 3 sélectionné)
//   et de chaque étendard (indices nm + k : 1 estompé, 2 éclairé).
// - setRunning(bool) : pause hors écran, onglet caché ; setPaused : bouton « Mettre en pause ».
// - reducedMotion : scène figée, redessinée seulement au besoin.
// - onFrame(view) : positions écran des personnages, étendards et étiquettes.
import {
  BufferAttribute, BufferGeometry, CustomBlending, DoubleSide, LinearFilter, LinearMipmapLinearFilter,
  Matrix4, Mesh, OneFactor, OneMinusSrcAlphaFactor, PerspectiveCamera, Points, RawShaderMaterial,
  Scene, SrcAlphaFactor, TextureLoader, Vector2, WebGLRenderer, ClampToEdgeWrapping,
} from 'three';
import { buildHall, cameraFor, SPRITE_SIZE, spriteBuffers, TIER_COUNT } from './hallData';
import characterAtlasUrl from '@/assets/personnages/armee-atlas.webp';
import rankAtlasUrl from '@/assets/rangs/rangs-atlas.png';
import logoUrl from '@/assets/logo/logo-erebor-512.png';

// Décor éclairé : soleil doux, contre-jour, 9 braseros ; s = état (1 estompé, 2 éclairé, 3 pulsé)
const LIT_VS = 'attribute vec3 position;attribute vec3 n;attribute vec3 c;attribute float s;attribute float w;uniform mat4 M;uniform mat4 VP;uniform float t;varying vec3 vn;varying vec3 vc;varying float vs;varying float vd;varying vec3 vw;void main(){vec3 q=position;q.x+=sin(t*2.6+position.x*3.+position.y*6.)*w*.05;q.z+=cos(t*2.1+position.y*5.+position.z)*w*.035;vec4 wp=M*vec4(q,1.);vw=q;vn=(M*vec4(n,0.)).xyz;vc=c;vs=s;vec4 r=VP*wp;vd=r.w;gl_Position=r;}';
const LIT_FS = 'precision mediump float;uniform float tf;uniform float fogA;uniform float fogB;uniform vec3 fogC;uniform float sunK;uniform vec3 lp[9];uniform vec3 lc;varying vec3 vn;varying vec3 vc;varying float vs;varying float vd;varying vec3 vw;void main(){vec3 N=normalize(vn);vec3 L=normalize(vec3(.62,.78,.45));vec3 B=normalize(vec3(-.6,.25,-.7));float d=max(dot(N,L),0.);float b=pow(max(dot(N,B),0.),1.4);float sky=.5+.5*N.y;vec3 col=vc*(vec3(.2,.13,.14)*sky+vec3(.1,.07,.08)+vec3(1.15,.9,.66)*d*sunK)+vec3(.7,.22,.24)*b*.35*sunK;for(int i=0;i<9;i++){vec3 Lv=lp[i]-vw;float dd=length(Lv);float a=max(dot(N,Lv/max(dd,.001)),0.)*.75+.25;float fl=.9+.1*sin(tf*9.+float(i)*2.3);col+=vc*lc*a*fl*(2.6/(1.+dd*dd*.07));}if(vs>.5&&vs<1.5){float g=dot(col,vec3(.3,.59,.11));col=mix(col,vec3(g),.7)*.36;}if(vs>1.5&&vs<2.5){col=col*1.3+vec3(.32,.22,.06);}if(vs>2.5){col=col*1.2+vec3(.42,.3,.08)*(.6+.4*sin(tf*4.));}col=mix(col,fogC,smoothstep(fogA,fogB,vd)*.85);gl_FragColor=vec4(col,1.);}';
const MOTE_VS = 'attribute vec3 position;attribute float s;uniform mat4 M;uniform mat4 VP;uniform float t;uniform float dpr;uniform float hgt;varying float a;void main(){float h=mod(position.y+t*s,hgt);vec3 q=vec3(position.x+sin(t*.7+position.z*3.)*.12,h,position.z);gl_Position=VP*(M*vec4(q,1.));a=sin(h/hgt*3.1416);gl_PointSize=(1.5+s*5.)*dpr;}';
const MOTE_FS = 'precision mediump float;varying float a;void main(){vec2 d=gl_PointCoord-.5;float r=length(d);if(r>.5)discard;gl_FragColor=vec4(1.,.7,.32,(1.-r*2.)*a*.85);}';
const BEAM_VS = 'attribute vec3 position;attribute vec2 v;uniform mat4 M;uniform mat4 VP;varying vec2 vv;void main(){vv=v;gl_Position=VP*(M*vec4(position,1.));}';
const BEAM_FS = 'precision mediump float;varying vec2 vv;uniform float tb;void main(){float e=1.-abs(vv.y);float a=e*e*(1.-vv.x*.7)*.08*(.85+.15*sin(tb*.7+vv.x*3.));gl_FragColor=vec4(vec3(1.,.82,.55)*a,a);}';
// Emblème (porte, sol) et icônes de rang : texture prémultipliée, reflet doré sur la porte
const LOGO_VS = 'attribute vec3 position;attribute vec2 uv;attribute float k;uniform mat4 M;uniform mat4 VP;varying vec2 vuv;varying float vk;void main(){vuv=uv;vk=k;gl_Position=VP*(M*vec4(position,1.));}';
const LOGO_FS = 'precision mediump float;uniform sampler2D tx;uniform float tg;varying vec2 vuv;varying float vk;void main(){vec4 c=texture2D(tx,vuv);if(c.a<.03)discard;float glint=vk>.9?.18*pow(max(0.,sin(tg*.8+vuv.x*4.-vuv.y*3.)),12.):0.;gl_FragColor=vec4(c.rgb*vk+vec3(1.,.85,.5)*glint*c.a,c.a);}';
// Personnages : quads face caméra, case 2·classe + image de l'atlas ; case < 0 : silhouette grisée
const TOK_VS = 'attribute vec3 position;attribute vec2 q;attribute float u;attribute float ph;attribute float s;uniform mat4 M;uniform mat4 VP;uniform vec2 ps;uniform float t;uniform float sz;uniform float wv;varying vec2 vq;varying float vu;varying float vs;varying float vd;void main(){float hop=pow(max(0.,sin(t*1.7-ph)),14.)*.08*wv;float size=sz*(s>1.5?1.35:1.)*(1.+.012*sin(t*2.3+ph)*wv);vec4 p=VP*(M*vec4(position+vec3(0.,hop,0.),1.));vec2 o=vec2(q.x*.5,q.y)*size;p.xy+=o*ps;gl_Position=p;vq=q;vu=u;vs=s;vd=p.w;}';
// Atlas armee-atlas.webp : 2048 × 1024 px, cases de 128 × 256 px, 16 par ligne (voir ATLAS dans hallData.js)
const TOK_FS = 'precision mediump float;uniform sampler2D tx;uniform float fogA;uniform float fogB;varying vec2 vq;varying float vu;varying float vs;varying float vd;void main(){float cu=vu<-.5?0.:vu;float ci=mod(cu,16.),ri=floor(cu/16.+.001);vec2 uv=vec2((ci+vq.x+.5)*128./2048.,(ri+1.-vq.y)*256./1024.);vec4 tc=texture2D(tx,uv);if(tc.a<.02)discard;vec3 col=tc.rgb/max(tc.a,.001)*vec3(.94,.88,.82);if(vu<-.5)col=vec3(.42,.4,.38);if(vs>.5&&vs<1.5){float g=dot(col,vec3(.3,.59,.11));col=vec3(g)*.32;tc.a*=.75;}if(vs>1.5)col=col*1.12+vec3(.1,.07,.02);col=mix(col,vec3(.13,.08,.07),smoothstep(fogA,fogB,vd)*.6);gl_FragColor=vec4(col*tc.a,tc.a);}';

// ---------- Matrices (colonne majeure, comme la référence) ----------
const mul = (a, b) => { const r = new Array(16).fill(0); for (let c = 0; c < 4; c++) for (let rr = 0; rr < 4; rr++) for (let k = 0; k < 4; k++) r[c * 4 + rr] += a[k * 4 + rr] * b[c * 4 + k]; return r; };
const persp = (f, a, nn, ff) => { const t = 1 / Math.tan(f / 2); return [t / a, 0, 0, 0, 0, t, 0, 0, 0, 0, (ff + nn) / (nn - ff), -1, 0, 0, 2 * ff * nn / (nn - ff), 0]; };
const rotX = (a) => { const c = Math.cos(a), s = Math.sin(a); return [1, 0, 0, 0, 0, c, s, 0, 0, -s, c, 0, 0, 0, 0, 1]; };
const tr = (x, y, z) => [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, x, y, z, 1];
const IDENTITY = tr(0, 0, 0);
const proj = (MVP, q, w, h) => { const v = [0, 0, 0, 0]; for (let r = 0; r < 4; r++) v[r] = MVP[r] * q[0] + MVP[4 + r] * q[1] + MVP[8 + r] * q[2] + MVP[12 + r]; return [(v[0] / v[3] * 0.5 + 0.5) * w, (1 - (v[1] / v[3] * 0.5 + 0.5)) * h, v[3]]; };

const FOG = [0.12, 0.09, 0.08];

const geometry = (attrs, index) => {
  const geo = new BufferGeometry();
  Object.entries(attrs).forEach(([name, [array, size]]) => geo.setAttribute(name, new BufferAttribute(array, size)));
  if (index) geo.setIndex(new BufferAttribute(index, 1));
  return geo;
};

/** Vue figée : matrices de la caméra pour un rapport largeur / hauteur. */
export function hallView(aspect) {
  const cam = cameraFor(aspect);
  const V = mul(mul(tr(0, 0, -cam.dist), rotX(cam.pitch)), tr(-cam.target[0], -cam.target[1], -cam.target[2]));
  const PR = persp(cam.fov, aspect, 0.1, 120);
  return { VP: mul(PR, V), PR, cam };
}

/**
 * @param {HTMLCanvasElement} canvas
 * @param {{ members: object[], reducedMotion?: boolean, maxDpr?: number,
 *   onFrame?: (view: { anchors: number[][], banners: number[][], pois: { table: number[], enrol: number[] }, width: number, height: number }) => void,
 *   onReady?: () => void, onError?: (reason: string) => void }} opts
 *   members : sortie de toHallMembers() (hallData.js).
 */
export function createHall(canvas, opts = {}) {
  const o = { members: [], reducedMotion: false, maxDpr: 2, onFrame: null, onReady: null, onError: null, ...opts };

  let renderer;
  try {
    renderer = new WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'low-power' });
  } catch {
    o.onError?.('no-webgl');
    return null;
  }
  renderer.setClearColor(0x1f1714, 1); // brume de la salle (fogC)

  const hall = buildHall(o.members);
  const nm = o.members.length;
  const codes = new Float32Array(nm + TIER_COUNT);
  let paused = false, raf = 0, dead = false, running = true, dirty = true, ready = false, texturesLeft = 3;
  let anchors2d = [], banners2d = [];

  const scene = new Scene();
  const camera = new PerspectiveCamera(); // non utilisée par les shaders (matrices M et VP calculées ici)
  const M = new Matrix4().fromArray(IDENTITY), VP = new Matrix4();
  const shared = () => ({ M: { value: M }, VP: { value: VP } });
  const material = (vertexShader, fragmentShader, uniforms, state) => new RawShaderMaterial({ vertexShader, fragmentShader, uniforms: { ...shared(), ...uniforms }, side: DoubleSide, ...state });
  const blend = (src, dst) => ({ transparent: true, blending: CustomBlending, blendSrc: src, blendDst: dst, depthWrite: false });
  const add = (obj, order) => { obj.frustumCulled = false; obj.renderOrder = order; scene.add(obj); return obj; };

  // ---------- Décor et étendards ----------
  const room = hall.room;
  const roomState = new Float32Array(room.id.length);
  const litMat = material(LIT_VS, LIT_FS, {
    t: { value: 0 }, tf: { value: 0 }, fogA: { value: 16 }, fogB: { value: 34 }, fogC: { value: FOG },
    sunK: { value: 0.42 }, lp: { value: hall.lights }, lc: { value: [0.78, 0.56, 0.4] },
  }, { depthTest: true, depthWrite: true, transparent: false });
  const roomGeo = geometry({ position: [room.position, 3], n: [room.normal, 3], c: [room.color, 3], s: [roomState, 1], w: [room.wave, 1] });
  add(new Mesh(roomGeo, litMat), 0);
  // sommets qui portent un id (les étendards) : seuls ceux-là changent d'état
  const tagged = [];
  room.id.forEach((id, v) => { if (id >= 0) tagged.push(v); });

  // ---------- Rais de lumière ----------
  const beamMat = material(BEAM_VS, BEAM_FS, { tb: { value: 0 } }, { ...blend(OneFactor, OneFactor), depthTest: true });
  add(new Mesh(geometry({ position: [hall.beams.position, 3], v: [hall.beams.uv, 2] }), beamMat), 1);

  // ---------- Emblème et icônes des étendards ----------
  const loader = new TextureLoader();
  const loaded = () => { if (dead) return; texturesLeft -= 1; invalidate(); };
  const texture = (url, onLoad) => {
    const tx = loader.load(url, () => { onLoad?.(); loaded(); }, undefined, () => loaded());
    tx.flipY = false;
    tx.premultiplyAlpha = true;
    tx.minFilter = LinearMipmapLinearFilter;
    tx.magFilter = LinearFilter;
    tx.wrapS = ClampToEdgeWrapping;
    tx.wrapT = ClampToEdgeWrapping;
    return tx;
  };
  const em = hall.emblems;
  const logoState = { polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2, depthTest: true };
  const logoTex = texture(logoUrl), rankTex = texture(rankAtlasUrl);
  const logoMat = material(LOGO_VS, LOGO_FS, { tx: { value: logoTex }, tg: { value: 0 } }, { ...blend(OneFactor, OneMinusSrcAlphaFactor), ...logoState });
  const iconMat = material(LOGO_VS, LOGO_FS, { tx: { value: rankTex }, tg: { value: 0 } }, { ...blend(OneFactor, OneMinusSrcAlphaFactor), ...logoState });
  const slice = (arr, size, from, to) => arr.slice(from * size, to * size);
  const total = em.k.length;
  add(new Mesh(geometry({ position: [slice(em.position, 3, 0, em.logoVertices), 3], uv: [slice(em.uv, 2, 0, em.logoVertices), 2], k: [slice(em.k, 1, 0, em.logoVertices), 1] }), logoMat), 2);
  add(new Mesh(geometry({ position: [slice(em.position, 3, em.logoVertices, total), 3], uv: [slice(em.uv, 2, em.logoVertices, total), 2], k: [slice(em.k, 1, em.logoVertices, total), 1] }), iconMat), 3);

  // ---------- Personnages (triés une fois : la caméra ne bouge pas) ----------
  const { VP: VP0 } = hallView(16 / 9);
  const sp = spriteBuffers(hall.layout.slots, (s) => VP0[3] * s.x + VP0[7] * s.y + VP0[11] * s.z + VP0[15]);
  const spriteState = new Float32Array(sp.count);
  const charTex = texture(characterAtlasUrl);
  const tokMat = material(TOK_VS, TOK_FS, {
    tx: { value: charTex }, ps: { value: new Vector2(1, 1) }, t: { value: 0 }, sz: { value: SPRITE_SIZE },
    wv: { value: o.reducedMotion ? 0 : 1 }, fogA: { value: 16 }, fogB: { value: 34 },
  }, { ...blend(OneFactor, OneMinusSrcAlphaFactor), depthTest: true });
  const tokGeo = geometry({ position: [sp.position, 3], q: [sp.corner, 2], u: [sp.cell, 1], ph: [sp.phase, 1], s: [spriteState, 1] });
  add(new Mesh(tokGeo, tokMat), 4);

  // ---------- Braises ----------
  const moteMat = material(MOTE_VS, MOTE_FS, { t: { value: 0 }, dpr: { value: 1 }, hgt: { value: hall.motes.height } }, { ...blend(SrcAlphaFactor, OneFactor), depthTest: true });
  add(new Points(geometry({ position: [hall.motes.position, 3], s: [hall.motes.speed, 1] }), moteMat), 5);

  const applyStates = () => {
    for (let k = 0; k < sp.count; k++) spriteState[k] = codes[sp.member[k]];
    tokGeo.attributes.s.needsUpdate = true;
    tagged.forEach((v) => { roomState[v] = codes[room.id[v]]; });
    roomGeo.attributes.s.needsUpdate = true;
  };

  // ---------- Boucle ----------
  let last = performance.now(), clock = 0;
  const sizeVec = new Vector2();
  const frame = (now) => {
    raf = 0;
    if (dead || !running) return;
    const dt = Math.min(0.05, (now - last) / 1000);
    last = now;
    if (!o.reducedMotion) clock += paused ? 0 : dt;

    const dpr = Math.min(o.maxDpr, window.devicePixelRatio || 1), w = canvas.clientWidth, h = canvas.clientHeight;
    if (renderer.getPixelRatio() !== dpr) renderer.setPixelRatio(dpr);
    const size = renderer.getSize(sizeVec);
    if (size.x !== w || size.y !== h) renderer.setSize(w, h, false);
    const view = hallView(w / Math.max(h, 1));
    VP.fromArray(view.VP);

    litMat.uniforms.t.value = clock;
    litMat.uniforms.tf.value = clock;
    beamMat.uniforms.tb.value = clock;
    logoMat.uniforms.tg.value = clock;
    iconMat.uniforms.tg.value = clock;
    tokMat.uniforms.t.value = clock;
    tokMat.uniforms.ps.value.set(view.PR[0], view.PR[5]);
    moteMat.uniforms.t.value = clock;
    moteMat.uniforms.dpr.value = dpr;

    renderer.render(scene, camera);
    dirty = false;

    // positions écran : centre (survol, choix) et sommet (bulle) de chaque personnage
    anchors2d = hall.layout.anchors.map((q, i) => {
      const lift = codes[i] > 1.5 ? 1.35 : 1;
      const c = proj(view.VP, q, w, h), top = proj(view.VP, [q[0], q[1] + SPRITE_SIZE * (lift - 0.5), q[2]], w, h);
      return [c[0], c[1], top[1]];
    });
    banners2d = hall.bannerLabels.map((q) => proj(view.VP, q, w, h));
    o.onFrame?.({
      anchors: anchors2d, banners: banners2d,
      pois: { table: proj(view.VP, hall.pois.table, w, h), enrol: proj(view.VP, hall.pois.enrol, w, h) },
      width: w, height: h,
    });
    if (!ready && texturesLeft <= 0) { ready = true; o.onReady?.(); }
    schedule();
  };
  // Animée : une image à chaque rafraîchissement (sauf en pause). Figée : seulement au besoin.
  function schedule() {
    if (dead || !running || raf) return;
    if ((o.reducedMotion || paused) && !dirty && ready) return;
    raf = requestAnimationFrame(frame);
  }
  function invalidate() { dirty = true; schedule(); }

  const onLost = (e) => { e.preventDefault(); cancelAnimationFrame(raf); raf = 0; dead = true; o.onError?.('context-lost'); };
  canvas.addEventListener('webglcontextlost', onLost);
  const resizeObserver = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(invalidate) : null;
  resizeObserver?.observe(canvas);
  schedule();

  return {
    /** Effectifs et géométrie des bataillons (étiquettes). */
    get battalions() { return hall.layout.battalions; },
    /** Codes d'état : nm membres puis 8 étendards. */
    setStates(next) {
      let changed = false;
      for (let i = 0; i < codes.length; i++) if (codes[i] !== (next[i] || 0)) { codes[i] = next[i] || 0; changed = true; }
      if (changed) { applyStates(); invalidate(); }
    },
    setPaused(b) { paused = !!b; last = performance.now(); invalidate(); },
    /** Met la boucle en pause (bloc hors écran, onglet caché) ou la relance. */
    setRunning(b) {
      running = !!b;
      if (!running) { cancelAnimationFrame(raf); raf = 0; return; }
      last = performance.now();
      invalidate();
    },
    /**
     * Membre visé à l'écran (px) : rayon de 15 px, le plus proche d'abord, les estompés en
     * dernier. Renvoie l'index du membre ou -1.
     */
    pick(x, y, radius = 15) {
      let best = -1, bestScore = Infinity;
      anchors2d.forEach((p, i) => {
        // le personnage occupe une bande verticale : on vise entre ses pieds et sa tête
        const dy = y < p[2] ? p[2] - y : (y > p[1] + (p[1] - p[2]) ? y - (p[1] + (p[1] - p[2])) : 0);
        const d = Math.hypot(p[0] - x, dy);
        if (d > radius) return;
        const score = d + (codes[i] === 1 ? 1000 : 0) - (hall.layout.anchors[i][2] * 0.01);
        if (score < bestScore) { bestScore = score; best = i; }
      });
      return best;
    },
    destroy() {
      dead = true;
      cancelAnimationFrame(raf);
      canvas.removeEventListener('webglcontextlost', onLost);
      resizeObserver?.disconnect();
      scene.traverse((obj) => { obj.geometry?.dispose(); obj.material?.dispose(); });
      [logoTex, rankTex, charTex].forEach((tx) => tx.dispose());
      renderer.dispose();
    },
  };
}
