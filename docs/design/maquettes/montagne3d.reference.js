/**
 * Montagne d'Erebor en WebGL : module de RÉFÉRENCE issu de la maquette validée.
 *
 * But : servir de point de départ fidèle au rendu validé (relief, couleurs, lumières,
 * sentier, jalons, caméra). À porter dans un composable Vue (ex. useMountain) et un
 * composant <Mountain3D>. Aucune dépendance (WebGL 1 natif).
 *
 * Utilisation :
 *   const m = createMountain(canvas, {
 *     currentRank: 3,             // index 0..7 du rang d'ancienneté du membre (-1 si aucun personnage lié)
 *     reducedMotion: false,       // prefers-reduced-motion
 *     onFrame: (markers) => {},   // positions écran [x, y] des 8 jalons, à chaque image (pour les étiquettes HTML)
 *     onReady: () => {},
 *     onError: (reason) => {},    // 'no-webgl' | 'context-lost'
 *   });
 *   m.setPointer(nx, ny);  // position souris normalisée -0.5..0.5 (orientation douce)
 *   m.setHover(i);         // jalon survolé (-1 : aucun)
 *   m.setVisit(i);         // jalon visité, la caméra zoome dessus (-1 : vue d'ensemble)
 *   m.setPaused(bool);     // fige le balancement
 *   m.pickMarker(x, y, r)  // index du jalon le plus proche d'un point écran (px), ou -1
 *   m.destroy();           // à appeler au démontage (libère GPU et boucle)
 */
