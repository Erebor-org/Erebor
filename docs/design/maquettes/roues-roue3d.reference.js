// Référence de la roue 3D de la maquette (rangée P du canevas, composant « Roue3D »).
// WebGL brut, écrit pour la maquette : en production, le refaire en Three.js (spec 11, § 3).
// Ce qu'il faut reprendre :
//   - paint()       : le dessin de la face (texture 1024 px) et ses seuils 48 / 80 / 120 parts ;
//   - lathe(), box() : la géométrie (profil du bord en or, moyeu, gemme, clous, pied et socle) ;
//   - init()        : caméra (36°, oeil (0, 0.32, 4.7), cible (0, -0.3, 0)), inclinaison ry(0.30)·rx(-0.11),
//                     lumières (shader), matériaux (or 0.64/0.49/0.26, pierre appareillée) ;
//   - start(), idx(), loop() : l'angle d'arrivée, la part sous le pointeur, l'ease-out quartique,
//                     le battement du pointeur, la rotation au repos.
// DCLogic, renderVals() et les props sont propres à l'outil de maquette : à ignorer.
class Component extends DCLogic {
  constructor(p) {
    super(p);
    this.state = { ok: true, tick: -1, px: 0, py: 0 };
    this.cv = null; this.cv2 = null; this.ptr = null; this.tries = 0;
    this.theta = 0.35; this.spinning = false; this.clap = 0; this.imgs = {}; this.key = ''; this.lastSpin = null;
    this.setCv = (el) => { if (el) this.cv = el; };
    this.setCv2 = (el) => { if (el && el !== this.cv2) { this.cv2 = el; } };
    this.setPtr = (el) => { if (el) this.ptr = el; };
  }
  demo() {
    const H = {"feca": "/_blob/21d0f0d320fda19d73b34a550f55e334", "osamodas": "/_blob/ef3561e930bd94d0e3236d0ce380d913", "enutrof": "/_blob/08340fe00866946c5f12093b4e5018d5", "sram": "/_blob/eecb76a2e2b665467178a5dde0ca900e", "iop": null};
    const names = ['Siisko', 'Kaelith', 'Mirelune', 'Vorgan', 'Azkar', 'Velyria', 'Corbalt', 'Tisonne', 'Brumaire', 'Ondine', 'Grimbald', 'Sylvanor'];
    const n = Math.max(2, Math.min(200, this.props.count ?? 12));
    const out = [];
    for (let i = 0; i < n; i++) out.push({ label: names[i % names.length] + (i >= names.length ? ' ' + (Math.floor(i / names.length) + 1) : ''), img: null });
    return out;
  }
  segs() { return (this.props.segs && this.props.segs.length) ? this.props.segs : this.demo(); }
  size() { return this.props.size ?? 560; }
  componentDidMount() {
    try { this.reduce = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches); } catch (e) { this.reduce = false; }
    this.tex = document.createElement('canvas'); this.tex.width = 1024; this.tex.height = 1024;
    this.paint();
    try { if (document.fonts && document.fonts.ready) document.fonts.ready.then(() => { this.paint(); }); } catch (e) {}
    this.init();
  }
  componentWillUnmount() { this.dead = true; if (this.raf) cancelAnimationFrame(this.raf); if (this.retry) clearTimeout(this.retry); }
  componentDidUpdate() {
    const segs = this.segs();
    const k = segs.map((s) => s.label + '~' + (s.img || '')).join('|') + '#' + (this.props.highlight ?? -1);
    if (k !== this.key) this.paint();
    const sp = this.props.spin;
    if (sp && sp.id !== this.lastSpin) { this.lastSpin = sp.id; this.start(sp.index); }
  }
  img(url) {
    if (!url) return null;
    let im = this.imgs[url];
    if (!im) { im = new Image(); im.onload = () => { if (!this.dead) this.paint(); }; im.src = url; this.imgs[url] = im; }
    return (im.complete && im.naturalWidth > 0) ? im : null;
  }
  paint() {
    const segs = this.segs(); const hl = this.props.highlight ?? -1;
    this.key = segs.map((s) => s.label + '~' + (s.img || '')).join('|') + '#' + hl;
    const S = 1024, c = S / 2, R = S / 2 - 3, n = segs.length, seg = Math.PI * 2 / n;
    const x = this.tex.getContext('2d'); x.clearRect(0, 0, S, S);
    const cols = ['#7c1828', '#2c1c1d', '#4c2a16'];
    for (let i = 0; i < n; i++) {
      const a0 = i * seg - Math.PI / 2, a1 = (i + 1) * seg - Math.PI / 2;
      x.beginPath(); x.moveTo(c, c); x.arc(c, c, R, a0, a1); x.closePath();
      let col = cols[i % 2]; if (n % 2 === 1 && i === n - 1) col = cols[2];
      if (i === hl) { const g = x.createRadialGradient(c, c, R * 0.2, c, c, R); g.addColorStop(0, '#fff1c2'); g.addColorStop(0.55, '#e8c46a'); g.addColorStop(1, '#a8761f'); x.fillStyle = g; } else x.fillStyle = col;
      x.fill();
    }
    const sh = x.createRadialGradient(c, c, R * 0.15, c, c, R);
    sh.addColorStop(0, 'rgba(0,0,0,.45)'); sh.addColorStop(0.35, 'rgba(0,0,0,0)'); sh.addColorStop(0.9, 'rgba(255,220,160,.06)'); sh.addColorStop(1, 'rgba(0,0,0,.35)');
    x.fillStyle = sh; x.beginPath(); x.arc(c, c, R, 0, Math.PI * 2); x.fill();
    x.strokeStyle = '#d4a648'; x.lineWidth = n <= 60 ? 3 : (n <= 120 ? 1.6 : 1);
    if (n <= 120) for (let i = 0; i < n; i++) { const a = i * seg - Math.PI / 2; x.beginPath(); x.moveTo(c + Math.cos(a) * R * 0.2, c + Math.sin(a) * R * 0.2); x.lineTo(c + Math.cos(a) * R, c + Math.sin(a) * R); x.stroke(); }
    const rp = n > 24 ? R * 0.86 : R * 0.80;
    const ps = Math.min(R * 0.19, 2 * rp * Math.sin(seg / 2) * 0.84);
    const anyImg = segs.some((g) => g.img), showImg = anyImg && n <= 80 && ps >= 16, showTxt = n <= 48;
    for (let i = 0; i < n; i++) {
      const mid = (i + 0.5) * seg - Math.PI / 2, s = segs[i];
      if (showImg) {
        const px = c + Math.cos(mid) * rp, py = c + Math.sin(mid) * rp, im = this.img(s.img);
        x.save(); x.beginPath(); x.arc(px, py, ps / 2, 0, Math.PI * 2); x.closePath();
        x.fillStyle = '#e6e6d9'; x.fill();
        if (im) { x.clip(); x.drawImage(im, px - ps / 2, py - ps / 2, ps, ps); }
        else { x.fillStyle = '#5a3418'; x.font = '700 ' + Math.round(ps * 0.5) + 'px Cinzel, Georgia, serif'; x.textAlign = 'center'; x.textBaseline = 'middle'; x.fillText((s.label || '?').charAt(0), px, py + 1); }
        x.restore();
        x.beginPath(); x.arc(px, py, ps / 2, 0, Math.PI * 2); x.lineWidth = Math.max(2, ps * 0.07); x.strokeStyle = i === hl ? '#7c1828' : '#d4a648'; x.stroke();
      }
      if (showTxt) {
        const fs = Math.max(15, Math.min(40, R * seg * 0.42));
        const rOut = showImg ? rp - ps / 2 - 12 : R * 0.93, rIn = R * 0.25, maxW = rOut - rIn;
        x.save(); x.translate(c, c); x.rotate(mid);
        x.font = '700 ' + Math.round(fs) + 'px Cinzel, Georgia, serif'; x.textAlign = 'right'; x.textBaseline = 'middle';
        const tx = rOut;
        let t = s.label || '';
        if (x.measureText(t).width > maxW) { while (t.length > 1 && x.measureText(t + '…').width > maxW) t = t.slice(0, -1); t += '…'; }
        x.lineWidth = Math.max(3, fs * 0.16); x.strokeStyle = i === hl ? 'rgba(255,240,200,.7)' : 'rgba(0,0,0,.65)'; x.strokeText(t, tx, 0);
        x.fillStyle = i === hl ? '#3a1408' : '#f6eedd'; x.fillText(t, tx, 0);
        x.restore();
      }
    }
    x.beginPath(); x.arc(c, c, R * 0.2, 0, Math.PI * 2); x.fillStyle = '#1a0e0a'; x.fill(); x.lineWidth = 4; x.strokeStyle = '#d4a648'; x.stroke();
    this.texDirty = true;
    if (this.gl) this.buildPegs();
    if (!this.state.ok) this.draw2d();
  }
  // ---------- maths ----------
  m4() { return [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1]; }
  mul(a, b) { const o = new Array(16); for (let i = 0; i < 4; i++) for (let j = 0; j < 4; j++) { let s = 0; for (let k = 0; k < 4; k++) s += a[k * 4 + j] * b[i * 4 + k]; o[i * 4 + j] = s; } return o; }
  rx(a) { const c = Math.cos(a), s = Math.sin(a); return [1, 0, 0, 0, 0, c, s, 0, 0, -s, c, 0, 0, 0, 0, 1]; }
  ry(a) { const c = Math.cos(a), s = Math.sin(a); return [c, 0, -s, 0, 0, 1, 0, 0, s, 0, c, 0, 0, 0, 0, 1]; }
  rz(a) { const c = Math.cos(a), s = Math.sin(a); return [c, s, 0, 0, -s, c, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1]; }
  tr(x, y, z) { return [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, x, y, z, 1]; }
  persp(f, a, n, fa) { const t = 1 / Math.tan(f / 2); return [t / a, 0, 0, 0, 0, t, 0, 0, 0, 0, (fa + n) / (n - fa), -1, 0, 0, 2 * fa * n / (n - fa), 0]; }
  look(e, t, u) {
    const sub = (a, b) => [a[0] - b[0], a[1] - b[1], a[2] - b[2]], nor = (v) => { const l = Math.hypot(v[0], v[1], v[2]); return [v[0] / l, v[1] / l, v[2] / l]; };
    const cr = (a, b) => [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]], dt = (a, b) => a[0] * b[0] + a[1] * b[1] + a[2] * b[2];
    const z = nor(sub(e, t)), x = nor(cr(u, z)), y = cr(z, x);
    return [x[0], y[0], z[0], 0, x[1], y[1], z[1], 0, x[2], y[2], z[2], 0, -dt(x, e), -dt(y, e), -dt(z, e), 1];
  }
  xf(m, p) { const v = [0, 0, 0, 0]; for (let j = 0; j < 4; j++) v[j] = m[j] * p[0] + m[4 + j] * p[1] + m[8 + j] * p[2] + m[12 + j] * p[3]; return v; }
  // ---------- géométrie : position(3) normale(3) uv(2) ----------
  lathe(prof, steps, out) {
    for (const g of prof) {
      const [r0, z0, r1, z1] = g; let nr = g[4], nz = g[5];
      if (nr === undefined) { nr = -(z1 - z0); nz = (r1 - r0); }
      const l = Math.hypot(nr, nz) || 1; nr /= l; nz /= l;
      for (let i = 0; i < steps; i++) {
        const a = i / steps * Math.PI * 2, b = (i + 1) / steps * Math.PI * 2;
        const P = (r, z, t) => [Math.cos(t) * r, Math.sin(t) * r, z, Math.cos(t) * nr, Math.sin(t) * nr, nz, 0, 0];
        const q = [P(r0, z0, a), P(r1, z1, a), P(r1, z1, b), P(r0, z0, b)];
        for (const k of [0, 1, 2, 0, 2, 3]) out.push(...q[k]);
      }
    }
    return out;
  }
  box(x0, x1, y0, y1, z0, z1, out) {
    const f = (a, b, c, d, n) => { for (const p of [a, b, c, a, c, d]) out.push(p[0], p[1], p[2], n[0], n[1], n[2], 0, 0); };
    const A = [x0, y0, z1], B = [x1, y0, z1], C = [x1, y1, z1], D = [x0, y1, z1], E = [x0, y0, z0], F = [x1, y0, z0], G = [x1, y1, z0], H = [x0, y1, z0];
    f(A, B, C, D, [0, 0, 1]); f(F, E, H, G, [0, 0, -1]); f(B, F, G, C, [1, 0, 0]); f(E, A, D, H, [-1, 0, 0]); f(D, C, G, H, [0, 1, 0]); f(E, F, B, A, [0, -1, 0]);
    return out;
  }
  mesh(arr) { const gl = this.gl, b = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, b); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(arr), gl.STATIC_DRAW); return { b, n: arr.length / 8 }; }
  buildPegs() {
    const n = this.segs().length; if (this.pegN === n) return; this.pegN = n;
    if (n > 60) { this.pegs = null; return; }
    const one = this.lathe([[0.022, 0.24, 0.022, 0.12, 1, 0], [0, 0.26, 0.022, 0.24]], 10, []);
    const out = [];
    for (let i = 0; i < n; i++) {
      const a = Math.PI / 2 - i * Math.PI * 2 / n, cx = Math.cos(a) * 1.035, cy = Math.sin(a) * 1.035;
      for (let k = 0; k < one.length; k += 8) out.push(one[k] + cx, one[k + 1] + cy, one[k + 2], one[k + 3], one[k + 4], one[k + 5], 0, 0);
    }
    this.pegs = this.mesh(out);
  }
  init() {
    const cv = this.cv;
    if (!cv) { if (this.tries++ < 40) this.retry = setTimeout(() => this.init(), 100); return; }
    let gl = null;
    try { gl = cv.getContext('webgl', { antialias: true, alpha: true, premultipliedAlpha: true }); } catch (e) { gl = null; }
    const W = this.size(), Hh = Math.round(W * 1.22);
    if (!gl) { this.setState({ ok: false, px: W / 2, py: 4 }); this.loop(); return; }
    this.gl = gl;
    const dpr = Math.min(2, window.devicePixelRatio || 1); cv.width = Math.round(W * dpr); cv.height = Math.round(Hh * dpr);
    const sh = (t, s) => { const o = gl.createShader(t); gl.shaderSource(o, s); gl.compileShader(o); return o; };
    const pr = gl.createProgram();
    gl.attachShader(pr, sh(gl.VERTEX_SHADER, 'attribute vec3 p;attribute vec3 n;attribute vec2 t;uniform mat4 M;uniform mat4 VP;varying vec3 vn;varying vec3 vw;varying vec2 vt;varying vec3 vl;void main(){vec4 w=M*vec4(p,1.);vw=w.xyz;vl=p;vn=(M*vec4(n,0.)).xyz;vt=t;gl_Position=VP*w;}'));
    gl.attachShader(pr, sh(gl.FRAGMENT_SHADER, 'precision mediump float;uniform sampler2D tx;uniform float mode;uniform vec3 col;uniform float spec;uniform vec3 eye;varying vec3 vn;varying vec3 vw;varying vec2 vt;varying vec3 vl;' +
      'void main(){vec3 N=normalize(vn);vec3 V=normalize(eye-vw);vec3 base=col;' +
      'if(mode>.5&&mode<1.5){base=texture2D(tx,vec2(.5+vl.x*.5,.5-vl.y*.5)).rgb;}' +
      'if(mode>1.5){vec2 u=abs(N.y)>.5?vw.xz*vec2(1.,1.4):(abs(N.x)>.5?vw.zy:vw.xy);vec2 q=floor(u*vec2(7.,12.)+vec2(floor(u.y*12.)*.5,0.));float h=fract(sin(dot(q,vec2(12.9898,78.233)))*43758.5453);float m=step(.05,fract(u.y*12.))*step(.03,fract(u.x*7.+floor(u.y*12.)*.5));if(N.y>.5){m=1.;h=.5+.25*h;}base=col*(.8+.28*h)*(.7+.3*m);}' +
      'vec3 L1=normalize(vec3(.45,.8,.95));vec3 L2=normalize(vec3(-.85,.3,-.45));vec3 L3=normalize(vec3(.1,-.7,.6));' +
      'vec3 c=base*(vec3(.26,.19,.17)+max(dot(N,L1),0.)*vec3(.9,.78,.62)+max(dot(N,L2),0.)*vec3(.6,.14,.1)+max(dot(N,L3),0.)*vec3(.16,.09,.07));' +
      'vec3 H=normalize(L1+V);c+=pow(max(dot(N,H),0.),44.)*spec*vec3(1.,.9,.66);' +
      'c+=pow(1.-max(dot(N,V),0.),3.)*vec3(.45,.1,.07)*.5;gl_FragColor=vec4(c,1.);}'));
    gl.linkProgram(pr); gl.useProgram(pr); this.pr = pr;
    this.loc = { p: gl.getAttribLocation(pr, 'p'), n: gl.getAttribLocation(pr, 'n'), t: gl.getAttribLocation(pr, 't'), M: gl.getUniformLocation(pr, 'M'), VP: gl.getUniformLocation(pr, 'VP'), mode: gl.getUniformLocation(pr, 'mode'), col: gl.getUniformLocation(pr, 'col'), spec: gl.getUniformLocation(pr, 'spec'), eye: gl.getUniformLocation(pr, 'eye') };
    // pièces
    const face = []; const st = 160;
    for (let i = 0; i < st; i++) { const a = i / st * Math.PI * 2, b = (i + 1) / st * Math.PI * 2; face.push(0, 0, 0.035, 0, 0, 1, 0, 0, Math.cos(a), Math.sin(a), 0.035, 0, 0, 1, 0, 0, Math.cos(b), Math.sin(b), 0.035, 0, 0, 1, 0, 0); }
    this.face = this.mesh(face);
    this.rim = this.mesh(this.lathe([[0.998, 0.02, 0.998, 0.10, -1, 0], [0.998, 0.10, 1.02, 0.135, -0.4, 1], [1.02, 0.135, 1.07, 0.135, 0, 1], [1.07, 0.135, 1.095, 0.105, 0.8, 0.7], [1.095, 0.105, 1.095, -0.12, 1, 0], [1.095, -0.12, 1.07, -0.15, 0.7, -0.8], [1.07, -0.15, 0.15, -0.15, 0, -1]], 128, []));
    this.hub = this.mesh(this.lathe([[0, 0.265, 0.09, 0.25], [0.09, 0.25, 0.16, 0.2], [0.16, 0.2, 0.2, 0.12], [0.2, 0.12, 0.215, 0.035]], 48, []));
    this.gem = this.mesh(this.lathe([[0, 0.325, 0.055, 0.31], [0.055, 0.31, 0.075, 0.262]], 12, []));
    const stand = []; this.box(-0.62, 0.62, -1.78, -1.52, -0.5, 0.3, stand); this.box(-0.5, 0.5, -1.52, -1.44, -0.42, 0.22, stand); this.box(-0.15, 0.15, -1.44, -0.9, -0.36, -0.16, stand);
    this.stand = this.mesh(stand);
    const band = []; this.box(-0.635, 0.635, -1.545, -1.505, -0.515, 0.315, band); this.box(-0.17, 0.17, -0.98, -0.92, -0.38, -0.14, band);
    this.band = this.mesh(band);
    this.buildPegs();
    this.texObj = gl.createTexture(); gl.bindTexture(gl.TEXTURE_2D, this.texObj);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
    this.texDirty = true;
    gl.enable(gl.DEPTH_TEST);
    // caméra
    this.eye = [0, 0.32, 4.7];
    const P = this.persp(36 * Math.PI / 180, W / Hh, 0.5, 20), Vw = this.look(this.eye, [0, -0.3, 0], [0, 1, 0]);
    this.VP = this.mul(P, Vw);
    this.tilt = this.mul(this.ry(0.30), this.rx(-0.11));
    const tip = this.xf(this.VP, this.xf(this.tilt, [0, 1.03, 0.14, 1]));
    this.setState({ px: Math.round((tip[0] / tip[3] * 0.5 + 0.5) * W), py: Math.round((1 - (tip[1] / tip[3] * 0.5 + 0.5)) * Hh) - 58 });
    this.loop();
  }
  start(k) {
    const n = this.segs().length; if (!n || k < 0 || k >= n) return;
    const seg = Math.PI * 2 / n, T = Math.PI * 2, th0 = this.theta, base = th0 - (((th0 % T) + T) % T);
    const turns = this.reduce ? 0 : 5 + (Math.random() < 0.5 ? 0 : 1), jit = (Math.random() - 0.5) * seg * 0.6;
    let to = base + T * turns + (T - (k + 0.5) * seg) + jit; while (to <= th0 + 0.01) to += T;
    this.from = th0; this.to = to; this.t0 = performance.now(); this.dur = this.reduce ? 500 : 4300 + Math.random() * 700; this.target = k; this.spinning = true;
  }
  idx() { const n = this.segs().length, T = Math.PI * 2; return Math.min(n - 1, Math.floor(((((-this.theta) % T) + T) % T) / (T / n))); }
  loop() {
    if (this.dead) return;
    this.raf = requestAnimationFrame(() => this.loop());
    if (typeof document !== 'undefined' && document.hidden) return;
    const now = performance.now();
    if (this.spinning) {
      const t = Math.min(1, (now - this.t0) / this.dur), e = 1 - Math.pow(1 - t, 4);
      this.theta = this.from + (this.to - this.from) * e;
      if (t >= 1) { this.spinning = false; this.theta = this.to; const k = this.target; if (this.props.onDone) setTimeout(() => this.props.onDone(k), 0); }
    } else if (!this.reduce && (this.props.highlight ?? -1) < 0 && !this.props.spin) { this.theta += 0.0012; }
    const i = this.idx();
    if (i !== this.state.tick) { if (this.state.tick >= 0 && this.spinning) this.clap = 1; this.setState({ tick: i }); }
    this.clap *= 0.82;
    if (this.ptr) this.ptr.style.transform = 'rotate(' + (-22 * this.clap).toFixed(2) + 'deg)';
    if (this.gl) this.draw(); else this.draw2d();
  }
  part(m, M, mode, col, spec) {
    const gl = this.gl, L = this.loc; gl.bindBuffer(gl.ARRAY_BUFFER, m.b);
    gl.enableVertexAttribArray(L.p); gl.vertexAttribPointer(L.p, 3, gl.FLOAT, false, 32, 0);
    if (L.n >= 0) { gl.enableVertexAttribArray(L.n); gl.vertexAttribPointer(L.n, 3, gl.FLOAT, false, 32, 12); }
    if (L.t >= 0) { gl.enableVertexAttribArray(L.t); gl.vertexAttribPointer(L.t, 2, gl.FLOAT, false, 32, 24); }
    gl.uniformMatrix4fv(L.M, false, new Float32Array(M)); gl.uniform1f(L.mode, mode); gl.uniform3fv(L.col, col); gl.uniform1f(L.spec, spec);
    gl.drawArrays(gl.TRIANGLES, 0, m.n);
  }
  draw() {
    const gl = this.gl, L = this.loc;
    if (this.texDirty) { gl.bindTexture(gl.TEXTURE_2D, this.texObj); gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false); gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, this.tex); gl.generateMipmap(gl.TEXTURE_2D); this.texDirty = false; }
    gl.viewport(0, 0, this.cv.width, this.cv.height); gl.clearColor(0, 0, 0, 0); gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
    gl.uniformMatrix4fv(L.VP, false, new Float32Array(this.VP)); gl.uniform3fv(L.eye, this.eye);
    const W = this.mul(this.tilt, this.rz(-this.theta)), base = this.ry(0.30);
    const gold = [0.64, 0.49, 0.26], stone = [0.34, 0.26, 0.24];
    this.part(this.stand, base, 2, stone, 0.08);
    this.part(this.band, base, 0, gold, 0.9);
    this.part(this.face, W, 1, gold, 0.18);
    this.part(this.rim, W, 0, gold, 1.0);
    this.part(this.hub, W, 0, gold, 1.0);
    this.part(this.gem, W, 0, [0.62, 0.08, 0.12], 1.4);
    if (this.pegs) this.part(this.pegs, W, 0, [0.86, 0.70, 0.40], 1.0);
  }
  draw2d() {
    const cv = this.cv2; if (!cv || !this.tex) return;
    const s = this.fb(); if (cv.width !== s * 2) { cv.width = s * 2; cv.height = s * 2; }
    const x = cv.getContext('2d'); x.setTransform(1, 0, 0, 1, 0, 0); x.clearRect(0, 0, cv.width, cv.height);
    x.translate(s, s); x.rotate(this.theta); x.drawImage(this.tex, -s, -s, s * 2, s * 2);
  }
  fb() { return Math.round(this.size() * 0.86); }
  renderVals() {
    const W = this.size(), segs = this.segs(), t = segs[this.state.tick] || null;
    return {
      size: W, h: Math.round(W * 1.22), ok: this.state.ok, noGl: !this.state.ok,
      fbSize: this.fb(), fbLeft: Math.round((W - this.fb()) / 2),
      px: this.state.px, py: this.state.py, setCv: this.setCv, setCv2: this.setCv2, setPtr: this.setPtr,
      showTicker: this.props.showTicker ?? true, tickW: Math.round(W * 0.82),
      tick: { img: t && t.img ? t.img : '', label: t ? t.label : '…' },
      aria: 'Roue de tirage en 3D, ' + segs.length + ' parts',
    };
  }
}
