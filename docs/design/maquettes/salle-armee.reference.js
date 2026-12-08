/**
 * Salle de l'armée d'Erebor (page Registre / Membres) : EXTRAIT DE RÉFÉRENCE de la maquette validée
 * (docs/design/maquettes/registre-gestion.maquette.html). Ce n'est PAS un module autonome :
 * c'est la classe de la maquette (format d'outil de maquettage), coupée avant la logique
 * des formulaires. À lire pour porter fidèlement le rendu en Three.js, comme pour la montagne
 * (voir frontend/src/three/mountainScene.js, qui portait montagne3d.reference.js).
 *
 * Repères :
 * - meta()        : rangs, couleurs de palier (rcol), ordre des 19 classes = ordre des cases de l'atlas,
 *                   pseudos fictifs de la table ronde et des enrôleurs (à remplacer par les vraies données).
 * - genMembers()  : 152 membres FICTIFS (données de maquette, à remplacer par GET /characters/).
 * - init()        : contexte WebGL 1, shaders (lit/flat, braises, rais de lumière, logos, personnages),
 *                   boucle d'animation, projection des étiquettes HTML (bannières, table ronde, enrôleurs,
 *                   bulle de survol) via refs, survol/clic (pick à l'écran), caméra (objet cam).
 * - helpers()     : géométrie à facettes (tri, box, lathe, sheet), bruit (fbm), banner(), soldier().
 * - buildScene(H) : la salle (sol, tapis, estrade, porte, murs de roche, voûte, stalactites, piliers,
 *                   braseros, rais), les 8 bataillons (un par palier), les étendards, la table ronde,
 *                   le registre des enrôleurs, l'emblème (porte + sol) et les icônes de rang sur les étendards.
 *
 * ⚠️ Leçon apprise : un uniform déclaré à la fois dans le vertex et le fragment shader avec des
 * précisions par défaut différentes empêche le programme de se lier en WebGL. D'où `t` (vertex)
 * et `tf` (fragment). Avec RawShaderMaterial, garder des noms distincts ou fixer la précision.
 * ⚠️ Le scintillement des personnages vient du tri de profondeur des billboards : en Three.js,
 * trier par profondeur caméra avec un départage stable (index), ou utiliser alphaTest + depthWrite.
 */