export function createMountain(canvas, opts = {}) {
  const o = Object.assign({ currentRank: 3, reducedMotion: false, onFrame: null, onReady: null, onError: null }, opts);
  const gl = canvas.getContext('webgl', { antialias: true, alpha: true });
  if (!gl) { o.onError && o.onError('no-webgl'); return null; }

  let pointer = [0, 0], hov = -1, visit = -1, paused = false, raf = 0, dead = false, markers2d = [];

  // ---------- Shaders ----------
  const created = { shaders: [], programs: [], buffers: [] };
  const sh = (type, s) => { const x = gl.createShader(type); gl.shaderSource(x, s); gl.compileShader(x); created.shaders.push(x); return x; };
  const prog = (v, f) => { const p = gl.createProgram(); gl.attachShader(p, sh(gl.VERTEX_SHADER, v)); gl.attachShader(p, sh(gl.FRAGMENT_SHADER, f)); gl.linkProgram(p); created.programs.push(p); return p; };

  const pTerrain = prog(
    'attribute vec3 p;attribute vec3 n;attribute vec3 c;uniform mat4 M;uniform mat4 VP;varying vec3 vn;varying vec3 vc;varying float vd;varying float vy;void main(){vec4 w=M*vec4(p,1.);vn=(M*vec4(n,0.)).xyz;vc=c;vy=p.y;vec4 q=VP*w;vd=q.w;gl_Position=q;}',
    // Soleil couchant chaud (S) + contre-jour rouge (B) + ciel + brume lointaine + teinte chaude du dessous
    'precision mediump float;varying vec3 vn;varying vec3 vc;varying float vd;varying float vy;void main(){vec3 N=normalize(vn);vec3 S=normalize(vec3(.78,.5,.38));vec3 B=normalize(vec3(-.65,.2,-.7));float d=max(dot(N,S),0.);float b=pow(max(dot(N,B),0.),1.4);float sky=.5+.5*N.y;vec3 col=vc*(vec3(.16,.1,.12)*sky+vec3(.10,.07,.09)+vec3(1.2,.9,.62)*d)+vec3(.7,.2,.22)*b*.4;col=mix(col,vec3(.11,.05,.06),smoothstep(11.,17.,vd)*.55);col=mix(col,vec3(.35,.14,.12),smoothstep(-.2,-2.6,vy)*.25);gl_FragColor=vec4(col,1.);}');
  const pTrail = prog(
    'attribute vec3 p;attribute float u;attribute float sd;uniform mat4 M;uniform mat4 VP;varying float vu;varying float vs;void main(){vu=u;vs=sd;gl_Position=VP*(M*vec4(p,1.));}',
    // glow=1 : halo large additif. Sinon ruban : or plein jusqu'au rang actuel (ucur), tirets clairs qui montent ensuite
    'precision mediump float;varying float vu;varying float vs;uniform float t;uniform float ucur;uniform float glow;void main(){float e=1.-abs(vs);if(glow>.5){gl_FragColor=vec4(1.,.66,.28,e*e*.42);return;}float done=step(vu,ucur);float dash=step(.42,fract(vu*48.-t*.7));vec3 col=mix(vec3(.98,.9,.76),vec3(1.,.8,.36),done);float a=done>.5?1.:(.3+.6*dash);a*=smoothstep(0.,.45,e);gl_FragColor=vec4(col,a);}');
  const pMark = prog(
    'attribute vec3 p;attribute vec3 c;attribute float id;uniform mat4 M;uniform mat4 VP;uniform float dpr;uniform float t;uniform float hov;uniform float cur;uniform float vis;varying vec3 vc;void main(){vc=c;gl_Position=VP*(M*vec4(p,1.));float s=id<cur-.5?16.:(abs(id-cur)<.5?26.:15.);if(abs(id-hov)<.5||abs(id-vis)<.5)s*=1.55;if(abs(id-cur)<.5)s*=1.+.16*sin(t*3.);gl_PointSize=s*dpr;}',
    'precision mediump float;varying vec3 vc;void main(){vec2 d=gl_PointCoord-.5;float r=length(d);if(r>.5)discard;float ring=smoothstep(.5,.43,r)*smoothstep(.3,.37,r);float core=smoothstep(.29,.08,r);vec3 col=mix(vec3(.12,.05,.06),vc,core)+vec3(1.,.88,.55)*ring;gl_FragColor=vec4(col,max(max(core,ring),.55));}');
  const pMote = prog(
    'attribute vec3 p;attribute float s;uniform mat4 M;uniform mat4 VP;uniform float t;uniform float dpr;varying float a;void main(){float h=mod(p.y+t*s,5.);vec3 q=vec3(p.x+sin(t*.6+p.z*3.)*.2,-1.+h,p.z);gl_Position=VP*(M*vec4(q,1.));a=sin(h/5.*3.1416);gl_PointSize=(1.5+s*4.)*dpr;}',
    'precision mediump float;varying float a;void main(){vec2 d=gl_PointCoord-.5;float r=length(d);if(r>.5)discard;gl_FragColor=vec4(1.,.72,.35,(1.-r*2.)*a*.8);}');

  // ---------- Relief procédural (déterministe : même montagne à chaque chargement) ----------
  const hash = (i, j) => { const x = Math.sin(i * 127.1 + j * 311.7) * 43758.5453; return x - Math.floor(x); };
  const vn = (x, y) => { const i = Math.floor(x), j = Math.floor(y), fx = x - i, fy = y - j, u = fx * fx * (3 - 2 * fx), v = fy * fy * (3 - 2 * fy); const a = hash(i, j), b = hash(i + 1, j), c = hash(i, j + 1), d = hash(i + 1, j + 1); return a + (b - a) * u + (c - a) * v + (a - b - c + d) * u * v; };
  const fbm = (x, y) => { let s = 0, a = 0.5, f = 1; for (let k = 0; k < 5; k++) { s += a * vn(x * f, y * f); f *= 2.03; a *= 0.5; } return s; };
  const ridge = (x, y) => { let s = 0, a = 0.5, f = 1; for (let k = 0; k < 5; k++) { let n = 1 - Math.abs(vn(x * f, y * f) * 2 - 1); n *= n; s += a * n; f *= 2.1; a *= 0.5; } return s; };
  const sm = (a, b, t) => { let k = (t - a) / (b - a); k = k < 0 ? 0 : (k > 1 ? 1 : k); return k * k * (3 - 2 * k); };
  const mix = (a, b, k) => [a[0] + (b[0] - a[0]) * k, a[1] + (b[1] - a[1]) * k, a[2] + (b[2] - a[2]) * k];
  const S = 3.3, HS = 2.6;                       // échelle horizontale / verticale
  const edge = (x, z) => Math.hypot(x, z) + (fbm(x * 3 + 7, z * 3 + 3) - 0.5) * 0.18;   // côte irrégulière de l'île
  const g = (x, z, cx, cz, s, a) => a * Math.exp(-((x - cx) ** 2 + (z - cz) ** 2) / s);
  const hTop = (x, z) => {                       // pic principal + 4 sommets secondaires + arêtes
    const r = edge(x, z), m = sm(1.0, 0.7, r);
    const base = g(x, z, 0, -0.02, 0.15, 1.0) + g(x, z, 0.36, -0.24, 0.045, 0.42) + g(x, z, -0.4, -0.1, 0.055, 0.36) + g(x, z, 0.14, 0.3, 0.035, 0.2) + g(x, z, -0.22, 0.34, 0.045, 0.18);
    const rd = ridge(x * 2.7 + 1.3, z * 2.7 + 0.7);
    return m * (0.06 + base * 0.95 + rd * 0.24 * (0.3 + base)) * HS;
  };
  const hBot = (x, z) => { const r = edge(x, z); if (r >= 1) return 0; const k = Math.pow(1 - Math.min(1, r * r), 0.55); return -k * (1.7 + 1.5 * fbm(x * 2.4 + 5, z * 2.4 + 9)); };

  // Grille : 150 sur mobile c'est lourd, prévoir 90 si écran étroit (option à exposer)
  const NG = opts.gridSize || 150, step = 2 / NG, E = 0.004;
  const P = [], NR = [], C = [], I = [], inside = [];
  const low = [0.16, 0.18, 0.11], earth = [0.34, 0.27, 0.21], rockD = [0.27, 0.22, 0.21], rockL = [0.47, 0.41, 0.38], snow = [0.94, 0.92, 0.89];
  for (let j = 0; j <= NG; j++) for (let i = 0; i <= NG; i++) inside.push(edge(-1 + i * step, -1 + j * step) < 1.0);
  const build = (top, off) => {
    for (let j = 0; j <= NG; j++) for (let i = 0; i <= NG; i++) {
      const x = -1 + i * step, z = -1 + j * step, f = top ? hTop : hBot, y = f(x, z);
      const dx = (f(x + E, z) - f(x - E, z)) / (2 * E * S), dz = (f(x, z + E) - f(x, z - E)) / (2 * E * S);
      let n = top ? [-dx, 1, -dz] : [dx, -1, dz]; const l = Math.hypot(n[0], n[1], n[2]); n = n.map((q) => q / l);
      P.push(x * S, y, z * S); NR.push(n[0], n[1], n[2]);
      const nz = fbm(x * 9 + 2, z * 9 + 4); let col;
      if (top) {                                   // herbe/terre en bas, roche sur les pentes, neige en altitude sauf parois raides
        const slope = 1 - n[1];
        col = mix(mix(low, earth, sm(0.3, 1.5, y)), mix(rockD, rockL, nz), sm(0.2, 0.48, slope));
        col = mix(col, snow, sm(1.75, 2.35, y + (nz - 0.5) * 0.7) * (1 - sm(0.5, 0.75, slope)));
      } else {                                     // dessous rocheux de l'île
        col = mix(mix([0.24, 0.16, 0.13], [0.11, 0.07, 0.07], sm(-0.2, -2.4, y)), [0.32, 0.22, 0.17], (nz - 0.4) * 0.6);
      }
      C.push(col[0], col[1], col[2]);
    }
    for (let j = 0; j < NG; j++) for (let i = 0; i < NG; i++) {
      const a = j * (NG + 1) + i, b = a + 1, c = a + NG + 1, d = c + 1;
      if (!(inside[a] && inside[b] && inside[c] && inside[d])) continue;
      if (top) I.push(off + a, off + c, off + b, off + b, off + c, off + d); else I.push(off + a, off + b, off + c, off + b, off + d, off + c);
    }
  };
  build(true, 0); build(false, (NG + 1) * (NG + 1));
  const ext = gl.getExtension('OES_element_index_uint');
  const IA = ext ? new Uint32Array(I) : new Uint16Array(I), itype = ext ? gl.UNSIGNED_INT : gl.UNSIGNED_SHORT;

  // ---------- Sentier en lacets + 8 jalons (un par rang d'ancienneté) ----------
  const cur = o.currentRank, mt = (k) => 0.04 + k / 7 * 0.92, ucur = cur >= 0 ? mt(cur) : -1;
  const pathXZ = (t) => { const r = 0.84 * (1 - t) + 0.03, ph = 0.1 + Math.sin(t * Math.PI * 3.2) * 0.72; return [r * Math.sin(ph), r * Math.cos(ph)]; };
  const ribbon = (w) => {
    const RP = [], RU = [], RS = [], NS = 260;
    for (let k = 0; k <= NS; k++) {
      const t = k / NS, a = pathXZ(Math.max(0, t - 0.002)), b = pathXZ(Math.min(1, t + 0.002)), m = pathXZ(t);
      let tx = b[0] - a[0], tz = b[1] - a[1]; const tl = Math.hypot(tx, tz) || 1; tx /= tl; tz /= tl;
      const sx = -tz, sz = tx, wn = w / S;
      [-1, 1].forEach((sd) => { const x = m[0] + sx * wn * sd, z = m[1] + sz * wn * sd; RP.push(x * S, hTop(x, z) + 0.05, z * S); RU.push(t); RS.push(sd); });
    }
    return { p: RP, u: RU, s: RS, n: RP.length / 3 };
  };
  const rib = ribbon(0.075), glw = ribbon(0.24);
  const mk = [], MP = [], MC = [], MI = [];
  for (let k = 0; k < 8; k++) {
    const q = pathXZ(mt(k)), v = [q[0] * S, hTop(q[0], q[1]) + 0.16, q[1] * S]; mk.push(v); MP.push(...v);
    const c = k < cur ? [0.9, 0.68, 0.28] : (k === cur ? [1, 0.84, 0.44] : [0.82, 0.76, 0.7]); MC.push(...c); MI.push(k);
  }
  const EP = [], ES = [];
  for (let i = 0; i < 60; i++) { const a = hash(i, 3) * 6.28, r = 1.2 + hash(i, 7) * 2.6; EP.push(r * Math.cos(a), hash(i, 11) * 5, r * Math.sin(a)); ES.push(0.12 + hash(i, 13) * 0.3); }

  // ---------- Buffers ----------
  const mkBuf = (arr) => { const b = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, b); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(arr), gl.STATIC_DRAW); created.buffers.push(b); return b; };
  const tb = { p: mkBuf(P), n: mkBuf(NR), c: mkBuf(C) };
  const ib = gl.createBuffer(); created.buffers.push(ib); gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, ib); gl.bufferData(gl.ELEMENT_ARRAY_BUFFER, IA, gl.STATIC_DRAW);
  const rb = { p: mkBuf(rib.p), u: mkBuf(rib.u), s: mkBuf(rib.s) }, gb = { p: mkBuf(glw.p), u: mkBuf(glw.u), s: mkBuf(glw.s) };
  const mb = { p: mkBuf(MP), c: mkBuf(MC), i: mkBuf(MI) }, eb = { p: mkBuf(EP), s: mkBuf(ES) };
  const attr = (pr, name, buf, size) => { const loc = gl.getAttribLocation(pr, name); if (loc < 0) return -1; gl.bindBuffer(gl.ARRAY_BUFFER, buf); gl.enableVertexAttribArray(loc); gl.vertexAttribPointer(loc, size, gl.FLOAT, false, 0, 0); return loc; };
  const off = (locs) => locs.forEach((l) => { if (l >= 0) gl.disableVertexAttribArray(l); });
  const U = (pr, n) => gl.getUniformLocation(pr, n);
  const mat = (pr, M, VP) => { gl.uniformMatrix4fv(U(pr, 'M'), false, new Float32Array(M)); gl.uniformMatrix4fv(U(pr, 'VP'), false, new Float32Array(VP)); };

  // ---------- Matrices (colonne majeure) ----------
  const mul = (a, b) => { const r = new Array(16).fill(0); for (let c = 0; c < 4; c++) for (let rr = 0; rr < 4; rr++) for (let k = 0; k < 4; k++) r[c * 4 + rr] += a[k * 4 + rr] * b[c * 4 + k]; return r; };
  const persp = (f, a, nn, ff) => { const t = 1 / Math.tan(f / 2); return [t / a, 0, 0, 0, 0, t, 0, 0, 0, 0, (ff + nn) / (nn - ff), -1, 0, 0, 2 * ff * nn / (nn - ff), 0]; };
  const rotY = (a) => { const c = Math.cos(a), s = Math.sin(a); return [c, 0, -s, 0, 0, 1, 0, 0, s, 0, c, 0, 0, 0, 0, 1]; };
  const rotX = (a) => { const c = Math.cos(a), s = Math.sin(a); return [1, 0, 0, 0, 0, c, s, 0, 0, -s, c, 0, 0, 0, 0, 1]; };
  const tr = (x, y, z) => [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, x, y, z, 1];
  const xf = (Mx, q) => [Mx[0] * q[0] + Mx[4] * q[1] + Mx[8] * q[2] + Mx[12], Mx[1] * q[0] + Mx[5] * q[1] + Mx[9] * q[2] + Mx[13], Mx[2] * q[0] + Mx[6] * q[1] + Mx[10] * q[2] + Mx[14]];
  const proj = (MVP, q, w, h) => { const v = [0, 0, 0, 0]; for (let r = 0; r < 4; r++) v[r] = MVP[r] * q[0] + MVP[4 + r] * q[1] + MVP[8 + r] * q[2] + MVP[12 + r]; return [(v[0] / v[3] * 0.5 + 0.5) * w, (1 - (v[1] / v[3] * 0.5 + 0.5)) * h]; };

  // ---------- Boucle ----------
  let last = performance.now(), clock = 0, cy = 0, cp = 0, yaw = -0.25, dist = 12, pitch = 0.3, F = [0, 0.5, 0], ready = false;
  const frame = (now) => {
    if (dead) return;
    const dt = Math.min(0.05, (now - last) / 1000); last = now;
    if (!paused && !o.reducedMotion && visit < 0) clock += dt; else if (!o.reducedMotion) clock += dt * 0.25;
    const dpr = Math.min(2, window.devicePixelRatio || 1), w = canvas.clientWidth, h = canvas.clientHeight;
    if (canvas.width !== Math.round(w * dpr) || canvas.height !== Math.round(h * dpr)) { canvas.width = Math.round(w * dpr); canvas.height = Math.round(h * dpr); }
    gl.viewport(0, 0, canvas.width, canvas.height); gl.clearColor(0, 0, 0, 0); gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
    cy += (pointer[0] * 0.7 - cy) * 0.05; cp += (pointer[1] * 0.18 - cp) * 0.05;
    const k = o.reducedMotion ? 1 : 0.06;
    const yawT = visit >= 0 ? -Math.atan2(mk[visit][0], mk[visit][2]) + cy * 0.25 : -0.25 + Math.sin(clock * 0.13) * 0.3 + cy;
    yaw += (yawT - yaw) * k; dist += ((visit >= 0 ? 5.2 : 12) - dist) * k; pitch += ((visit >= 0 ? 0.44 : 0.3 + cp) - pitch) * k;
    const bob = visit >= 0 ? 0 : Math.sin(clock * 0.8) * 0.12;
    const M = mul(tr(0, bob, 0), rotY(yaw));
    const FT = visit >= 0 ? xf(M, [mk[visit][0], mk[visit][1] + 0.35, mk[visit][2]]) : [0, 0.5, 0];
    for (let i = 0; i < 3; i++) F[i] += (FT[i] - F[i]) * k;
    const V = mul(mul(tr(0, 0, -dist), rotX(pitch)), tr(-F[0], -F[1], -F[2]));
    const VP = mul(persp(0.62, w / Math.max(h, 1), 0.1, 100), V), MVP = mul(VP, M);

    gl.enable(gl.DEPTH_TEST); gl.depthMask(true); gl.disable(gl.BLEND);
    gl.useProgram(pTerrain); mat(pTerrain, M, VP);
    const l1 = [attr(pTerrain, 'p', tb.p, 3), attr(pTerrain, 'n', tb.n, 3), attr(pTerrain, 'c', tb.c, 3)];
    gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, ib); gl.drawElements(gl.TRIANGLES, IA.length, itype, 0); off(l1);

    gl.enable(gl.BLEND); gl.depthMask(false); gl.enable(gl.POLYGON_OFFSET_FILL); gl.polygonOffset(-2, -2);
    gl.useProgram(pTrail); mat(pTrail, M, VP); gl.uniform1f(U(pTrail, 't'), clock); gl.uniform1f(U(pTrail, 'ucur'), ucur);
    gl.blendFunc(gl.SRC_ALPHA, gl.ONE); gl.uniform1f(U(pTrail, 'glow'), 1);
    let l2 = [attr(pTrail, 'p', gb.p, 3), attr(pTrail, 'u', gb.u, 1), attr(pTrail, 'sd', gb.s, 1)]; gl.drawArrays(gl.TRIANGLE_STRIP, 0, glw.n); off(l2);
    gl.blendFunc(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA); gl.uniform1f(U(pTrail, 'glow'), 0);
    l2 = [attr(pTrail, 'p', rb.p, 3), attr(pTrail, 'u', rb.u, 1), attr(pTrail, 'sd', rb.s, 1)]; gl.drawArrays(gl.TRIANGLE_STRIP, 0, rib.n); off(l2);
    gl.disable(gl.POLYGON_OFFSET_FILL);

    gl.useProgram(pMark); mat(pMark, M, VP);
    gl.uniform1f(U(pMark, 'dpr'), dpr); gl.uniform1f(U(pMark, 't'), clock); gl.uniform1f(U(pMark, 'hov'), hov); gl.uniform1f(U(pMark, 'cur'), cur); gl.uniform1f(U(pMark, 'vis'), visit);
    const l3 = [attr(pMark, 'p', mb.p, 3), attr(pMark, 'c', mb.c, 3), attr(pMark, 'id', mb.i, 1)]; gl.disable(gl.DEPTH_TEST); gl.drawArrays(gl.POINTS, 0, 8); off(l3);

    gl.blendFunc(gl.SRC_ALPHA, gl.ONE);
    gl.useProgram(pMote); mat(pMote, M, VP); gl.uniform1f(U(pMote, 't'), clock); gl.uniform1f(U(pMote, 'dpr'), dpr);
    const l4 = [attr(pMote, 'p', eb.p, 3), attr(pMote, 's', eb.s, 1)]; gl.drawArrays(gl.POINTS, 0, EP.length / 3); off(l4);
    gl.depthMask(true);

    markers2d = mk.map((q) => proj(MVP, q, w, h));
    o.onFrame && o.onFrame(markers2d);
    if (!ready) { ready = true; o.onReady && o.onReady(); }
    raf = requestAnimationFrame(frame);
  };

  const onLost = (e) => { e.preventDefault(); cancelAnimationFrame(raf); o.onError && o.onError('context-lost'); };
  canvas.addEventListener('webglcontextlost', onLost);
  raf = requestAnimationFrame(frame);

  return {
    setPointer(nx, ny) { pointer = [nx, ny]; },
    setHover(i) { hov = i; },
    setVisit(i) { visit = i; },
    setPaused(b) { paused = !!b; },
    pickMarker(x, y, radius = 22) { let best = -1, bd = radius; markers2d.forEach((p, i) => { const d = Math.hypot(p[0] - x, p[1] - y); if (d < bd) { bd = d; best = i; } }); return best; },
    destroy() {
      dead = true; cancelAnimationFrame(raf); canvas.removeEventListener('webglcontextlost', onLost);
      created.buffers.forEach((b) => gl.deleteBuffer(b)); created.programs.forEach((p) => gl.deleteProgram(p)); created.shaders.forEach((s) => gl.deleteShader(s));
    },
  };
}
