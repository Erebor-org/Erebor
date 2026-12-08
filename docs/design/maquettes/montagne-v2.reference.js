/**
 * Montagne d'Erebor v2 (accueil) : EXTRAIT DE RÉFÉRENCE de la maquette validée
 * (docs/design/maquettes/accueil-v2.maquette.html). Remplace le relief de montagne3d.reference.js.
 * Ce n'est PAS un module autonome : c'est la classe de la maquette. Le port Three.js existant
 * (frontend/src/three/mountainScene.js + mountainData.js) garde son API publique
 * (createMountain, setPointer, setHover, setVisit, setPaused, setRunning, setCurrentRank,
 * pickMarker, onFrame, destroy) ; on remplace la géométrie, les couleurs, la caméra, et on ajoute
 * la porte, l'autel et les icônes de rang sur les jalons. Voir docs/specs/02-accueil-v2.md.
 *
 * Repères dans init() :
 * - relief : massif large (S, HS, PC, pic concave pow(k,1.75), contreforts rouille, chaînes
 *   arrière, creux de lac z > 0.55 avec plans d'eau), grille rectangulaire X0..X1 × Z0..Z1 (240 × 130) ;
 * - couleurs roche / rouille / neige, soleil plus froid, brume smoothstep(14.,34.) ;
 * - porte (échelle GS, position GZn, braseros, lueur) ; autel (AK) au sommet avec rai de lumière ;
 * - sentier pathXZ : lacets sur la face avant, de la porte au sommet, ruban + halo + liseré sombre ;
 * - jalons : sprites de points texturés par l'atlas des icônes de rang (rangs-atlas.png, 8 × 128 px) ;
 * - caméra : cible [0, 1.9, -0.3], distance 12, tangage 0.08, balancement ±0.07 ;
 * - étiquettes HTML projetées : « LA PORTE D'EREBOR » et « L'AUTEL DES LÉGENDES ».
 */