class Component extends DCLogic {
  constructor(p) {
    super(p);
    this.members = this.genMembers();
    this.archived = this.genArchived();
    this.state = { ok: true, spin: true, ready: false, hov: -1, hovB: -1, sel: -1, sheetTop: 140, rank: -1, cls: '', rec: '', q: '', fMules: false, fWarn: false, fGhost: false, sort: 'old', mode: 'cards', tab: 'active', more: 24, staff: true, showAnk: false, mine: {}, role: 'table', reg: null, muleF: null, ed: null, muleMenu: -1, confirm: null, toast: '', toastTop: 120, ghostOpen: false, ghostReason: '', warnOpen: false, warnAdd: false, warnNew: '', chronOpen: false, tools: false, rev: 0 };
    this.tx = 0; this.ty = 0; this.cv = null; this.tip = null; this.banWrap = null; this.tries = 0; this.apos = []; this.bpos = []; this.lpos = [];
    this.setCanvas = (el) => { if (el) this.cv = el; };
    this.setTip = (el) => { if (el) this.tip = el; };
    this.setBanWrap = (el) => { if (el) this.banWrap = el; };
    this.setPoiWrap = (el) => { if (el) this.poiWrap = el; };
  }
  componentDidMount() { try { this.reduce = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches); } catch (e) { this.reduce = false; } this.init(); }
  componentWillUnmount() { if (this.raf) cancelAnimationFrame(this.raf); if (this.retry) clearTimeout(this.retry); }

  meta() {
    return {
      ranks: ['Néophyte', 'Explorateur', 'Sentinelle', 'Gardien', 'Vétéran', 'Seigneur', 'Héro', 'Légende'],
      plural: ['Néophytes', 'Explorateurs', 'Sentinelles', 'Gardiens', 'Vétérans', 'Seigneurs', 'Héros', 'Légendes'],
      rdays: [1, 14, 61, 122, 365, 547, 730, 884],
      rcol: [[0.45, 0.58, 0.36], [0.33, 0.55, 0.6], [0.42, 0.44, 0.66], [0.83, 0.62, 0.24], [0.66, 0.2, 0.22], [0.55, 0.3, 0.58], [0.85, 0.42, 0.18], [0.94, 0.86, 0.62]],
      classes: [['iop', 'Iop', [0.74, 0.22, 0.18]], ['cra', 'Crâ', [0.36, 0.58, 0.3]], ['eniripsa', 'Eniripsa', [0.88, 0.55, 0.62]], ['sram', 'Sram', [0.34, 0.3, 0.44]], ['xelor', 'Xélor', [0.3, 0.42, 0.78]], ['ecaflip', 'Ecaflip', [0.88, 0.68, 0.3]], ['enutrof', 'Enutrof', [0.6, 0.45, 0.26]], ['sadida', 'Sadida', [0.3, 0.52, 0.24]], ['osamodas', 'Osamodas', [0.58, 0.72, 0.84]], ['feca', 'Féca', [0.84, 0.78, 0.5]], ['sacrieur', 'Sacrieur', [0.56, 0.1, 0.13]], ['pandawa', 'Pandawa', [0.9, 0.9, 0.85]], ['roublard', 'Roublard', [0.26, 0.26, 0.28]], ['zobal', 'Zobal', [0.54, 0.4, 0.7]], ['steamer', 'Steamer', [0.25, 0.58, 0.58]], ['eliotrope', 'Éliotrope', [0.4, 0.78, 0.72]], ['huppermage', 'Huppermage', [0.72, 0.36, 0.84]], ['ouginak', 'Ouginak', [0.5, 0.36, 0.3]], ['forgelance', 'Forgelance', [0.68, 0.68, 0.74]]],
      mages: { eniripsa: 1, xelor: 1, sadida: 1, osamodas: 1, feca: 1, huppermage: 1, eliotrope: 1, enutrof: 1 },
      recruiters: ['Kaelith', 'Mirelune', 'Tisonne', 'Corbalt', 'Siisko', 'Ysolde'],
      table: ['Siisko', 'Vorgan', 'Oxalis', 'Pépin-Doré', 'Aldémire', 'Ysolde'],
      enrol: ['Kaelith', 'Mirelune', 'Tisonne', 'Corbalt'],
      leads: { 'Siisko': 'Main du roi', 'Vorgan': 'Vieux roi', 'Oxalis': 'Conseillère', 'Pépin-Doré': 'Troubadour', 'Aldémire': 'Conseiller', 'Ysolde': 'Secrétaire', 'Kaelith': 'Enrôleuse', 'Mirelune': 'Enrôleuse', 'Tisonne': 'Enrôleur', 'Corbalt': 'Enrôleur' },
    };
  }
  genMembers() {
    const K = this.meta();
    let sd = 1337;
    const rnd = () => { sd = (sd + 0x6D2B79F5) | 0; let t = Math.imul(sd ^ (sd >>> 15), 1 | sd); t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t; return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };
    const pick = (a) => a[Math.floor(rnd() * a.length)];
    const A = ['Bru', 'Gri', 'Kae', 'Vor', 'Ys', 'Thar', 'Om', 'Lu', 'Fen', 'Sab', 'Cor', 'Pax', 'Tis', 'Mû', 'Ald', 'Ves', 'Ox', 'Né', 'Ar', 'Sel', 'Quen', 'Dra', 'Ili', 'Zé', 'Mor', 'Fal', 'Hel', 'Ro', 'Bel', 'Cal', 'Er', 'Jor', 'Lys', 'Nar', 'Pel', 'Ser', 'Tal', 'Ul', 'Var', 'Wyn'];
    const B = ['mefer', 'melle', 'lith', 'gan', 'olde', 'nar', 'belle', 'nesang', 'saille', 'dival', 'rouge', 'balt', 'sonne', 'rine', 'père', 'alis', 'sier', 'ulon', 'wen', 'ka', 'ros', 'ane', 'thas', 'brume', 'cendre', 'fer', 'lune', 'pic', 'roc', 'val', 'zan', 'dor', 'mir', 'nox', 'tor', 'vyn', 'grim'];
    const fixed = [['Brumefer', 'Grumelle', 'Paxou'], ['Tisonne', 'Grisaille', 'Mûrine'], ['Sablerouge', 'Fendival', 'Orme'], ['Siisko', 'Kaelith', 'Vespère'], ['Lunesang', 'Mirelune', 'Corbalt'], ['Pépin-Doré', 'Ysolde', 'Brasier'], ['Oxalis', 'Tharn', 'Ombelle'], ['Vorgan', 'Aldémire', 'Ombreval']];
    const used = {}; fixed.forEach((r) => r.forEach((n) => { used[n] = 1; }));
    const gen = () => { for (;;) { const n = pick(A) + pick(B); if (!used[n]) { used[n] = 1; return n; } } };
    const cnt = [3, 11, 18, 24, 37, 21, 16, 22];
    const notes = ['Très présent en donjon, a parrainé deux nouveaux ce mois-ci.', 'Absent depuis trois semaines, prévenu (examens).', 'Toujours partant pour les sorties Kolizéum.', 'A demandé à rejoindre l\'équipe d\'animation.', 'Bon contact avec les nouveaux, à garder en tête pour enrôleur.', 'Retour après une pause de deux mois.'];
    const out = [];
    let id = 0;
    for (let k = 0; k < 8; k++) {
      for (let i = 0; i < cnt[k]; i++) {
        const pseudo = i < 3 ? fixed[k][i] : gen();
        const lo = K.rdays[k], hi = k < 7 ? K.rdays[k + 1] : 1500;
        let days = Math.floor(lo + rnd() * (hi - lo));
        let cls = pick(K.classes)[0];
        if (pseudo === 'Siisko') { days = 322; cls = 'pandawa'; }
        const nm = rnd() < 0.55 ? Math.floor(rnd() * 3) + 1 : 0;
        const mules = [];
        for (let j = 0; j < nm; j++) mules.push({ pseudo: gen(), cls: pick(K.classes)[0] });
        const warn = rnd() < 0.12 ? (rnd() < 0.7 ? 1 : 2) : 0;
        const ghost = (k > 1 && rnd() < 0.08) ? Math.floor(rnd() * 3) + 1 : 0;
        const rec = pseudo === 'Vorgan' ? 'Fondateur' : pick(K.recruiters.filter((r) => r !== pseudo));
        out.push({ id: id++, pseudo, cls, rank: k, days, rec, mules, warn, ghost, lead: K.leads[pseudo] || '', note: rnd() < 0.3 ? pick(notes) : '', ank: pseudo.toLowerCase().replace(/[^a-zà-ÿ]/g, '') + '#' + (1000 + Math.floor(rnd() * 8999)) });
      }
    }
    return out;
  }
  genArchived() {
    const n = [['Gravelune', 'iop', 'Départ (pause du jeu)', 'il y a 2 mois'], ['Sombrefeu', 'sram', 'Inactif plus de 3 mois', 'il y a 4 mois'], ['Myrtale', 'eniripsa', 'Changement de serveur', 'il y a 5 mois'], ['Corvane', 'cra', 'Départ', 'il y a 7 mois'], ['Ébène', 'xelor', 'Inactif plus de 3 mois', 'il y a 8 mois'], ['Halvar', 'sacrieur', 'Départ', 'il y a 1 an']];
    return n.map((a, i) => ({ id: 900 + i, pseudo: a[0], cls: a[1], why: a[2], when: a[3] }));
  }
  dur(d) {
    if (d < 31) return d + (d > 1 ? ' jours' : ' jour');
    if (d < 365) { const m = Math.floor(d / 30.4), half = (d / 30.4 - m) >= 0.5; return m + ' mois' + (half ? ' et demi' : ''); }
    const y = Math.floor(d / 365), m = Math.floor((d - y * 365) / 30.4);
    return y + (y > 1 ? ' ans' : ' an') + (m > 0 ? ' et ' + m + ' mois' : '');
  }
  dateOf(d) {
    const t = new Date(Date.UTC(2026, 11, 8) - d * 86400000);
    const mo = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return t.getUTCDate() + ' ' + mo[t.getUTCMonth()] + ' ' + t.getUTCFullYear();
  }
  match(m) {
    const s = this.state;
    if (m.archived) return false;
    if (s.rank >= 0 && m.rank !== s.rank) return false;
    if (s.cls && m.cls !== s.cls) return false;
    if (s.rec && m.rec !== s.rec) return false;
    if (s.q && m.pseudo.toLowerCase().indexOf(s.q.toLowerCase()) < 0 && !m.mules.some((x) => x.pseudo.toLowerCase().indexOf(s.q.toLowerCase()) >= 0)) return false;
    if (s.fMules && !m.mules.length) return false;
    if (s.staff && s.fWarn && !m.warn) return false;
    if (s.staff && s.fGhost && !(m.ghost + (s.mine[m.id] ? 1 : 0))) return false;
    return true;
  }
  fkey() { const s = this.state; return [s.rank, s.cls, s.rec, s.q, s.fMules, s.fWarn, s.fGhost, s.staff, s.rev].join('|'); }

  figs() {
    return {cra:'/_blob/82e56e544d69693eaefcb88511d40d35',ecaflip:'/_blob/bdf0e61db6805fc4d6613cf9ed14e302',eliotrope:'/_blob/f3f37dd300dd31794eb5d6622bf09ce5',eniripsa:'/_blob/235ab7c6e59eb5cee264c311c2a5bca7',enutrof:'/_blob/fe330b79d078a0836b955995cecf5db6',feca:'/_blob/771d9e61d413dd54129230591f51b784',forgelance:'/_blob/d55577d72186a833ba0c5b6e04a0ab56',huppermage:'/_blob/0d7b3e6462f622449a9d810905e28525',iop:'/_blob/1730bd1eb65001bfb4b4e1d5401681ff',osamodas:'/_blob/7b47c948a0ff74940fd233e90818f583',ouginak:'/_blob/4dcffc942fceb203379c41e32a754c5e',pandawa:'/_blob/8644ff392c22f5550e1b1ca9af15ce7b',roublard:'/_blob/39e9e4e74334a3f9978cfe46abd4be07',sacrieur:'/_blob/6f3063d021d6402cf9c33814108997d2',sadida:'/_blob/7953639642323029e493bfcf4a290049',sram:'/_blob/f9fd9cdc1609d786198b3aef8b8ef661',steamer:'/_blob/407c3711321fe139f79fcd80a224feac',xelor:'/_blob/7db25c713aeb207615e117838f418b5f',zobal:'/_blob/3d5b22941774359e7804789e40cf908e'};
  }
  imgs() {
    return {ranks:'/_blob/6e7c3eeb905782cf5f99817c93728bcc',logo:'/_blob/5ff1803ce9e2f59b3e247a7f67d575da',atlas:'/_blob/0c2eb64db229dab57449cc3ddc370a11',cra:'/_blob/a2ae2dd7305440e61ce7e9eb85cf5656',ecaflip:'/_blob/8493b253a15e4c24ded3ec0fd1f95af9',eliotrope:'/_blob/b57e8770c1eb9a9b4ac0e36f11118acc',eniripsa:'/_blob/c483a3b8aaf65b3c29fc61ec7bf73d25',enutrof:'/_blob/79e8f2b9308c619bdc472df300afaf4d',feca:'/_blob/0fd56854b0e2e86769493bb6eaf6b114',forgelance:'/_blob/5ba498eb623c0e424dcb25782a8247fd',huppermage:'/_blob/0c4710c51e99f30dff3781c86131e924',iop:'/_blob/1009a56737d43c98a32d3bf016cfbde3',osamodas:'/_blob/53cbed00af8664cfe5214fdadce86439',ouginak:'/_blob/5ae35b7524f00ca5d720a810fbd9d152',pandawa:'/_blob/9f68ab56eccc07aadd00cc797d598a5b',roublard:'/_blob/e1407d3b7c45f981721738a365c849c6',sacrieur:'/_blob/a435bf2b6c7a484d49991635fc6180bb',sadida:'/_blob/caa40ae6ec2d9cc931c756a57b9f2866',sram:'/_blob/539de1c9db9982c9e09e0bf7e2fb224d',steamer:'/_blob/d694a8a8376d484c26ab58cd00ba0639',xelor:'/_blob/1d5813a73557e5a597d9eb17f673d723',zobal:'/_blob/0f7b1b3b9353b553b8a14ecc652e2a03'};
  }
  init() {
    const cv = this.cv;
    if (!cv) { if (this.tries++ < 40) this.retry = setTimeout(() => this.init(), 100); return; }
    const gl = cv.getContext('webgl', { antialias: true, alpha: true });
    if (!gl) { this.setState({ ok: false }); return; }
    const sh = (type, s) => { const o = gl.createShader(type); gl.shaderSource(o, s); gl.compileShader(o); return o; };
    const prog = (v, f) => { const p = gl.createProgram(); gl.attachShader(p, sh(gl.VERTEX_SHADER, v)); gl.attachShader(p, sh(gl.FRAGMENT_SHADER, f)); gl.linkProgram(p); return p; };
    const pLit = prog(
      'attribute vec3 p;attribute vec3 n;attribute vec3 c;attribute float s;attribute float w;uniform mat4 M;uniform mat4 VP;uniform float t;uniform float lift;varying vec3 vn;varying vec3 vc;varying float vs;varying float vd;varying vec3 vw;void main(){vec3 q=p;q.x+=sin(t*2.6+p.x*3.+p.y*6.)*w*.05;q.z+=cos(t*2.1+p.y*5.+p.z)*w*.035;if(s>1.5&&s<3.5)q.y+=lift;vec4 wp=M*vec4(q,1.);vw=q;vn=(M*vec4(n,0.)).xyz;vc=c;vs=s;vec4 r=VP*wp;vd=r.w;gl_Position=r;}',
      'precision mediump float;uniform float tf;uniform float fogA;uniform float fogB;uniform vec3 fogC;uniform float sunK;uniform vec3 lp[9];uniform vec3 lc;varying vec3 vn;varying vec3 vc;varying float vs;varying float vd;varying vec3 vw;void main(){vec3 N=normalize(vn);vec3 L=normalize(vec3(.62,.78,.45));vec3 B=normalize(vec3(-.6,.25,-.7));float d=max(dot(N,L),0.);float b=pow(max(dot(N,B),0.),1.4);float sky=.5+.5*N.y;vec3 col=vc*(vec3(.2,.13,.14)*sky+vec3(.1,.07,.08)+vec3(1.15,.9,.66)*d*sunK)+vec3(.7,.22,.24)*b*.35*sunK;for(int i=0;i<9;i++){vec3 Lv=lp[i]-vw;float dd=length(Lv);float a=max(dot(N,Lv/max(dd,.001)),0.)*.75+.25;float fl=.9+.1*sin(tf*9.+float(i)*2.3);col+=vc*lc*a*fl*(2.6/(1.+dd*dd*.07));}if(vs>.5&&vs<1.5){float g=dot(col,vec3(.3,.59,.11));col=mix(col,vec3(g),.7)*.36;}if(vs>1.5&&vs<2.5){col=col*1.3+vec3(.32,.22,.06);}if(vs>2.5){col=col*1.2+vec3(.42,.3,.08)*(.6+.4*sin(tf*4.));}col=mix(col,fogC,smoothstep(fogA,fogB,vd)*.85);gl_FragColor=vec4(col,1.);}');
    const pMote = prog(
      'attribute vec3 p;attribute float s;uniform mat4 M;uniform mat4 VP;uniform float t;uniform float dpr;uniform float hgt;varying float a;void main(){float h=mod(p.y+t*s,hgt);vec3 q=vec3(p.x+sin(t*.7+p.z*3.)*.12,h,p.z);gl_Position=VP*(M*vec4(q,1.));a=sin(h/hgt*3.1416);gl_PointSize=(1.5+s*5.)*dpr;}',
      'precision mediump float;varying float a;void main(){vec2 d=gl_PointCoord-.5;float r=length(d);if(r>.5)discard;gl_FragColor=vec4(1.,.7,.32,(1.-r*2.)*a*.85);}');

    const H = this.helpers();
    const sc = this.buildScene(H);
    const G = H.G;
    const nv = G.P.length / 3;
    const mkBuf = (arr, dyn) => { const b = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, b); gl.bufferData(gl.ARRAY_BUFFER, arr instanceof Float32Array ? arr : new Float32Array(arr), dyn ? gl.DYNAMIC_DRAW : gl.STATIC_DRAW); return b; };
    const ST = new Float32Array(nv);
    const IDS = new Float32Array(G.I);
    const bufs = { p: mkBuf(G.P), n: mkBuf(G.N), c: mkBuf(G.C), w: mkBuf(G.W), s: mkBuf(ST, true) };
    const motes = sc.motes || { p: [], s: [], h: 1 };
    const mb = { p: mkBuf(motes.p.length ? motes.p : [0, 0, 0]), s: mkBuf(motes.s.length ? motes.s : [0]) };
    const attr = (pr, name, buf, size) => { const loc = gl.getAttribLocation(pr, name); if (loc < 0) return -1; gl.bindBuffer(gl.ARRAY_BUFFER, buf); gl.enableVertexAttribArray(loc); gl.vertexAttribPointer(loc, size, gl.FLOAT, false, 0, 0); return loc; };
    const off = (locs) => locs.forEach((l) => { if (l >= 0) gl.disableVertexAttribArray(l); });
    const U = (pr, n) => gl.getUniformLocation(pr, n);
    const mat = (pr, M, VP) => { gl.uniformMatrix4fv(U(pr, 'M'), false, new Float32Array(M)); gl.uniformMatrix4fv(U(pr, 'VP'), false, new Float32Array(VP)); };
    const mul = H.mul, xf = H.xf;
    const persp = (f, a, nn, ff) => { const t = 1 / Math.tan(f / 2); return [t / a, 0, 0, 0, 0, t, 0, 0, 0, 0, (ff + nn) / (nn - ff), -1, 0, 0, 2 * ff * nn / (nn - ff), 0]; };
    const rotY = (a) => { const c = Math.cos(a), s = Math.sin(a); return [c, 0, -s, 0, 0, 1, 0, 0, s, 0, c, 0, 0, 0, 0, 1]; };
    const rotX = (a) => { const c = Math.cos(a), s = Math.sin(a); return [1, 0, 0, 0, 0, c, s, 0, 0, -s, c, 0, 0, 0, 0, 1]; };
    const tr = (x, y, z) => [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, x, y, z, 1];
    const proj = (MVP, q, w, h) => { const v = [0, 0, 0, 0]; for (let r = 0; r < 4; r++) v[r] = MVP[r] * q[0] + MVP[4 + r] * q[1] + MVP[8 + r] * q[2] + MVP[12 + r]; return [(v[0] / v[3] * 0.5 + 0.5) * w, (1 - (v[1] / v[3] * 0.5 + 0.5)) * h, v[3]]; };

    const nm = this.members.length;
    const code = new Float32Array(nm + 16);
    let codeVer = 0, lastKey = '', lastH = -2, lastHB = -2, lastS = -2;
    const refresh = () => {
      const s = this.state, anyF = s.rank >= 0 || s.cls || s.rec || s.q || s.fMules || (s.staff && (s.fWarn || s.fGhost));
      for (let i = 0; i < nm; i++) { const m = this.members[i]; let c = (anyF && !this.match(m)) || m.archived ? 1 : 0; if (s.hov === i) c = 2; if (s.sel === i) c = 3; code[i] = c; }
      for (let k = 0; k < 8; k++) { let c = s.rank >= 0 && s.rank !== k ? 1 : 0; if (s.hovB === k) c = 2; code[nm + k] = c; }
      for (let v = 0; v < nv; v++) { const id = IDS[v]; ST[v] = id >= 0 ? code[id] : 0; }
      gl.bindBuffer(gl.ARRAY_BUFFER, bufs.s); gl.bufferSubData(gl.ARRAY_BUFFER, 0, ST);
      codeVer++;
    };
    const cam = sc.cam;
    let last = performance.now(), clock = 0, cy = 0, cp = 0, yaw = cam.yaw, dist = cam.dist, pitch = cam.pitch;
    const F = cam.target.slice();
    const frame = (now) => {
      const dt = Math.min(0.05, (now - last) / 1000); last = now;
      const s = this.state;
      if (s.spin && !this.reduce) clock += dt; else if (!this.reduce) clock += dt * 0.2;
      const key = this.fkey();
      if (key !== lastKey || s.hov !== lastH || s.hovB !== lastHB || s.sel !== lastS) { lastKey = key; lastH = s.hov; lastHB = s.hovB; lastS = s.sel; refresh(); }
      const dpr = Math.min(2, window.devicePixelRatio || 1), w = cv.clientWidth, h = cv.clientHeight;
      if (cv.width !== Math.round(w * dpr) || cv.height !== Math.round(h * dpr)) { cv.width = Math.round(w * dpr); cv.height = Math.round(h * dpr); }
      gl.viewport(0, 0, cv.width, cv.height); gl.clearColor(cam.fogC ? cam.fogC[0] : 0, cam.fogC ? cam.fogC[1] : 0, cam.fogC ? cam.fogC[2] : 0, cam.fogC ? 1 : 0); gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
      cy += (this.tx - cy) * 0.05; cp += (this.ty - cp) * 0.05;
      const k = this.reduce ? 1 : 0.06;
      const foc = s.sel >= 0 ? sc.anchors[s.sel] : null;
      const yawT = foc && cam.focusYaw ? cam.focusYaw(foc) + cy * 0.15 : cam.yaw + Math.sin(clock * 0.12) * cam.sway + cy * cam.mouse;
      yaw += (yawT - yaw) * k; dist += ((foc ? cam.focusDist : cam.dist) - dist) * k; pitch += ((foc ? cam.focusPitch : cam.pitch + cp * (cam.mousePitch == null ? 0.12 : cam.mousePitch)) - pitch) * k;
      const M = rotY(yaw);
      const FT = foc ? xf(M, [foc[0], foc[1] + (cam.focusUp || 0), foc[2]]) : cam.target;
      for (let i = 0; i < 3; i++) F[i] += (FT[i] - F[i]) * k;
      const V = mul(mul(mul(tr(cam.shiftX || 0, 0, 0), tr(0, 0, -dist)), rotX(pitch)), tr(-F[0], -F[1], -F[2]));
      const PR = persp(cam.fov || 0.62, w / Math.max(h, 1), 0.1, 120);
      const VP = mul(PR, V);
      const MVP = mul(VP, M);
      gl.enable(gl.DEPTH_TEST); gl.depthMask(true); gl.disable(gl.BLEND);
      gl.useProgram(pLit); mat(pLit, M, VP);
      gl.uniform1f(U(pLit, 't'), clock); gl.uniform1f(U(pLit, 'tf'), clock); gl.uniform1f(U(pLit, 'lift'), cam.lift || 0); gl.uniform1f(U(pLit, 'fogA'), cam.fogA); gl.uniform3fv(U(pLit, 'fogC'), new Float32Array(cam.fogC || [0.11, 0.05, 0.06])); gl.uniform1f(U(pLit, 'sunK'), cam.sunK == null ? 1 : cam.sunK); gl.uniform3fv(U(pLit, 'lp'), new Float32Array(cam.lights || new Array(27).fill(999))); gl.uniform3fv(U(pLit, 'lc'), new Float32Array(cam.lightC || [0, 0, 0])); gl.uniform1f(U(pLit, 'fogB'), cam.fogB);
      const l1 = [attr(pLit, 'p', bufs.p, 3), attr(pLit, 'n', bufs.n, 3), attr(pLit, 'c', bufs.c, 3), attr(pLit, 'w', bufs.w, 1), attr(pLit, 's', bufs.s, 1)];
      gl.drawArrays(gl.TRIANGLES, 0, nv); off(l1);
      if (sc.draw) sc.draw(gl, M, VP, clock, dpr, { p00: PR[0], p11: PR[5], code, ver: codeVer, wave: this.reduce ? 0 : 1 });
      if (motes.p.length) {
        gl.enable(gl.BLEND); gl.depthMask(false); gl.blendFunc(gl.SRC_ALPHA, gl.ONE);
        gl.useProgram(pMote); mat(pMote, M, VP); gl.uniform1f(U(pMote, 't'), clock); gl.uniform1f(U(pMote, 'dpr'), dpr); gl.uniform1f(U(pMote, 'hgt'), motes.h);
        const l2 = [attr(pMote, 'p', mb.p, 3), attr(pMote, 's', mb.s, 1)]; gl.drawArrays(gl.POINTS, 0, motes.p.length / 3); off(l2);
        gl.depthMask(true); gl.disable(gl.BLEND);
      }
      const lift = cam.lift || 0;
      this.apos = sc.anchors.map((q, i) => proj(MVP, [q[0], q[1] + (s.hov === i ? lift : 0), q[2]], w, h));
      this.bpos = sc.banners.map((q) => proj(MVP, q, w, h));
      this.lpos = sc.banLab.map((q) => proj(MVP, q, w, h));
      if (this.tip && s.hov >= 0) { const q = this.apos[s.hov]; this.tip.style.transform = 'translate(' + q[0].toFixed(1) + 'px,' + (q[1] - 14).toFixed(1) + 'px)'; }
      if (this.poiWrap && sc.pois) { const kids = this.poiWrap.children; sc.pois.forEach((q, i) => { const pp = proj(MVP, q, w, h); if (kids[i]) kids[i].style.transform = 'translate(' + pp[0].toFixed(1) + 'px,' + pp[1].toFixed(1) + 'px)'; }); }
      if (this.banWrap) { const kids = this.banWrap.children; for (let i = 0; i < kids.length && i < 8; i++) { const q = this.lpos[i]; kids[i].style.transform = 'translate(' + q[0].toFixed(1) + 'px,' + q[1].toFixed(1) + 'px)'; } }
      if (!s.ready) this.setState({ ready: true });
      this.raf = requestAnimationFrame(frame);
    };
    this.raf = requestAnimationFrame(frame);
  }

  helpers() {
    const G = { P: [], N: [], C: [], I: [], W: [] };
    const tri = (a, b, c, col, id, w, ref) => {
      let ux = b[0] - a[0], uy = b[1] - a[1], uz = b[2] - a[2], vx = c[0] - a[0], vy = c[1] - a[1], vz = c[2] - a[2];
      let nx = uy * vz - uz * vy, ny = uz * vx - ux * vz, nz = ux * vy - uy * vx;
      const l = Math.hypot(nx, ny, nz); if (l < 1e-9) return;
      nx /= l; ny /= l; nz /= l;
      if (ref) { const cx = (a[0] + b[0] + c[0]) / 3 - ref[0], cyy = (a[1] + b[1] + c[1]) / 3 - ref[1], cz = (a[2] + b[2] + c[2]) / 3 - ref[2]; if (nx * cx + ny * cyy + nz * cz < 0) { nx = -nx; ny = -ny; nz = -nz; } }
      const ws = Array.isArray(w) ? w : [w || 0, w || 0, w || 0];
      [a, b, c].forEach((v, i) => { G.P.push(v[0], v[1], v[2]); G.N.push(nx, ny, nz); G.C.push(col[0], col[1], col[2]); G.I.push(id); G.W.push(ws[i]); });
    };
    const up = (a, b, c, col, id, w) => {
      const ux = b[0] - a[0], uz = b[2] - a[2], vx = c[0] - a[0], vz = c[2] - a[2];
      const ny = uz * vx - ux * vz;
      if (ny >= 0) tri(a, b, c, col, id, w); else tri(a, c, b, col, id, w);
    };
    const lathe = (prof, seg, col, o, id, ref, ph) => {
      const rf = ref || [o[0], o[1] + (prof[0][1] + prof[prof.length - 1][1]) / 2, o[2]];
      const a0 = ph || 0;
      for (let i = 0; i < prof.length - 1; i++) {
        const r0 = prof[i][0], y0 = prof[i][1], r1 = prof[i + 1][0], y1 = prof[i + 1][1];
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
      const P = (x, y, z) => [c[0] + x * ca - z * sa, c[1] + y, c[2] + x * sa + z * ca];
      const hx = s[0] / 2, hy = s[1] / 2, hz = s[2] / 2;
      const v = [P(-hx, -hy, -hz), P(hx, -hy, -hz), P(hx, hy, -hz), P(-hx, hy, -hz), P(-hx, -hy, hz), P(hx, -hy, hz), P(hx, hy, hz), P(-hx, hy, hz)];
      const f = [[0, 1, 2, 3], [4, 5, 6, 7], [0, 1, 5, 4], [3, 2, 6, 7], [0, 3, 7, 4], [1, 2, 6, 5]];
      f.forEach((q) => { tri(v[q[0]], v[q[1]], v[q[2]], col, id, w, c); tri(v[q[0]], v[q[2]], v[q[3]], col, id, w, c); });
    };
    const mul = (a, b) => { const r = new Array(16).fill(0); for (let c = 0; c < 4; c++) for (let rr = 0; rr < 4; rr++) for (let k = 0; k < 4; k++) r[c * 4 + rr] += a[k * 4 + rr] * b[c * 4 + k]; return r; };
    const xf = (Mx, q) => [Mx[0] * q[0] + Mx[4] * q[1] + Mx[8] * q[2] + Mx[12], Mx[1] * q[0] + Mx[5] * q[1] + Mx[9] * q[2] + Mx[13], Mx[2] * q[0] + Mx[6] * q[1] + Mx[10] * q[2] + Mx[14]];
    const hash = (i, j) => { const x = Math.sin(i * 127.1 + j * 311.7) * 43758.5453; return x - Math.floor(x); };
    const vn = (x, y) => { const i = Math.floor(x), j = Math.floor(y), fx = x - i, fy = y - j, u = fx * fx * (3 - 2 * fx), v = fy * fy * (3 - 2 * fy); const a = hash(i, j), b = hash(i + 1, j), c = hash(i, j + 1), d = hash(i + 1, j + 1); return a + (b - a) * u + (c - a) * v + (a - b - c + d) * u * v; };
    const fbm = (x, y) => { let s = 0, a = 0.5, f = 1; for (let o = 0; o < 5; o++) { s += a * vn(x * f, y * f); f *= 2.03; a *= 0.5; } return s; };
    const sm = (a, b, t) => { let k = (t - a) / (b - a); k = k < 0 ? 0 : (k > 1 ? 1 : k); return k * k * (3 - 2 * k); };
    const mix = (a, b, k) => [a[0] + (b[0] - a[0]) * k, a[1] + (b[1] - a[1]) * k, a[2] + (b[2] - a[2]) * k];
    const K = this.meta();
    const clsCol = {}; K.classes.forEach((c) => { clsCol[c[0]] = c[2]; });
    // Figurine originale : un soldat stylisé, teinté par sa classe (pas un personnage du jeu)
    const soldier = (m, x, y, z, face, sc) => {
      const id = m.id, col = clsCol[m.cls], dark = col.map((v) => v * 0.55), K2 = K;
      const L = (lx, ly, lz) => [x + (lx * Math.cos(face) - lz * Math.sin(face)) * sc, y + ly * sc, z + (lx * Math.sin(face) + lz * Math.cos(face)) * sc];
      const o = [x, y, z];
      const P = (pr) => pr.map((q) => [q[0] * sc, q[1] * sc, q[2]]);
      lathe(P([[0, 0.006], [0.1, 0.006], [0, 0.006]]), 8, [0.06, 0.045, 0.045], o, id, [x, y - 1, z]);
      lathe(P([[0.075, 0], [0.062, 0.17], [0, 0.17]]), 7, dark, o, id, [x, y + 0.05 * sc, z]);
      lathe(P([[0, 0.168], [0.066, 0.17], [0.072, 0.27], [0.05, 0.31], [0, 0.31]]), 7, col, o, id);
      lathe(P([[0, 0.31], [0.036, 0.315], [0.05, 0.345], [0.045, 0.375], [0, 0.39]]), 7, [0.86, 0.72, 0.58], o, id);
      const gold = m.lead ? [0.95, 0.75, 0.3] : [0.56, 0.55, 0.58];
      if (K2.mages[m.cls]) {
        lathe(P([[0.064, 0.345], [0.05, 0.4], [0, 0.48]]), 6, dark, o, id, [x, y + 0.36 * sc, z]);
        box(L(0.09, 0.22, 0.02), [0.014 * sc, 0.46 * sc, 0.014 * sc], [0.36, 0.24, 0.14], id, face);
        lathe(P([[0, 0.44], [0.03, 0.46], [0, 0.49]]), 5, m.lead ? [1, 0.82, 0.4] : K2.rcol[m.rank], L(0.09, 0, 0.02), id);
      } else {
        lathe(P([[0.056, 0.348], [0.054, 0.385], [0.03, 0.41], [0, 0.415]]), 7, gold, o, id, [x, y + 0.35 * sc, z]);
        box(L(0.095, 0.22, 0.03), [0.012 * sc, 0.5 * sc, 0.012 * sc], [0.4, 0.27, 0.15], id, face);
        box(L(0.095, 0.49, 0.03), [0.03 * sc, 0.06 * sc, 0.008 * sc], [0.85, 0.8, 0.7], id, face);
        box(L(-0.07, 0.21, 0.065), [0.1 * sc, 0.13 * sc, 0.02 * sc], K2.rcol[m.rank], id, face);
      }
      return [x, y + 0.42 * sc, z];
    };
    const banner = (k, x, y, z, hgt, face, sc) => {
      const bid = this.members.length + k, col0 = K.rcol[k], g0 = (col0[0] + col0[1] + col0[2]) / 3, col = col0.map((v) => (v * 0.6 + g0 * 0.4) * 0.85), ca = Math.cos(face), sa = Math.sin(face);
      box([x, y + hgt / 2, z], [0.035 * sc, hgt, 0.035 * sc], [0.32, 0.22, 0.13], bid, 0);
      lathe([[0, hgt + 0.01 * sc], [0.04 * sc, hgt + 0.01 * sc], [0, hgt + 0.09 * sc]], 6, [0.95, 0.76, 0.32], [x, y, z], bid);
      const fw = 0.56 * sc, fh = 0.72 * sc, nx = 6, ny = 6, top = y + hgt - 0.04 * sc;
      box([x + fw / 2 * ca, top + 0.01 * sc, z + fw / 2 * sa], [fw + 0.06 * sc, 0.025 * sc, 0.025 * sc], [0.45, 0.31, 0.17], bid, face);
      const Q = (u, v) => { const notch = v > 0.999 ? 0.22 * fh * (1 - Math.abs(u - 0.5) * 2) : 0; return [x + u * fw * ca, top - v * fh + notch, z + u * fw * sa]; };
      const ref = [x + fw / 2 * ca, top - fh / 2, z + fw / 2 * sa - 5];
      for (let i = 0; i < nx; i++) for (let j = 0; j < ny; j++) {
        const u0 = i / nx, u1 = (i + 1) / nx, v0 = j / ny, v1 = (j + 1) / ny;
        const c = j === 0 ? [0.95, 0.76, 0.32] : (i === 0 || i === nx - 1 ? col.map((q) => q * 0.8) : col);
        const a = Q(u0, v0), b = Q(u1, v0), cc = Q(u1, v1), d = Q(u0, v1);
        tri(a, b, cc, c, bid, [u0, u1, u1], ref); tri(a, cc, d, c, bid, [u0, u1, u0], ref);
      }
      return [x + fw / 2 * ca, top - fh * 0.42, z + fw / 2 * sa];
    };
    return { G, tri, up, lathe, box, mul, xf, hash, vn, fbm, sm, mix, soldier, banner, K };
  }

  buildScene(H) {
    const mem = this.members, nm = mem.length;
    const { lathe, box, hash, mix } = H;
    const K2 = this.meta(), cidx = {}; K2.classes.forEach((c, i) => { cidx[c[0]] = i; });
    const gold = [0.66, 0.52, 0.3], stone = [0.27, 0.22, 0.21], stoneD = [0.17, 0.13, 0.13];
    const Z0 = 9, ZD = -16, XW = 9.5;
    // le sol : dalles, incrustations dorées, tapis central
    const T = 1.25;
    for (let x = -XW; x < XW; x += T) for (let z = ZD; z < Z0; z += T) {
      const h = hash(Math.round(x * 4), Math.round(z * 4)), c = mix(stoneD, stone, 0.25 + h * 0.5);
      H.up([x, 0, z], [x + T, 0, z], [x + T, 0, z + T], c, -1); H.up([x, 0, z], [x + T, 0, z + T], [x, 0, z + T], c, -1);
    }
    for (let z = ZD; z <= Z0; z += T * 3) box([0, 0.006, z], [XW * 2, 0.012, 0.05], [0.55, 0.4, 0.18], -1, 0);
    box([0, 0.012, (Z0 + ZD) / 2 + 1.5], [2.1, 0.02, Z0 - ZD - 3], [0.3, 0.1, 0.1], -1, 0);
    [-1.08, 1.08].forEach((x) => box([x, 0.016, (Z0 + ZD) / 2 + 1.5], [0.09, 0.03, Z0 - ZD - 3], gold, -1, 0));
    // l'estrade et la grande porte
    for (let i = 0; i < 4; i++) box([0, 0.09 + i * 0.18, ZD + 3.4 - i * 0.7], [8 - i * 1.2, 0.18 + i * 0.36, 1.4], i % 2 ? stone : [0.31, 0.24, 0.22], -1, 0);
    box([0, 3.9, ZD + 0.25], [5.6, 7.4, 0.3], [0.36, 0.25, 0.14], -1, 0);
    box([0, 3.6, ZD + 0.42], [4.4, 6.6, 0.12], [0.55, 0.38, 0.17], -1, 0);
    box([0, 3.6, ZD + 0.5], [0.12, 6.4, 0.06], gold, -1, 0);
    for (let i = 0; i < 4; i++) { box([-1.1, 1.4 + i * 1.5, ZD + 0.52], [1.6, 0.08, 0.05], gold, -1, 0); box([1.1, 1.4 + i * 1.5, ZD + 0.52], [1.6, 0.08, 0.05], gold, -1, 0); }
    H.tri([-3.2, 7.6, ZD + 0.3], [3.2, 7.6, ZD + 0.3], [0, 9.6, ZD + 0.3], [0.36, 0.25, 0.14], -1, 0, [0, 8, ZD - 3]);
    H.tri([-2.2, 7.9, ZD + 0.36], [2.2, 7.9, ZD + 0.36], [0, 9.1, ZD + 0.36], gold, -1, 0, [0, 8, ZD - 3]);
    // la roche : murs bruts, fond, voûte et stalactites — on est dans la montagne
    const { fbm } = H;
    const rockC = (x, y, z) => { const n = fbm(x * 0.35 + z * 0.21, y * 0.4 + z * 0.13); return mix([0.2, 0.14, 0.12], [0.38, 0.29, 0.24], n); };
    const sheet = (P, nu, nv, ref) => {
      const V = [];
      for (let j = 0; j <= nv; j++) { V.push([]); for (let i = 0; i <= nu; i++) V[j].push(P(i / nu, j / nv)); }
      for (let j = 0; j < nv; j++) for (let i = 0; i < nu; i++) {
        const a = V[j][i], b = V[j][i + 1], c = V[j + 1][i], d = V[j + 1][i + 1];
        const m = [(a[0] + d[0]) / 2, (a[1] + d[1]) / 2, (a[2] + d[2]) / 2];
        const col = rockC(m[0], m[1], m[2]);
        H.tri(a, b, c, col, -1, 0, ref(m)); H.tri(b, d, c, col, -1, 0, ref(m));
      }
    };
    const vaultY = (x, z) => 8.2 + 3.2 * Math.cos(Math.min(1, Math.abs(x) / 11) * Math.PI / 2) + (fbm(x * 0.45 + 3, z * 0.45 + 7) - 0.5) * 2.2;
    [-1, 1].forEach((sd) => sheet((u, v) => { const z = ZD - 1 + u * (Z0 - ZD + 4), y = v * 9.5; const xo = sd * (XW + 0.4 + (fbm(z * 0.5 + 11 * sd, y * 0.5) - 0.5) * 2.4 + Math.pow(v, 2) * -0.8); return [xo, y, z]; }, 34, 12, (m) => [sd * 40, m[1], m[2]]));
    sheet((u, v) => { const x = -XW - 1.5 + u * (2 * XW + 3), y = v * 11; return [x, y, ZD - 0.7 - (fbm(x * 0.5 + 2, y * 0.5 + 9) - 0.2) * 1.6]; }, 30, 14, (m) => [m[0], m[1], ZD - 30]);
    sheet((u, v) => { const x = -XW - 1.5 + u * (2 * XW + 3), z = ZD - 1.2 + v * (Z0 - ZD + 5); return [x, vaultY(x, z), z]; }, 30, 30, (m) => [m[0], 60, m[2]]);
    for (let i = 0; i < 46; i++) {
      const x = (hash(i, 61) - 0.5) * 2 * (XW - 1), z = ZD + 1 + hash(i, 67) * (Z0 - ZD - 2), y0 = vaultY(x, z) + 0.3, len = 0.8 + hash(i, 71) * 2.2, r = 0.18 + hash(i, 73) * 0.3;
      lathe([[r, 0, [0.3, 0.22, 0.19]], [r * 0.55, -len * 0.5], [0, -len]], 6, [0.24, 0.17, 0.15], [x, y0, z], -1);
    }
    // le cadre de la porte, taillé dans la roche
    box([-3.2, 3.9, ZD + 0.2], [0.8, 8, 0.6], stone, -1, 0); box([3.2, 3.9, ZD + 0.2], [0.8, 8, 0.6], stone, -1, 0); box([0, 7.9, ZD + 0.2], [7.2, 0.7, 0.6], stone, -1, 0);
    // des puits de lumière tombent de la voûte
    const beams = [[0.4, 1.5], [-0.6, -4.5], [0.8, -10]];
    // les piliers
    const pil = [];
    for (let z = 6; z > ZD + 2; z -= 4.2) [-7.3, 7.3].forEach((x) => pil.push([x, z]));
    pil.forEach((p) => {
      lathe([[0.95, 0], [0.95, 0.4], [0.75, 0.5], [0.66, 0.7], [0.62, 8.6], [0.82, 8.9], [1.0, 9.4], [1.0, 10]], 8, stone, [p[0], 0, p[1]], -1, null, Math.PI / 8);
      [1.7, 6.2].forEach((y) => lathe([[0.665, y], [0.665, y + 0.22]], 8, gold, [p[0], 0, p[1]], -1, [p[0], y + 0.11, p[1]], Math.PI / 8));
    });
    // les braseros le long de l'allée
    const fires = [];
    for (let z = 6.5; z > ZD + 5; z -= 5) [-1.7, 1.7].forEach((x) => fires.push([x, z]));
    fires.forEach((f) => {
      lathe([[0.22, 0], [0.16, 0.08], [0.07, 0.15], [0.06, 0.95], [0.32, 1.05], [0.38, 1.25], [0, 1.25]], 8, [0.32, 0.24, 0.16], [f[0], 0, f[1]], -1);
      lathe([[0.3, 1.24, [1, 0.5, 0.15]], [0.18, 1.55, [1, 0.7, 0.25]], [0, 1.95]], 7, [0.95, 0.72, 0.42], [f[0], 0, f[1]], -1);
    });
    // l'armée : un bataillon par palier, de part et d'autre de l'allée, de plus en plus haut vers la porte
    const anchors = new Array(nm), banners = new Array(8), banLab = new Array(8), banSide = new Array(8);
    const groups = [[], [], [], [], [], [], [], []];
    const tableM = [], enrolM = [];
    mem.forEach((m) => { if (K2.table.indexOf(m.pseudo) >= 0) tableM.push(m); else if (K2.enrol.indexOf(m.pseudo) >= 0) enrolM.push(m); else groups[m.rank].push(m); });
    const TS = 0.82, sx = 0.64, sz = 0.74;
    const TC = [], TQ = [], TU = [], TK = [], TP = [], TI = [];
    const zs = [3.4, 2.6];
    groups.forEach((gr, k) => {
      gr.sort((a, b) => a.days - b.days);
      const side = k % 2 ? 1 : -1, cols = Math.min(7, Math.max(3, Math.ceil(Math.sqrt(gr.length * 1.4)))), rows = Math.ceil(gr.length / cols);
      const w = (cols - 1) * sx, d = (rows - 1) * sz, zf = zs[k % 2], cx = side * Math.max(1.95 + w / 2 + 0.35, 4.6 - w / 2), cz = zf - d / 2;
      zs[k % 2] = zf - d - 2.5;
      const ph = 0.06 + k * 0.05;
      box([cx, ph / 2, cz], [w + 0.9, ph, d + 0.9], [0.24, 0.18, 0.17], -1, 0);
      box([cx, ph + 0.004, cz + d / 2 + 0.45], [w + 0.9, 0.012, 0.05], K2.rcol[k], -1, 0);
      gr.forEach((m, i) => {
        const r = Math.floor(i / cols), inRow = r === rows - 1 ? gr.length - r * cols : cols, c = i % cols;
        const X = cx + (c - (inRow - 1) / 2) * sx + (hash(i, k) - 0.5) * 0.08, Z = zf - r * sz + (hash(k, i) - 0.5) * 0.06, Y = ph;
        anchors[m.id] = [X, Y + TS * 0.5, Z];
        [[-0.5, 0], [0.5, 0], [0.5, 1], [-0.5, 0], [0.5, 1], [-0.5, 1]].forEach((cq) => { TC.push(X, Y - 0.04, Z); TQ.push(cq[0], cq[1]); TU.push(cidx[m.cls] * 2 + ((m.id * 7 + k) % 2)); TK.push(k); TP.push(c * 0.45 + r * 0.9 + k * 1.7); TI.push(m.id); });
      });
      // l'étendard : planté hors du bataillon, côté mur, entre deux piliers, la toile tournée vers l'extérieur
      const zm = zf - d / 2, bx = cx + side * (w / 2 + 0.55), BH = 1.7, BS = 1.05;
      let bz = zm, best = -1e9;
      for (let t = 0; t <= 20; t++) { const z = zf - d * t / 20; const dz = Math.min(...[6, 1.8, -2.4, -6.6, -10.8, -15].map((pz) => Math.abs(z - pz))); const sc0 = Math.min(dz, 1.1) - 0.25 * Math.abs(z - zm); if (sc0 > best) { best = sc0; bz = z; } }
      banners[k] = H.banner(k, bx, 0, bz, BH, side > 0 ? 0 : Math.PI, BS);
      banLab[k] = [bx, BH + 0.04 * BS, bz];
      banSide[k] = side;
    });
    const putChar = (m, X, Y, Z, k, ph) => { anchors[m.id] = [X, Y + TS * 0.5, Z]; [[-0.5, 0], [0.5, 0], [0.5, 1], [-0.5, 0], [0.5, 1], [-0.5, 1]].forEach((cq) => { TC.push(X, Y - 0.04, Z); TQ.push(cq[0], cq[1]); TU.push(cidx[m.cls] * 2 + ((m.id * 7 + k) % 2)); TK.push(k); TP.push(ph); TI.push(m.id); }); };
    // la table ronde : une estrade ronde au bout de l'allée, devant les marches de la porte
    const RTZ = -10.6, RTY = 0.02;
    lathe([[0.1, RTY], [0.08, RTY + 0.08], [0.07, RTY + 0.3], [0.55, RTY + 0.32, [0.42, 0.24, 0.13]], [0.58, RTY + 0.37, [0.5, 0.3, 0.16]], [0, RTY + 0.38, [0.5, 0.3, 0.16]]], 24, [0.3, 0.2, 0.12], [0, 0, RTZ], -1);
    lathe([[0.46, RTY + 0.385], [0.51, RTY + 0.385]], 36, gold, [0, 0, RTZ], -1, [0, RTY, RTZ]);
    lathe([[0.1, RTY + 0.38, [1, 0.6, 0.2]], [0.06, RTY + 0.48], [0, RTY + 0.58]], 8, [1, 0.86, 0.42], [0, 0, RTZ], -1);
    tableM.forEach((m, i) => { const a = Math.PI * 0.5 + (i - (tableM.length - 1) / 2) * (Math.PI * 2 / tableM.length); const X = Math.cos(a) * 1.05, Z = RTZ + Math.sin(a) * 0.82 - 0.15; putChar(m, X, RTY, Z, m.rank, i * 0.9); });
    // les enrôleurs : à l'entrée de la salle, autour du registre d'enrôlement
    const EZ = 3.9;
    box([0, 0.42, EZ], [1.5, 0.84, 0.6], [0.32, 0.21, 0.13], -1, 0); box([0, 0.86, EZ], [1.62, 0.05, 0.7], [0.45, 0.3, 0.17], -1, 0);
    box([-0.2, 0.92, EZ], [0.42, 0.06, 0.32], [0.9, 0.86, 0.74], -1, -0.15); box([0.2, 0.92, EZ], [0.42, 0.06, 0.32], [0.88, 0.84, 0.72], -1, 0.15); box([0, 0.93, EZ], [0.04, 0.07, 0.34], [0.5, 0.12, 0.12], -1, 0);
    lathe([[0.06, 0.89], [0.06, 1.0], [0.02, 1.03], [0, 1.05]], 8, [0.12, 0.12, 0.16], [0.62, 0, EZ - 0.1], -1);
    enrolM.forEach((m, i) => { const X = (i < 2 ? -1 : 1) * (1.15 + (i % 2) * 0.55), Z = EZ - 0.25 - (i % 2) * 0.35; putChar(m, X, 0, Z, m.rank, 2 + i); });
    const NT = TC.length / 3, NM = NT / 6;
    const IDX = new Uint16Array(NT), ORD = new Array(NM).fill(0).map((_, i) => i), DEP = new Float32Array(NM);
    const TST = new Float32Array(NT);
    const imgs = this.imgs();
    const EP = [], ES = [];
    fires.forEach((f, j) => { for (let i = 0; i < 14; i++) { EP.push(f[0] + (hash(i, j) - 0.5) * 0.4, hash(j, i) * 3, f[1] + (hash(i + 3, j) - 0.5) * 0.4); ES.push(0.3 + hash(i, j + 9) * 0.5); } });
    for (let i = 0; i < 50; i++) { EP.push((hash(i, 41) - 0.5) * 6, hash(i, 43) * 8, ZD + 1 + hash(i, 47) * 3); ES.push(0.1 + hash(i, 49) * 0.2); }
    beams.forEach((b, j) => { for (let i = 0; i < 24; i++) { EP.push(b[0] + (hash(i, j + 80) - 0.5) * 1.6, hash(i, j + 90), b[1] + (hash(i, j + 95) - 0.5) * 1.6); ES.push(0.05 + hash(i, j + 99) * 0.12); } });
    let pTok = null, TK2 = null, tex = null, texReady = 0, lastVer = -1, pBeam = null, BB = null, pLogo = null, LB = null, ltex = null, lReady = 0, itex = null, iReady = 0;
    // l'emblème d'Erebor : sur la grande porte et incrusté dans le sol de l'allée
    const LG = [], LK = [];
    const quad = (A, B, C, D, k) => { [[A, 0, 0], [B, 1, 0], [C, 1, 1], [A, 0, 0], [C, 1, 1], [D, 0, 1]].forEach((q) => { LG.push(q[0][0], q[0][1], q[0][2], q[1], q[2]); LK.push(k); }); };
    const gz = ZD + 0.62, gy = 4.4, gs = 1.55;
    quad([-gs, gy + gs, gz], [gs, gy + gs, gz], [gs, gy - gs, gz], [-gs, gy - gs, gz], 1);
    const NLOGO = 12;
    const fz = -2, fs = 1.15;
    quad([-fs, 0.035, fz - fs], [fs, 0.035, fz - fs], [fs, 0.035, fz + fs], [-fs, 0.035, fz + fs], 0.72);
    banners.forEach((b, k) => { const z = b[2] + 0.08, y = b[1] + 0.02, h = 0.27; [[[-h, y + h, z], 0, 0], [[h, y + h, z], 1, 0], [[h, y - h, z], 1, 1], [[-h, y + h, z], 0, 0], [[h, y - h, z], 1, 1], [[-h, y - h, z], 0, 1]].forEach((q) => { LG.push(b[0] + q[0][0], q[0][1], q[0][2], (k + q[1]) / 8, q[2]); LK.push(0.95); }); });
    const BP = [], BV = [];
    beams.forEach((b) => { const top = vaultY(b[0], b[1]) + 0.5, w0 = 0.7, w1 = 1.9; [[1, 0], [0, 1]].forEach((ax) => { const q = (sx, y, w) => [b[0] + ax[0] * sx * w + (top - y) * 0.12, y, b[1] + ax[1] * sx * w + (top - y) * 0.05]; const A = q(-1, top, w0), B = q(1, top, w0), C = q(1, 0, w1), D = q(-1, 0, w1); [A, B, C, A, C, D].forEach((p, k) => { BP.push(p[0], p[1], p[2]); BV.push([0, 0, 1, 0, 1, 1][k], [-1, 1, 1, -1, 1, -1][k]); }); }); });
    const draw = (gl, M, VP, clock, dpr, X) => {
      if (!pBeam) {
        const sh = (type, src) => { const o = gl.createShader(type); gl.shaderSource(o, src); gl.compileShader(o); return o; };
        pBeam = gl.createProgram();
        gl.attachShader(pBeam, sh(gl.VERTEX_SHADER, 'attribute vec3 p;attribute vec2 v;uniform mat4 M;uniform mat4 VP;varying vec2 vv;void main(){vv=v;gl_Position=VP*(M*vec4(p,1.));}'));
        gl.attachShader(pBeam, sh(gl.FRAGMENT_SHADER, 'precision mediump float;varying vec2 vv;uniform float t;void main(){float e=1.-abs(vv.y);float a=e*e*(1.-vv.x*.7)*.08*(.85+.15*sin(t*.7+vv.x*3.));gl_FragColor=vec4(vec3(1.,.82,.55)*a,a);}'));
        gl.linkProgram(pBeam);
        const mk = (arr) => { const b = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, b); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(arr), gl.STATIC_DRAW); return b; };
        BB = { p: mk(BP), v: mk(BV) };
      }
      {
        gl.useProgram(pBeam); const UB = (n) => gl.getUniformLocation(pBeam, n);
        gl.uniformMatrix4fv(UB('M'), false, new Float32Array(M)); gl.uniformMatrix4fv(UB('VP'), false, new Float32Array(VP)); gl.uniform1f(UB('t'), clock);
        const la = gl.getAttribLocation(pBeam, 'p'), lv = gl.getAttribLocation(pBeam, 'v');
        gl.bindBuffer(gl.ARRAY_BUFFER, BB.p); gl.enableVertexAttribArray(la); gl.vertexAttribPointer(la, 3, gl.FLOAT, false, 0, 0);
        gl.bindBuffer(gl.ARRAY_BUFFER, BB.v); gl.enableVertexAttribArray(lv); gl.vertexAttribPointer(lv, 2, gl.FLOAT, false, 0, 0);
        gl.enable(gl.BLEND); gl.blendFunc(gl.ONE, gl.ONE); gl.depthMask(false); gl.enable(gl.DEPTH_TEST);
        gl.drawArrays(gl.TRIANGLES, 0, BP.length / 3);
        gl.disableVertexAttribArray(la); gl.disableVertexAttribArray(lv); gl.depthMask(true); gl.disable(gl.BLEND);
      }
      if (!pLogo) {
        const sh = (type, src) => { const o = gl.createShader(type); gl.shaderSource(o, src); gl.compileShader(o); return o; };
        pLogo = gl.createProgram();
        gl.attachShader(pLogo, sh(gl.VERTEX_SHADER, 'attribute vec3 p;attribute vec2 uv;attribute float k;uniform mat4 M;uniform mat4 VP;varying vec2 vuv;varying float vk;void main(){vuv=uv;vk=k;gl_Position=VP*(M*vec4(p,1.));}'));
        gl.attachShader(pLogo, sh(gl.FRAGMENT_SHADER, 'precision mediump float;uniform sampler2D tx;uniform float tg;varying vec2 vuv;varying float vk;void main(){vec4 c=texture2D(tx,vuv);if(c.a<.03)discard;float glint=vk>.9?.18*pow(max(0.,sin(tg*.8+vuv.x*4.-vuv.y*3.)),12.):0.;gl_FragColor=vec4(c.rgb*vk+vec3(1.,.85,.5)*glint*c.a,c.a);}'));
        gl.linkProgram(pLogo);
        const mk = (arr) => { const b = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, b); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(arr), gl.STATIC_DRAW); return b; };
        LB = { g: mk(LG), k: mk(LK) };
        ltex = gl.createTexture();
        try { const im = new Image(); im.onload = () => { gl.bindTexture(gl.TEXTURE_2D, ltex); gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, false); gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, true); gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, im); gl.generateMipmap(gl.TEXTURE_2D); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR); gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false); lReady = 1; }; im.src = imgs.logo; } catch (e) { lReady = 0; }
        itex = gl.createTexture();
        try { const im2 = new Image(); im2.onload = () => { gl.bindTexture(gl.TEXTURE_2D, itex); gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, false); gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, true); gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, im2); gl.generateMipmap(gl.TEXTURE_2D); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE); gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false); iReady = 1; }; im2.src = imgs.ranks; } catch (e) { iReady = 0; }
      }
      if (lReady || iReady) {
        gl.useProgram(pLogo); const UL = (n) => gl.getUniformLocation(pLogo, n);
        gl.uniformMatrix4fv(UL('M'), false, new Float32Array(M)); gl.uniformMatrix4fv(UL('VP'), false, new Float32Array(VP)); gl.uniform1f(UL('tg'), clock);
        gl.activeTexture(gl.TEXTURE0); gl.bindTexture(gl.TEXTURE_2D, ltex); gl.uniform1i(UL('tx'), 0);
        const lp2 = gl.getAttribLocation(pLogo, 'p'), lu = gl.getAttribLocation(pLogo, 'uv'), lk = gl.getAttribLocation(pLogo, 'k');
        gl.bindBuffer(gl.ARRAY_BUFFER, LB.g); gl.enableVertexAttribArray(lp2); gl.vertexAttribPointer(lp2, 3, gl.FLOAT, false, 20, 0); gl.enableVertexAttribArray(lu); gl.vertexAttribPointer(lu, 2, gl.FLOAT, false, 20, 12);
        gl.bindBuffer(gl.ARRAY_BUFFER, LB.k); gl.enableVertexAttribArray(lk); gl.vertexAttribPointer(lk, 1, gl.FLOAT, false, 0, 0);
        gl.enable(gl.DEPTH_TEST); gl.enable(gl.BLEND); gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA); gl.enable(gl.POLYGON_OFFSET_FILL); gl.polygonOffset(-2, -2);
        if (lReady) gl.drawArrays(gl.TRIANGLES, 0, NLOGO);
        if (iReady) { gl.bindTexture(gl.TEXTURE_2D, itex); gl.drawArrays(gl.TRIANGLES, NLOGO, LG.length / 5 - NLOGO); }
        gl.disable(gl.POLYGON_OFFSET_FILL); gl.disable(gl.BLEND);
        [lp2, lu, lk].forEach((l) => { if (l >= 0) gl.disableVertexAttribArray(l); });
      }
      if (!pTok) {
        const sh = (type, src) => { const o = gl.createShader(type); gl.shaderSource(o, src); gl.compileShader(o); return o; };
        pTok = gl.createProgram();
        gl.attachShader(pTok, sh(gl.VERTEX_SHADER, 'attribute vec3 c;attribute vec2 q;attribute float u;attribute float ph;attribute float s;uniform mat4 M;uniform mat4 VP;uniform vec2 ps;uniform float t;uniform float sz;uniform float wv;varying vec2 vq;varying float vu;varying float vs;varying float vd;void main(){float hop=pow(max(0.,sin(t*1.7-ph)),14.)*.08*wv;float size=sz*(s>1.5?1.35:1.)*(1.+.012*sin(t*2.3+ph)*wv);vec4 p=VP*(M*vec4(c+vec3(0.,hop,0.),1.));vec2 o=vec2(q.x*.5,q.y)*size;p.xy+=o*ps;gl_Position=p;vq=q;vu=u;vs=s;vd=p.w;}'));
        gl.attachShader(pTok, sh(gl.FRAGMENT_SHADER, 'precision mediump float;uniform sampler2D tx;uniform float fogA;uniform float fogB;varying vec2 vq;varying float vu;varying float vs;varying float vd;void main(){float ci=mod(vu,16.),ri=floor(vu/16.+.001);vec2 uv=vec2((ci+vq.x+.5)*128./2048.,(ri+1.-vq.y)*256./1024.);vec4 tc=texture2D(tx,uv);if(tc.a<.02)discard;vec3 col=tc.rgb/max(tc.a,.001)*vec3(.94,.88,.82);if(vs>.5&&vs<1.5){float g=dot(col,vec3(.3,.59,.11));col=vec3(g)*.32;tc.a*=.75;}if(vs>1.5)col=col*1.12+vec3(.1,.07,.02);col=mix(col,vec3(.13,.08,.07),smoothstep(fogA,fogB,vd)*.6);gl_FragColor=vec4(col*tc.a,tc.a);}'));
        gl.linkProgram(pTok);
        const mk = (arr) => { const b = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, b); gl.bufferData(gl.ARRAY_BUFFER, arr instanceof Float32Array ? arr : new Float32Array(arr), gl.STATIC_DRAW); return b; };
        TK2 = { c: mk(TC), q: mk(TQ), u: mk(TU), ph: mk(TP), s: mk(TST), i: gl.createBuffer() };
        tex = gl.createTexture();
        try {
          const im = new Image();
          im.onload = () => { gl.bindTexture(gl.TEXTURE_2D, tex); gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, false); gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, true); gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, im); gl.generateMipmap(gl.TEXTURE_2D); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE); gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false); texReady = 1; };
          im.src = imgs.atlas;
        } catch (e) { texReady = 0; }
      }
      if (!texReady) return;
      if (X.ver !== lastVer) { lastVer = X.ver; for (let v = 0; v < NT; v++) TST[v] = X.code[TI[v]]; gl.bindBuffer(gl.ARRAY_BUFFER, TK2.s); gl.bufferSubData(gl.ARRAY_BUFFER, 0, TST); }
      // tri de l'arrière vers l'avant pour des contours doux
      const MVP = H.mul(VP, M);
      for (let j = 0; j < NM; j++) { const o = j * 18; DEP[j] = MVP[3] * TC[o] + MVP[7] * TC[o + 1] + MVP[11] * TC[o + 2] + MVP[15]; }
      ORD.sort((a, b) => (DEP[b] - DEP[a]) || (a - b));
      for (let j = 0; j < NM; j++) { const base = ORD[j] * 6; for (let v = 0; v < 6; v++) IDX[j * 6 + v] = base + v; }
      gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, TK2.i); gl.bufferData(gl.ELEMENT_ARRAY_BUFFER, IDX, gl.DYNAMIC_DRAW);
      gl.useProgram(pTok);
      const UT = (n) => gl.getUniformLocation(pTok, n);
      gl.uniformMatrix4fv(UT('M'), false, new Float32Array(M)); gl.uniformMatrix4fv(UT('VP'), false, new Float32Array(VP));
      gl.uniform2f(UT('ps'), X.p00, X.p11); gl.uniform1f(UT('t'), clock); gl.uniform1f(UT('sz'), TS); gl.uniform1f(UT('wv'), X.wave);
      gl.uniform1f(UT('fogA'), 16); gl.uniform1f(UT('fogB'), 34);
      gl.activeTexture(gl.TEXTURE0); gl.bindTexture(gl.TEXTURE_2D, tex); gl.uniform1i(UT('tx'), 0);
      const aT = (name, buf, size) => { const loc = gl.getAttribLocation(pTok, name); if (loc < 0) return -1; gl.bindBuffer(gl.ARRAY_BUFFER, buf); gl.enableVertexAttribArray(loc); gl.vertexAttribPointer(loc, size, gl.FLOAT, false, 0, 0); return loc; };
      const lt = [aT('c', TK2.c, 3), aT('q', TK2.q, 2), aT('u', TK2.u, 1), aT('ph', TK2.ph, 1), aT('s', TK2.s, 1)];
      gl.enable(gl.DEPTH_TEST); gl.enable(gl.BLEND); gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA); gl.depthMask(false);
      gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, TK2.i); gl.drawElements(gl.TRIANGLES, NT, gl.UNSIGNED_SHORT, 0);
      lt.forEach((l) => { if (l >= 0) gl.disableVertexAttribArray(l); });
      gl.depthMask(true); gl.disable(gl.BLEND);
    };
    return {
      anchors, banners, banLab, banSide, draw, pois: [[0, RTY + 1.75, RTZ], [0, 1.75, EZ]], motes: { p: EP, s: ES, h: 3.2 },
      cam: { lights: fires.map((f) => [f[0], 1.9, f[1]]).concat([[0, 3, ZD + 2.5]]).flat(), lightC: [0.78, 0.56, 0.4], sunK: 0.42, fogC: [0.12, 0.09, 0.08], target: [0, 0.2, -4.6], dist: 17.5, pitch: 0.4, yaw: 0, sway: 0, mouse: 0, mousePitch: 0, fov: 0.75, focusDist: 4.6, focusPitch: 0.24, focusUp: 0.1, focusYaw: (q) => -q[0] * 0.04, fogA: 16, fogB: 34 },
    };
  }
  blacklist() { return { pseudos: ['sombrecroc', 'kraknar', 'vilefange'], ankama: ['ruffian#6666', 'kraknar#1313'] }; }
  rankFor(days) { const r = this.meta().rdays; let k = 0; for (let i = 0; i < 8; i++) if (days >= r[i]) k = i; return k; }
  daysFrom(iso) { const t = Date.parse(iso + 'T00:00:00Z'); if (!isFinite(t)) return -1; return Math.floor((Date.UTC(2026, 11, 8) - t) / 86400000); }
  isoOf(days) { const t = new Date(Date.UTC(2026, 11, 8) - days * 86400000); return t.toISOString().slice(0, 10); }
  // … (logique des flux de gestion : voir registre-flux.reference.js ; rendu des gabarits : renderVals() dans la maquette)
}