class Component extends DCLogic {
  constructor(p) {
    super(p);
    this.state = { ok: true, spin: true, hov: -1, visit: -1, ready: false };
    this.tx = 0; this.ty = 0; this.cv = null; this.lab = null; this.tip = null; this.tries = 0; this.mpos = [];
    this.setCanvas = (el) => { if (el) this.cv = el; };
    this.setLabel = (el) => { if (el) this.lab = el; };
    this.setTip = (el) => { if (el) this.tip = el; };
    this.setPoi = (el) => { if (el) this.poi = el; };
  }
  componentDidMount() { try { this.reduce = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches); } catch (e) { this.reduce = false; } this.init(); }
  componentWillUnmount() { if (this.raf) cancelAnimationFrame(this.raf); if (this.retry) clearTimeout(this.retry); }
  init() {
    const cv = this.cv;
    if (!cv) { if (this.tries++ < 40) this.retry = setTimeout(() => this.init(), 100); return; }
    const gl = cv.getContext('webgl', { antialias: true, alpha: true });
    if (!gl) { this.setState({ ok: false }); return; }
    const sh = (type, s) => { const o = gl.createShader(type); gl.shaderSource(o, s); gl.compileShader(o); return o; };
    const prog = (v, f) => { const p = gl.createProgram(); gl.attachShader(p, sh(gl.VERTEX_SHADER, v)); gl.attachShader(p, sh(gl.FRAGMENT_SHADER, f)); gl.linkProgram(p); return p; };
    const pTerrain = prog(
      'attribute vec3 p;attribute vec3 n;attribute vec3 c;uniform mat4 M;uniform mat4 VP;varying vec3 vn;varying vec3 vc;varying float vd;varying float vy;varying vec3 vw;void main(){vec4 w=M*vec4(p,1.);vn=(M*vec4(n,0.)).xyz;vc=c;vy=p.y;vw=p;vec4 q=VP*w;vd=q.w;gl_Position=q;}',
      'precision mediump float;uniform vec3 lp[2];uniform vec3 lc[2];uniform float fl;varying vec3 vn;varying vec3 vc;varying float vd;varying float vy;varying vec3 vw;void main(){vec3 N=normalize(vn);vec3 S=normalize(vec3(.78,.5,.38));vec3 B=normalize(vec3(-.65,.2,-.7));float d=max(dot(N,S),0.);float b=pow(max(dot(N,B),0.),1.4);float sky=.5+.5*N.y;vec3 col=vc*(vec3(.17,.19,.26)*sky+vec3(.08,.08,.11)+vec3(1.12,1.0,.88)*d)+vec3(.55,.22,.3)*b*.3;for(int i=0;i<2;i++){vec3 L=lp[i]-vw;float dd=length(L);float a=max(dot(N,L/max(dd,.001)),0.)*.8+.2;col+=vc*lc[i]*a*fl/(1.+dd*dd*2.2);}col=mix(col,vec3(.2,.12,.14),smoothstep(14.,34.,vd)*.75);gl_FragColor=vec4(col,1.);}');
    const pObj = prog(
      'attribute vec3 p;attribute vec3 n;attribute vec3 c;attribute float e;uniform mat4 M;uniform mat4 VP;varying vec3 vn;varying vec3 vc;varying float ve;varying float vd;varying vec3 vw;void main(){vec4 w=M*vec4(p,1.);vn=(M*vec4(n,0.)).xyz;vc=c;ve=e;vw=p;vec4 q=VP*w;vd=q.w;gl_Position=q;}',
      'precision mediump float;uniform vec3 lp[2];uniform vec3 lc[2];uniform float fl;varying vec3 vn;varying vec3 vc;varying float ve;varying float vd;varying vec3 vw;void main(){vec3 N=normalize(vn);vec3 S=normalize(vec3(.78,.5,.38));float d=max(dot(N,S),0.);float sky=.5+.5*N.y;vec3 col=vc*(vec3(.18,.12,.13)*sky+vec3(.1,.07,.08)+vec3(1.15,.88,.62)*d);for(int i=0;i<2;i++){vec3 L=lp[i]-vw;float dd=length(L);float a=max(dot(N,L/max(dd,.001)),0.)*.8+.2;col+=vc*lc[i]*a*fl/(1.+dd*dd*2.2);}col=mix(col,vc*1.7*fl,ve);col=mix(col,vec3(.2,.12,.14),smoothstep(14.,34.,vd)*.75*(1.-ve));gl_FragColor=vec4(col,1.);}');
    const pGlow = prog(
      'attribute vec3 p;attribute vec3 c;attribute float s;attribute float ph;uniform mat4 M;uniform mat4 VP;uniform float psz;uniform float tg;varying vec3 vc;void main(){vec4 q=VP*(M*vec4(p,1.));gl_Position=q;vc=c*(.82+.18*sin(tg*2.2+ph));gl_PointSize=s*psz/q.w*(1.+.06*sin(tg*1.7+ph));}',
      'precision mediump float;varying vec3 vc;void main(){vec2 d=gl_PointCoord-.5;float r=length(d)*2.;if(r>1.)discard;float a=pow(1.-r,2.2);gl_FragColor=vec4(vc*a,a);}');
    const pBeam = prog(
      'attribute vec3 p;attribute vec2 v;uniform mat4 M;uniform mat4 VP;varying vec2 vv;void main(){vv=v;gl_Position=VP*(M*vec4(p,1.));}',
      'precision mediump float;uniform float tb;varying vec2 vv;void main(){float e=1.-abs(vv.y);float a=e*e*pow(1.-vv.x,1.6)*(.5+.12*sin(tb*3.+vv.x*14.));gl_FragColor=vec4(vec3(1.,.86,.6)*a,a);}');
    const pTrail = prog(
      'attribute vec3 p;attribute float u;attribute float sd;uniform mat4 M;uniform mat4 VP;varying float vu;varying float vs;void main(){vu=u;vs=sd;gl_Position=VP*(M*vec4(p,1.));}',
      'precision mediump float;varying float vu;varying float vs;uniform float t;uniform float ucur;uniform float glow;void main(){float e=1.-abs(vs);if(glow>.5){gl_FragColor=vec4(1.,.6,.22,e*e*.55);return;}float done=step(vu,ucur);float dash=step(.42,fract(vu*48.-t*.7));vec3 col=mix(vec3(.95,.62,.22),vec3(1.,.76,.26),done);col=mix(col,vec3(1.,.95,.7),smoothstep(.55,.95,e)*.6);col*=mix(.28,1.,smoothstep(.12,.32,e));float a=done>.5?1.:(.7+.3*dash);a*=smoothstep(0.,.12,e);gl_FragColor=vec4(col,a);}');
    const pMark = prog(
      'attribute vec3 p;attribute vec3 c;attribute float id;uniform mat4 M;uniform mat4 VP;uniform float dpr;uniform float t;uniform float hov;uniform float cur;uniform float vis;varying vec3 vc;varying float vid;varying float vst;void main(){vc=c;vid=id;vst=id<cur+.5?1.:.6;gl_Position=VP*(M*vec4(p,1.));float s=id<cur-.5?28.:(abs(id-cur)<.5?40.:26.);if(abs(id-hov)<.5||abs(id-vis)<.5)s*=1.45;if(abs(id-cur)<.5)s*=1.+.1*sin(t*3.);gl_PointSize=s*dpr;}',
      'precision mediump float;uniform sampler2D tx;uniform float rdy;varying vec3 vc;varying float vid;varying float vst;void main(){vec2 d=gl_PointCoord-.5;float r=length(d);if(r>.5)discard;float ring=smoothstep(.5,.44,r)*smoothstep(.36,.42,r);vec3 col=mix(vec3(.13,.05,.07),vc*.3,.4);vec2 q=(gl_PointCoord-.5)*1.3+.5;float inside=step(0.,q.x)*step(q.x,1.)*step(0.,q.y)*step(q.y,1.);vec4 ic=texture2D(tx,vec2((vid+clamp(q.x,0.,1.))/8.,clamp(q.y,0.,1.)));float g=dot(ic.rgb,vec3(.3,.59,.11));vec3 icc=mix(vec3(g)*.8,ic.rgb,vst>.9?1.:.25);col=mix(col,icc,ic.a*inside*rdy*(vst>.9?1.:.75));col+=vec3(1.,.88,.55)*ring;gl_FragColor=vec4(col,1.);}');
    const pMote = prog(
      'attribute vec3 p;attribute float s;uniform mat4 M;uniform mat4 VP;uniform float t;uniform float dpr;varying float a;void main(){float h=mod(p.y+t*s,5.);vec3 q=vec3(p.x+sin(t*.6+p.z*3.)*.2,-1.+h,p.z);gl_Position=VP*(M*vec4(q,1.));a=sin(h/5.*3.1416);gl_PointSize=(1.5+s*4.)*dpr;}',
      'precision mediump float;varying float a;void main(){vec2 d=gl_PointCoord-.5;float r=length(d);if(r>.5)discard;gl_FragColor=vec4(1.,.72,.35,(1.-r*2.)*a*.8);}');

    const hash = (i, j) => { const x = Math.sin(i * 127.1 + j * 311.7) * 43758.5453; return x - Math.floor(x); };
    const vn = (x, y) => { const i = Math.floor(x), j = Math.floor(y), fx = x - i, fy = y - j, u = fx * fx * (3 - 2 * fx), v = fy * fy * (3 - 2 * fy); const a = hash(i, j), b = hash(i + 1, j), c = hash(i, j + 1), d = hash(i + 1, j + 1); return a + (b - a) * u + (c - a) * v + (a - b - c + d) * u * v; };
    const fbm = (x, y) => { let s = 0, a = 0.5, f = 1; for (let o = 0; o < 5; o++) { s += a * vn(x * f, y * f); f *= 2.03; a *= 0.5; } return s; };
    const ridge = (x, y) => { let s = 0, a = 0.5, f = 1; for (let o = 0; o < 5; o++) { let n = 1 - Math.abs(vn(x * f, y * f) * 2 - 1); n *= n; s += a * n; f *= 2.1; a *= 0.5; } return s; };
    const sm = (a, b, t) => { let k = (t - a) / (b - a); k = k < 0 ? 0 : (k > 1 ? 1 : k); return k * k * (3 - 2 * k); };
    const mix = (a, b, k) => [a[0] + (b[0] - a[0]) * k, a[1] + (b[1] - a[1]) * k, a[2] + (b[2] - a[2]) * k];
    const S = 3.3, HS = 4.6, PC = [0, -0.45];
    const g = (x, z, cx, cz, s, a) => a * Math.exp(-((x - cx) * (x - cx) + (z - cz) * (z - cz)) / s);
    const edge = () => 0;
    // un massif qui remplit toute la largeur : le grand pic au centre, des contreforts rouille enneigés de part et d'autre, un lac devant
    const hTop = (x, z) => {
      const dx = x - PC[0], dz = (z - PC[1]) * 1.15, rr = Math.hypot(dx, dz) + (fbm(x * 3 + 1, z * 3 + 5) - 0.5) * 0.06;
      const k = Math.max(0, 1 - rr / 1.15);
      let peak = HS * Math.pow(k, 1.75) + ridge(x * 3.1 + 1.3, z * 3.1 + 0.7) * 0.6 * Math.min(1, k * 2.2) * (1 - k * 0.5);
      const cap = HS * 0.97; if (peak > cap) peak = cap + (peak - cap) * 0.15;
      const ax = Math.abs(x);
      const hills = (0.35 + ridge(x * 1.25 + 5.3, z * 1.5 + 2.1) * 1.5 + (fbm(x * 2.4, z * 2.4) - 0.5) * 0.4) * sm(0.12, 0.7, ax + Math.max(0, -z) * 0.6) * sm(1.05, 0.45, z);
      const back = (1.2 + ridge(x * 0.9 + 11, z * 0.9 + 4) * 2.2) * sm(-0.7, -1.3, z);
      let h = Math.max(peak, hills, back * 0.9) + (fbm(x * 5 + 3, z * 5 + 8) - 0.5) * 0.08;
      h -= sm(0.55, 0.95, z) * 1.1;
      return h;
    };
    const hBot = () => 0;
    const X0 = -2.8, X1 = 2.8, Z0 = -1.7, Z1 = 1.15, NX = 240, NZ = 130, E = 0.004;
    const P = [], NR = [], C = [], I = [];
    const rockD = [0.2, 0.18, 0.21], rockL = [0.44, 0.43, 0.48], rust = [0.42, 0.25, 0.19], rustL = [0.56, 0.36, 0.26], snow = [0.9, 0.93, 0.99];
    for (let j = 0; j <= NZ; j++) for (let i = 0; i <= NX; i++) {
      const x = X0 + (X1 - X0) * i / NX, z = Z0 + (Z1 - Z0) * j / NZ, y = hTop(x, z);
      const dx = (hTop(x + E, z) - hTop(x - E, z)) / (2 * E * S), dz = (hTop(x, z + E) - hTop(x, z - E)) / (2 * E * S);
      let n = [-dx, 1, -dz]; const l = Math.hypot(n[0], n[1], n[2]); n = n.map((q) => q / l);
      P.push(x * S, y, z * S); NR.push(n[0], n[1], n[2]);
      const nz = fbm(x * 9 + 2, z * 9 + 4), slope = 1 - n[1];
      const onPeak = sm(0.15, 0.5, Math.max(0, 1 - Math.hypot(x - PC[0], (z - PC[1]) * 1.15) / 1.15));
      const strata = 0.5 + 0.5 * Math.sin(y * 20 + fbm(x * 6, z * 6) * 6);
      let col = mix(mix(rust, rustL, nz), mix(rockD, rockL, nz * 0.5 + strata * 0.4), onPeak);
      const snowAmt = Math.min(1, (1 - sm(0.42, 0.7, slope)) * sm(0.7 - onPeak * 0.4, 1.3 - onPeak * 0.5, y + (nz - 0.5) * 0.7) + sm(3.4, 4.2, y) * 0.8);
      col = mix(col, snow, snowAmt);
      if (y < 0.02) col = mix(col, [0.14, 0.13, 0.16], 0.6);
      C.push(col[0], col[1], col[2]);
    }
    for (let j = 0; j < NZ; j++) for (let i = 0; i < NX; i++) { const a = j * (NX + 1) + i, b = a + 1, c = a + NX + 1, d = c + 1; I.push(a, c, b, b, c, d); }
    const ext = gl.getExtension('OES_element_index_uint');
    const IA = ext ? new Uint32Array(I) : new Uint16Array(I);
    const itype = ext ? gl.UNSIGNED_INT : gl.UNSIGNED_SHORT;

    const cur = 3, mt = (k) => 0.04 + k / 7 * 0.92, ucur = mt(cur);
    const pathXZ = (t) => { const tt = Math.pow(t, 0.85); return [PC[0] + (0.34 * (1 - tt) + 0.012) * Math.sin(tt * Math.PI * 7), 0.36 - tt * (0.36 - PC[1])]; };
    const ribbon = (w) => {
      const RP = [], RU = [], RS = [], NS = 260;
      for (let k = 0; k <= NS; k++) {
        const t = k / NS, a = pathXZ(Math.max(0, t - 0.002)), b = pathXZ(Math.min(1, t + 0.002)), m = pathXZ(t);
        let tx = b[0] - a[0], tz = b[1] - a[1]; const tl = Math.hypot(tx, tz) || 1; tx /= tl; tz /= tl;
        const sx = -tz, sz = tx, wn = w / S;
        [-1, 1].forEach((sd) => { const x = m[0] + sx * wn * sd, z = m[1] + sz * wn * sd; RP.push(x * S, hTop(x, z) + 0.06, z * S); RU.push(t); RS.push(sd); });
      }
      return { p: RP, u: RU, s: RS, n: RP.length / 3 };
    };
    const rib = ribbon(0.1), glw = ribbon(0.32);
    const mk = [];
    const MP = [], MC = [], MI = [];
    for (let k = 0; k < 8; k++) { const q = pathXZ(mt(k)); const v = [q[0] * S, hTop(q[0], q[1]) + 0.16, q[1] * S]; mk.push(v); MP.push(v[0], v[1], v[2]); const c = k < cur ? [0.9, 0.68, 0.28] : (k === cur ? [1, 0.84, 0.44] : [0.82, 0.76, 0.7]); MC.push(c[0], c[1], c[2]); MI.push(k); }
    const EP = [], ES = [];
    for (let i = 0; i < 60; i++) { const a = hash(i, 3) * 6.28, r = 1.2 + hash(i, 7) * 2.6; EP.push(r * Math.cos(a), hash(i, 11) * 5, r * Math.sin(a)); ES.push(0.12 + hash(i, 13) * 0.3); }


    // —— objets taillés : la porte d'Erebor au pied du sentier, l'autel au sommet ——
    const OP = [], ON = [], OC = [], OE = [];
    const otri = (a, b, c, col, e, ref) => {
      let ux = b[0] - a[0], uy = b[1] - a[1], uz = b[2] - a[2], vx = c[0] - a[0], vy = c[1] - a[1], vz = c[2] - a[2];
      let nx = uy * vz - uz * vy, ny = uz * vx - ux * vz, nz = ux * vy - uy * vx; const l = Math.hypot(nx, ny, nz); if (l < 1e-9) return; nx /= l; ny /= l; nz /= l;
      if (ref) { const cx = (a[0] + b[0] + c[0]) / 3 - ref[0], cyy = (a[1] + b[1] + c[1]) / 3 - ref[1], cz = (a[2] + b[2] + c[2]) / 3 - ref[2]; if (nx * cx + ny * cyy + nz * cz < 0) { nx = -nx; ny = -ny; nz = -nz; } }
      [a, b, c].forEach((v) => { OP.push(v[0], v[1], v[2]); ON.push(nx, ny, nz); OC.push(col[0], col[1], col[2]); OE.push(e || 0); });
    };
    const obox = (c, s, col, ang, e) => {
      const ca = Math.cos(ang || 0), sa = Math.sin(ang || 0), P = (x, y, z) => [c[0] + x * ca - z * sa, c[1] + y, c[2] + x * sa + z * ca];
      const hx = s[0] / 2, hy = s[1] / 2, hz = s[2] / 2;
      const v = [P(-hx, -hy, -hz), P(hx, -hy, -hz), P(hx, hy, -hz), P(-hx, hy, -hz), P(-hx, -hy, hz), P(hx, -hy, hz), P(hx, hy, hz), P(-hx, hy, hz)];
      [[0, 1, 2, 3], [4, 5, 6, 7], [0, 1, 5, 4], [3, 2, 6, 7], [0, 3, 7, 4], [1, 2, 6, 5]].forEach((q) => { otri(v[q[0]], v[q[1]], v[q[2]], col, e, c); otri(v[q[0]], v[q[2]], v[q[3]], col, e, c); });
    };
    const olathe = (prof, seg, col, o, e, ph) => {
      const rf = [o[0], o[1] + (prof[0][1] + prof[prof.length - 1][1]) / 2, o[2]];
      for (let i = 0; i < prof.length - 1; i++) for (let j = 0; j < seg; j++) {
        const A = (ph || 0) + j / seg * 6.2832, B = (ph || 0) + (j + 1) / seg * 6.2832, r0 = prof[i][0], y0 = prof[i][1], r1 = prof[i + 1][0], y1 = prof[i + 1][1];
        const p00 = [o[0] + r0 * Math.cos(A), o[1] + y0, o[2] + r0 * Math.sin(A)], p01 = [o[0] + r0 * Math.cos(B), o[1] + y0, o[2] + r0 * Math.sin(B)], p10 = [o[0] + r1 * Math.cos(A), o[1] + y1, o[2] + r1 * Math.sin(A)], p11 = [o[0] + r1 * Math.cos(B), o[1] + y1, o[2] + r1 * Math.sin(B)];
        otri(p00, p01, p11, prof[i][2] || col, e, rf); otri(p00, p11, p10, prof[i][2] || col, e, rf);
      }
    };
    const OHS = [];
    const gold = [0.92, 0.7, 0.3], stoneL = [0.5, 0.43, 0.4], stoneD = [0.27, 0.21, 0.2], fire = [1, 0.62, 0.22];
    // la cité-porte : façade taillée dans le pied du pic, statues-gardiennes, tours, porte lumineuse
    const GZn = 0.36, GS = 0.42, GX = 0, GZ = GZn * S, GY = hTop(0, GZn + 0.05) - 0.02;
    const GL = (x, y, z) => [GX + x * GS, GY + y * GS, GZ + z * GS];
    const gbox = (c, sz, col, ang, e) => obox(c, sz.map((v) => v * GS), col, ang, e);
    gbox(GL(0, 1.1, -0.75), [2.4, 2.4, 1.3], stoneD, 0);
    gbox(GL(0, 1.08, -0.1), [1.7, 2.16, 0.26], stoneL, 0);
    gbox(GL(0, 2.24, -0.05), [1.95, 0.2, 0.34], stoneL, 0); gbox(GL(0, 2.24, 0.125), [1.8, 0.05, 0.02], gold, 0);
    gbox(GL(0, 0.66, 0.04), [0.84, 1.32, 0.06], [0.07, 0.04, 0.04], 0);
    [-0.55, 0.55].forEach((x) => { gbox(GL(x, 0.68, 0.13), [0.17, 1.36, 0.17], stoneL, 0); gbox(GL(x, 1.38, 0.13), [0.25, 0.07, 0.23], gold, 0); });
    gbox(GL(0, 1.47, 0.13), [1.32, 0.16, 0.25], stoneL, 0); gbox(GL(0, 1.47, 0.26), [1.15, 0.04, 0.02], gold, 0);
    otri(GL(-0.66, 1.55, 0.14), GL(0.66, 1.55, 0.14), GL(0, 1.88, 0.14), stoneL, 0, GL(0, 1.6, -1)); otri(GL(-0.4, 1.58, 0.17), GL(0.4, 1.58, 0.17), GL(0, 1.79, 0.17), gold, 0, GL(0, 1.6, -1));
    const dz = 0.085, doorC = [1, 0.8, 0.45], dw = 0.31, dh = 0.8;
    otri(GL(-dw, 0.04, dz), GL(dw, 0.04, dz), GL(dw, dh, dz), doorC, 1, GL(0, 0.5, -1)); otri(GL(-dw, 0.04, dz), GL(dw, dh, dz), GL(-dw, dh, dz), doorC, 1, GL(0, 0.5, -1));
    for (let i = 0; i < 14; i++) { const a0 = i / 14 * Math.PI, a1 = (i + 1) / 14 * Math.PI; otri(GL(0, dh, dz), GL(Math.cos(a0) * dw, dh + Math.sin(a0) * dw, dz), GL(Math.cos(a1) * dw, dh + Math.sin(a1) * dw, dz), doorC, 1, GL(0, 0.5, -1)); }
    gbox(GL(0, 0.58, dz + 0.01), [0.025, 1.08, 0.01], [0.55, 0.3, 0.1], 0, 0.6);
    for (let i = 0; i < 6; i++) gbox(GL(-0.6 + i * 0.24, 1.98, 0.04), [0.05, 0.16, 0.03], [1, 0.72, 0.38], 0, 1);
    gbox(GL(0, 0.02, 0.4), [1.3, 0.1, 0.34], stoneL, 0); gbox(GL(0, -0.05, 0.7), [1.55, 0.1, 0.34], stoneL, 0); gbox(GL(0, -0.12, 1.0), [1.8, 0.1, 0.34], stoneL, 0);
    [-0.9, 0.9].forEach((x) => { const o = GL(x, 0, 0.5); const sc = (pr) => pr.map((q) => [q[0] * GS, q[1] * GS, q[2]]); olathe(sc([[0.09, 0], [0.06, 0.05], [0.035, 0.08], [0.035, 0.34], [0.11, 0.38], [0.13, 0.46], [0, 0.46]]), 8, [0.35, 0.26, 0.17], o); olathe(sc([[0.1, 0.45, [1, 0.5, 0.15]], [0.06, 0.58], [0, 0.72]]), 7, fire, o, 1); });
    // l'autel, petit, tout en haut du pic
    const TX = PC[0] * S, TZ = PC[1] * S, TY = hTop(PC[0], PC[1]) - 0.02, AK = 0.3;
    olathe([[0, TY + 0.1 * AK, [0.56, 0.49, 0.45]], [0.52 * AK, TY + 0.1 * AK], [0.58 * AK, TY + 0.03 * AK], [0.62 * AK, TY - 0.06]], 14, stoneL, [TX, 0, TZ]);
    olathe([[0.47 * AK, TY + 0.106 * AK], [0.53 * AK, TY + 0.106 * AK]], 28, gold, [TX, 0, TZ]);
    const NPIL = 7, PR = 0.42 * AK, pil = [];
    for (let i = 0; i < NPIL; i++) { const a = i / NPIL * 6.2832 + 0.2; const px = TX + Math.cos(a) * PR, pz = TZ + Math.sin(a) * PR; pil.push([px, pz]); obox([px, TY + 0.38 * AK, pz], [0.075 * AK, 0.56 * AK, 0.075 * AK], stoneL, -a); obox([px, TY + 0.68 * AK, pz], [0.11 * AK, 0.05 * AK, 0.11 * AK], gold, -a, 0.15); }
    for (let i = 0; i < NPIL; i++) { const p0 = pil[i], p1 = pil[(i + 1) % NPIL], mx = (p0[0] + p1[0]) / 2, mz = (p0[1] + p1[1]) / 2, len = Math.hypot(p1[0] - p0[0], p1[1] - p0[1]); obox([mx, TY + 0.73 * AK, mz], [len + 0.06 * AK, 0.06 * AK, 0.07 * AK], stoneL, Math.atan2(p1[1] - p0[1], p1[0] - p0[0])); }
    obox([TX, TY + 0.21 * AK, TZ], [0.26 * AK, 0.22 * AK, 0.17 * AK], stoneD, 0.2); obox([TX, TY + 0.335 * AK, TZ], [0.3 * AK, 0.035 * AK, 0.21 * AK], gold, 0.2);
    olathe([[0, 0], [0.075 * AK, 0.11 * AK], [0, 0.23 * AK]], 4, [1, 0.93, 0.72], [TX, TY + 0.44 * AK, TZ], 1, 0.3);
    { const wc = [0.1, 0.12, 0.17]; otri([-40, -0.02, 1.2], [40, -0.02, 1.2], [40, -0.02, 30], wc, 0, [0, -5, 5]); otri([-40, -0.02, 1.2], [40, -0.02, 30], [-40, -0.02, 30], wc, 0, [0, -5, 5]); }
    const doorW = GL(0, 0.6, 0.45), gemW = [TX, TY + 0.55 * AK, TZ];
    const GLP = [], GLC = [], GLS = [], GLH = [];
    const glow = (p, c, s, ph) => { GLP.push(p[0], p[1], p[2]); GLC.push(c[0], c[1], c[2]); GLS.push(s); GLH.push(ph); };
    glow(GL(0, 0.6, 0.25), [1, 0.7, 0.32], 3.4 * GS, 0); glow(GL(0, 0.65, 0.3), [1, 0.85, 0.5], 1.4 * GS, 1.3);
    glow(GL(-0.9, 0.62, 0.5), [1, 0.55, 0.2], 0.7 * GS, 2); glow(GL(0.9, 0.62, 0.5), [1, 0.55, 0.2], 0.7 * GS, 3.1);
    glow(GL(0, 1.98, 0.1), [1, 0.7, 0.35], 1.6 * GS, 4);
    glow(gemW, [1, 0.9, 0.62], 1.1, 0.5); glow(gemW, [1, 0.97, 0.85], 0.38, 2.4);
    const BMP = [], BMV = [];
    [[1, 0], [0, 1], [0.7, 0.7], [0.7, -0.7]].forEach((ax) => { const q = (sx, y, w) => [TX + ax[0] * sx * w, y, TZ + ax[1] * sx * w]; const y0 = TY + 0.18, y1 = TY + 3.5; const A = q(-1, y0, 0.018), B = q(1, y0, 0.018), C = q(1, y1, 0.12), D = q(-1, y1, 0.12); [A, B, C, A, C, D].forEach((p, k) => { BMP.push(p[0], p[1], p[2]); BMV.push([0, 0, 1, 0, 1, 1][k], [-1, 1, 1, -1, 1, -1][k]); }); });
    const POI = [GL(0, 2.7, -0.1), [TX, TY + 0.45, TZ]];
    const mkBuf = (arr) => { const b = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, b); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(arr), gl.STATIC_DRAW); return b; };
    const tb = { p: mkBuf(P), n: mkBuf(NR), c: mkBuf(C) };
    const ib = gl.createBuffer(); gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, ib); gl.bufferData(gl.ELEMENT_ARRAY_BUFFER, IA, gl.STATIC_DRAW);
    const rb = { p: mkBuf(rib.p), u: mkBuf(rib.u), s: mkBuf(rib.s) }, gb = { p: mkBuf(glw.p), u: mkBuf(glw.u), s: mkBuf(glw.s) };
    const mb = { p: mkBuf(MP), c: mkBuf(MC), i: mkBuf(MI) }, eb = { p: mkBuf(EP), s: mkBuf(ES) };
    const ob = { p: mkBuf(OP), n: mkBuf(ON), c: mkBuf(OC), e: mkBuf(OE) }, glb = { p: mkBuf(GLP), c: mkBuf(GLC), s: mkBuf(GLS), h: mkBuf(GLH) }, bmb = { p: mkBuf(BMP), v: mkBuf(BMV) };
    const rtex = gl.createTexture(); let rdy = 0;
    try { const im = new Image(); im.onload = () => { gl.bindTexture(gl.TEXTURE_2D, rtex); gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, false); gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, im); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE); rdy = 1; }; im.src = '/_blob/6e7c3eeb905782cf5f99817c93728bcc'; } catch (e) { rdy = 0; }
    const LPA = new Float32Array([doorW[0], doorW[1], doorW[2], gemW[0], gemW[1], gemW[2]]), LCA = new Float32Array([1.3, 0.75, 0.35, 1.2, 1.0, 0.7]);
    const attr = (pr, name, buf, size) => { const loc = gl.getAttribLocation(pr, name); if (loc < 0) return -1; gl.bindBuffer(gl.ARRAY_BUFFER, buf); gl.enableVertexAttribArray(loc); gl.vertexAttribPointer(loc, size, gl.FLOAT, false, 0, 0); return loc; };
    const off = (locs) => locs.forEach((l) => { if (l >= 0) gl.disableVertexAttribArray(l); });
    const U = (pr, n) => gl.getUniformLocation(pr, n);
    const mat = (pr, M, VP) => { gl.uniformMatrix4fv(U(pr, 'M'), false, new Float32Array(M)); gl.uniformMatrix4fv(U(pr, 'VP'), false, new Float32Array(VP)); };

    const mul = (a, b) => { const r = new Array(16).fill(0); for (let c = 0; c < 4; c++) for (let rr = 0; rr < 4; rr++) for (let k = 0; k < 4; k++) r[c * 4 + rr] += a[k * 4 + rr] * b[c * 4 + k]; return r; };
    const persp = (f, a, nn, ff) => { const t = 1 / Math.tan(f / 2); return [t / a, 0, 0, 0, 0, t, 0, 0, 0, 0, (ff + nn) / (nn - ff), -1, 0, 0, 2 * ff * nn / (nn - ff), 0]; };
    const rotY = (a) => { const c = Math.cos(a), s = Math.sin(a); return [c, 0, -s, 0, 0, 1, 0, 0, s, 0, c, 0, 0, 0, 0, 1]; };
    const rotX = (a) => { const c = Math.cos(a), s = Math.sin(a); return [1, 0, 0, 0, 0, c, s, 0, 0, -s, c, 0, 0, 0, 0, 1]; };
    const tr = (x, y, z) => [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, x, y, z, 1];
    const xf = (Mx, q) => [Mx[0] * q[0] + Mx[4] * q[1] + Mx[8] * q[2] + Mx[12], Mx[1] * q[0] + Mx[5] * q[1] + Mx[9] * q[2] + Mx[13], Mx[2] * q[0] + Mx[6] * q[1] + Mx[10] * q[2] + Mx[14]];
    const proj = (MVP, q, w, h) => { const v = [0, 0, 0, 0]; for (let r = 0; r < 4; r++) v[r] = MVP[r] * q[0] + MVP[4 + r] * q[1] + MVP[8 + r] * q[2] + MVP[12 + r]; return [(v[0] / v[3] * 0.5 + 0.5) * w, (1 - (v[1] / v[3] * 0.5 + 0.5)) * h]; };

    let last = performance.now(), clock = 0, cy = 0, cp = 0, yaw = 0, dist = 12, pitch = 0.08, F = [0, 1.9, -0.3];
    this.mpos = [];
    const frame = (now) => {
      const dt = Math.min(0.05, (now - last) / 1000); last = now;
      const vis = this.state.visit;
      if (this.state.spin && !this.reduce && vis < 0) clock += dt; else if (!this.reduce) clock += dt * 0.25;
      const dpr = Math.min(2, window.devicePixelRatio || 1), w = cv.clientWidth, h = cv.clientHeight;
      if (cv.width !== Math.round(w * dpr) || cv.height !== Math.round(h * dpr)) { cv.width = Math.round(w * dpr); cv.height = Math.round(h * dpr); }
      gl.viewport(0, 0, cv.width, cv.height); gl.clearColor(0, 0, 0, 0); gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
      cy += (this.tx - cy) * 0.05; cp += (this.ty - cp) * 0.05;
      const k = this.reduce ? 1 : 0.06;
      const yawT = vis >= 0 ? -Math.atan2(mk[vis][0], mk[vis][2]) + cy * 0.25 : Math.sin(clock * 0.11) * 0.07 + cy * 0.25;
      yaw += (yawT - yaw) * k; dist += ((vis >= 0 ? 3.8 : 12) - dist) * k; pitch += ((vis >= 0 ? 0.42 : 0.08 + cp * 0.6) - pitch) * k;
      const bob = vis >= 0 ? 0 : Math.sin(clock * 0.8) * 0.12;
      const M = mul(tr(0, bob, 0), rotY(yaw));
      const FT = vis >= 0 ? xf(M, [mk[vis][0], mk[vis][1] + 0.35, mk[vis][2]]) : [0, 1.9, -0.3];
      for (let i = 0; i < 3; i++) F[i] += (FT[i] - F[i]) * k;
      const V = mul(mul(tr(0, 0, -dist), rotX(pitch)), tr(-F[0], -F[1], -F[2]));
      const PRJ = persp(0.62, w / Math.max(h, 1), 0.1, 100), VP = mul(PRJ, V);
      const flick = 0.92 + 0.08 * Math.sin(clock * 7.3) * Math.sin(clock * 3.1);
      const MVP = mul(VP, M);
      gl.enable(gl.DEPTH_TEST); gl.depthMask(true); gl.disable(gl.BLEND);
      gl.useProgram(pTerrain); mat(pTerrain, M, VP); gl.uniform3fv(U(pTerrain, 'lp'), LPA); gl.uniform3fv(U(pTerrain, 'lc'), LCA); gl.uniform1f(U(pTerrain, 'fl'), flick);
      const l1 = [attr(pTerrain, 'p', tb.p, 3), attr(pTerrain, 'n', tb.n, 3), attr(pTerrain, 'c', tb.c, 3)];
      gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, ib); gl.drawElements(gl.TRIANGLES, IA.length, itype, 0); off(l1);
      gl.useProgram(pObj); mat(pObj, M, VP); gl.uniform3fv(U(pObj, 'lp'), LPA); gl.uniform3fv(U(pObj, 'lc'), LCA); gl.uniform1f(U(pObj, 'fl'), flick);
      const l0 = [attr(pObj, 'p', ob.p, 3), attr(pObj, 'n', ob.n, 3), attr(pObj, 'c', ob.c, 3), attr(pObj, 'e', ob.e, 1)]; gl.drawArrays(gl.TRIANGLES, 0, OP.length / 3); off(l0);
      gl.enable(gl.BLEND); gl.depthMask(false); gl.enable(gl.POLYGON_OFFSET_FILL); gl.polygonOffset(-2, -2);
      gl.useProgram(pTrail); mat(pTrail, M, VP); gl.uniform1f(U(pTrail, 't'), clock); gl.uniform1f(U(pTrail, 'ucur'), ucur);
      gl.blendFunc(gl.SRC_ALPHA, gl.ONE); gl.uniform1f(U(pTrail, 'glow'), 1);
      let l2 = [attr(pTrail, 'p', gb.p, 3), attr(pTrail, 'u', gb.u, 1), attr(pTrail, 'sd', gb.s, 1)]; gl.drawArrays(gl.TRIANGLE_STRIP, 0, glw.n); off(l2);
      gl.blendFunc(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA); gl.uniform1f(U(pTrail, 'glow'), 0);
      l2 = [attr(pTrail, 'p', rb.p, 3), attr(pTrail, 'u', rb.u, 1), attr(pTrail, 'sd', rb.s, 1)]; gl.drawArrays(gl.TRIANGLE_STRIP, 0, rib.n); off(l2);
      gl.disable(gl.POLYGON_OFFSET_FILL);
      gl.useProgram(pMark); mat(pMark, M, VP);
      gl.uniform1f(U(pMark, 'dpr'), dpr); gl.uniform1f(U(pMark, 't'), clock); gl.uniform1f(U(pMark, 'hov'), this.state.hov); gl.uniform1f(U(pMark, 'cur'), cur); gl.uniform1f(U(pMark, 'vis'), vis); gl.activeTexture(gl.TEXTURE0); gl.bindTexture(gl.TEXTURE_2D, rtex); gl.uniform1i(U(pMark, 'tx'), 0); gl.uniform1f(U(pMark, 'rdy'), rdy);
      const l3 = [attr(pMark, 'p', mb.p, 3), attr(pMark, 'c', mb.c, 3), attr(pMark, 'id', mb.i, 1)]; gl.disable(gl.DEPTH_TEST); gl.drawArrays(gl.POINTS, 0, 8); off(l3);
      gl.blendFunc(gl.SRC_ALPHA, gl.ONE);
      gl.useProgram(pMote); mat(pMote, M, VP); gl.uniform1f(U(pMote, 't'), clock); gl.uniform1f(U(pMote, 'dpr'), dpr);
      const l4 = [attr(pMote, 'p', eb.p, 3), attr(pMote, 's', eb.s, 1)]; gl.drawArrays(gl.POINTS, 0, EP.length / 3); off(l4);
      gl.enable(gl.DEPTH_TEST); gl.blendFunc(gl.ONE, gl.ONE);
      gl.useProgram(pBeam); mat(pBeam, M, VP); gl.uniform1f(U(pBeam, 'tb'), clock);
      const l5 = [attr(pBeam, 'p', bmb.p, 3), attr(pBeam, 'v', bmb.v, 2)]; gl.drawArrays(gl.TRIANGLES, 0, BMP.length / 3); off(l5);
      gl.useProgram(pGlow); mat(pGlow, M, VP); gl.uniform1f(U(pGlow, 'tg'), clock); gl.uniform1f(U(pGlow, 'psz'), PRJ[5] * cv.height * 0.5);
      gl.disable(gl.DEPTH_TEST);
      const l6 = [attr(pGlow, 'p', glb.p, 3), attr(pGlow, 'c', glb.c, 3), attr(pGlow, 's', glb.s, 1), attr(pGlow, 'ph', glb.h, 1)]; gl.drawArrays(gl.POINTS, 0, GLP.length / 3); off(l6);
      gl.depthMask(true);
      this.mpos = mk.map((q) => proj(MVP, q, w, h));
      const c = this.mpos[cur];
      if (this.lab) this.lab.style.transform = 'translate(' + c[0].toFixed(1) + 'px,' + (c[1] - 16).toFixed(1) + 'px)';
      if (this.poi) { const kids = this.poi.children; POI.forEach((q, i) => { const pp = proj(MVP, q, w, h); if (kids[i]) kids[i].style.transform = 'translate(' + pp[0].toFixed(1) + 'px,' + pp[1].toFixed(1) + 'px)'; }); }
      const hv = this.state.hov;
      if (this.tip && hv >= 0) { const q = this.mpos[hv]; this.tip.style.transform = 'translate(' + q[0].toFixed(1) + 'px,' + (q[1] - 18).toFixed(1) + 'px)'; }
      if (!this.state.ready) this.setState({ ready: true });
      this.raf = requestAnimationFrame(frame);
    };
    this.raf = requestAnimationFrame(frame);
  }

  renderVals() {
    const RI = ['/_blob/bba64d47c807f3819489860a8838641c','/_blob/568742b821a6dea5260a5b2096f0be78','/_blob/4a9f043845adcdae2a78bfdfebb72c4e','/_blob/9c03de95defe0f5e1d756ab128412a81','/_blob/927a11a4d05e5b78615bcf8a97640f21','/_blob/21c8ce9d4640aeaba89fff6b4c1647e4','/_blob/8ba5e6f4de1518550934c8af043a7dfc','/_blob/00397093c5fef363f5c8e60f9b3f03a3'];
    const pts = (a) => a.map((p) => p[0].toFixed(1) + ',' + p[1].toFixed(1)).join(' ');
    const cur = 3;
    const names = ['Néophyte', 'Explorateur', 'Sentinelle', 'Gardien', 'Vétéran', 'Seigneur', 'Héro', 'Légende'];
    const hov = this.state.hov, visit = this.state.visit;
    const condsLong = ['Dès ton arrivée dans la guilde.', 'Après 14 jours dans la guilde.', 'Après 2 mois. Donne accès au coffre de guilde.', 'Après 4 mois dans la guilde.', 'Après 1 an dans la guilde.', 'Après 1 an et demi dans la guilde.', 'Après 2 ans dans la guilde.', 'Après 2 ans et demi dans la guilde.'];
    const cnt = [3, 11, 18, 24, 37, 21, 16, 22];
    const plur = ['Néophytes', 'Explorateurs', 'Sentinelles', 'Gardiens', 'Vétérans', 'Seigneurs', 'Héros', 'Légendes'];
    const who = [['Brumefer', 'Grumelle', 'Paxou'], ['Tisonne', 'Grisaille', 'Mûrine'], ['Sablerouge', 'Fendival', 'Orme'], ['Siisko', 'Kaelith', 'Vespère'], ['Lunesang', 'Mirelune', 'Corbalt'], ['Pépin-Doré', 'Ysolde', 'Brasier'], ['Oxalis', 'Tharn', 'Ombelle'], ['Vorgan', 'Aldémire', 'Ombreval']];
    const stat = ['Palier franchi', 'Palier franchi', 'Palier franchi', 'Tu es ici depuis 6 mois', 'Tu y seras dans 43 jours', 'Dans 7 mois et demi', 'Dans 1 an et 1 mois', 'Dans 1 an et 7 mois'];
    const info = (i) => ({ icon: RI[i], kicker: 'PALIER ' + (i + 1) + ' SUR 8', name: names[i], status: stat[i], statusColor: i < cur ? '#c2b39b' : (i === cur ? '#f6dc97' : '#e8c46a'), cond: conds[i], condLong: condsLong[i], count: cnt[i] + ' membres', members: who[i], plural: plur[i], first: i === 0, last: i === 7, prevOp: i === 0 ? 0.4 : 1, nextOp: i === 7 ? 0.4 : 1 });
    const goV = (i) => this.setState({ visit: Math.max(0, Math.min(7, i)), hov: -1 });
    const su = 40, sox = 40, soy = 190;
    const S = (x, y, z) => [(x - y) * 0.866 * su + sox, (x + y) * 0.5 * su - z * su + soy];
    const steps = [], stepLabels = [];
    let sx = 0, sy = 0;
    const counts = ['3', '11', '18', '24', '37', '21', '16', '22'];
    const conds = ['1 jour', '14 jours', '2 mois', '4 mois', '1 an', '18 mois', '2 ans', '2 ans ½'];
    const sname = ['Néophyte', 'Explorateur', 'Sentinelle', 'Gardien', 'Vétéran', 'Seigneur', 'Héro', 'Légende'];
    for (let i = 0; i < 8; i++) {
      const x0 = i * 1.4, y0 = -i * 1.4 - 1.2, x1 = x0 + 1.2, y1 = y0 + 1.2, z1 = 0.5 + i * 0.42;
      const done = i < cur, now = i === cur;
      const top = now ? '#d4a648' : (done ? '#6b5436' : (i === 7 ? '#ece4d6' : '#4a3c3e'));
      const left = now ? '#8a5f22' : (done ? '#3b2a22' : (i === 7 ? '#bdb3a6' : '#2e2224'));
      const right = now ? '#664517' : (done ? '#2c1f1a' : (i === 7 ? '#9d9387' : '#221819'));
      const st = now ? '#f6dc97' : (done ? 'rgba(212,166,72,.6)' : 'rgba(241,230,210,.14)');
      steps.push({ pts: pts([S(x0, y1, z1), S(x1, y1, z1), S(x1, y1, 0), S(x0, y1, 0)]), c: left, st });
      steps.push({ pts: pts([S(x1, y0, z1), S(x1, y1, z1), S(x1, y1, 0), S(x1, y0, 0)]), c: right, st });
      steps.push({ pts: pts([S(x0, y0, z1), S(x1, y0, z1), S(x1, y1, z1), S(x0, y1, z1)]), c: top, st });
      const b = S(x1, y1, 0);
      stepLabels.push({ x: b[0].toFixed(1), y: (b[1] + 26).toFixed(1), y2: (b[1] + 44).toFixed(1), y3: (b[1] + 62).toFixed(1), name: now ? 'Gardien · toi' : sname[i], cond: conds[i], count: counts[i] + ' membres', c: now ? '#f6dc97' : (done ? '#f1e6d2' : '#c2b39b'), w: now ? '700' : '500' });
      if (now) { const c = S(x0 + 0.6, y0 + 0.6, z1); sx = c[0].toFixed(1); sy = c[1].toFixed(1); }
    }
    return {
      steps, stepLabels, sx, sy, syTop: (sy - 52).toFixed(1),
      avatars: [{ l: 'K', c: '#5a6b2e' }, { l: 'O', c: '#2e5a6b' }, { l: 'V', c: '#6b2e4f' }, { l: 'L', c: '#7a5a1e' }, { l: '+10', c: '#3a2a2c' }],
      gazette: [
        { t: 'Brumefer rejoint la guilde, recruté par Oxalis', d: 'il y a 2 h', c: '#d4a648' },
        { t: 'Lunesang devient Vétéran', d: 'hier', c: '#b3263a' },
        { t: 'Kaelith ajoute une mule Eniripsa', d: 'hier', c: '#8f8270' },
        { t: 'Tonnerrine quitte la guilde', d: 'il y a 3 j', c: '#5c4a4d' }
      ],
      council: [
        { n: 'Vorgan', r: 'Vieux roi', l: 'V', c: '#5a1420' },
        { n: 'Siisko', r: 'Main du roi', l: 'S', c: '#8e1b2a' },
        { n: 'Oxalis', r: 'Conseillère', l: 'O', c: '#3a2a2c' },
        { n: 'Pépin-Doré', r: 'Troubadour', l: 'P', c: '#3a2a2c' }
      ],
      help: [
        { tag: 'Donjon', who: 'Kaelith', what: 'cherche un Eniripsa 200 pour Dantinéa' },
        { tag: 'Forgemage', who: 'Brumefer', what: 'a besoin d’un forgemage de cape' },
        { tag: 'Songes', who: 'Lunesang', what: 'monte un groupe samedi, 2 places' }
      ],
      legend: names.map((nm, i) => ({ icon: RI[i], iop: i <= cur ? 1 : 0.55, ifilt: i <= cur ? 'none' : 'grayscale(.85)', name: i === cur ? 'Gardien · toi' : nm, c: i === cur ? '#f6dc97' : (i < cur ? '#f1e6d2' : '#a8987f'), w: i === cur ? '700' : '400', fill: i < cur ? '#d4a648' : (i === cur ? '#b3263a' : 'transparent'), bg: (hov === i || visit === i) ? 'rgba(212,166,72,.16)' : 'transparent', on: () => this.setState({ hov: i }), go: () => goV(i) })),
      off: () => this.setState({ hov: -1 }),
      tip: info(hov >= 0 ? hov : 0), tipOn: hov >= 0 ? 1 : 0, labelOn: this.state.ready && hov !== cur ? 1 : 0,
      visiting: visit >= 0, v: info(visit >= 0 ? visit : 0),
      prevVisit: (e) => { e.stopPropagation(); goV(visit - 1); }, nextVisit: (e) => { e.stopPropagation(); goV(visit + 1); }, endVisit: (e) => { e.stopPropagation(); this.setState({ visit: -1 }); },
      cursor: hov >= 0 ? 'pointer' : 'default',
      setCanvas: this.setCanvas, setLabel: this.setLabel, setTip: this.setTip, setPoi: this.setPoi,
      hover: (e) => {
        const r = e.currentTarget.getBoundingClientRect(), x = e.clientX - r.left, y = e.clientY - r.top;
        this.tx = (x / r.width - 0.5) * 0.7; this.ty = (y / r.height - 0.5) * 0.18;
        let best = -1, bd = 22;
        (this.mpos || []).forEach((p, i) => { const d = Math.hypot(p[0] - x, p[1] - y); if (d < bd) { bd = d; best = i; } });
        if (e.target && e.target.closest && e.target.closest('aside,button')) best = -1;
        if (best !== this.state.hov) this.setState({ hov: best });
      },
      unhover: () => { this.tx = 0; this.ty = 0; if (this.state.hov !== -1) this.setState({ hov: -1 }); },
      clickMark: () => { if (this.state.hov >= 0) goV(this.state.hov); },
      noGl: !this.state.ok,
      spinLabel: this.state.spin ? 'Figer la montagne' : 'Animer la montagne', spinPressed: this.state.spin ? 'false' : 'true',
      toggleSpin: () => this.setState({ spin: !this.state.spin }),
      cloudsBack: [{ x: 30, y: 90, w: 340, h: 120, d: 16 }, { x: 430, y: 40, w: 340, h: 130, d: 19 }, { x: 560, y: 260, w: 220, h: 90, d: 14 }],
      cloudsFront: [{ x: -40, y: 470, w: 460, h: 150, d: 17 }, { x: 360, y: 500, w: 440, h: 140, d: 21 }, { x: 150, y: 560, w: 420, h: 110, d: 15 }]
    };
  }
}
