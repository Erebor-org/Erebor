/**
 * Registre : logique des flux de gestion de la maquette validée (extrait de référence).
 * Comportements à reproduire, mais les contrôles qui comptent (liste noire, doublons,
 * réintégration, droits) doivent être faits CÔTÉ SERVEUR : cette logique de maquette
 * travaille sur des données fictives en mémoire.
 *
 * - warnings(m), chronicle(m)   : avertissements et chronique fictifs d'un membre.
 * - flowVals(ctx)               : tout l'état des formulaires :
 *     reg  : inscription en 4 étapes (personnage, compte, recrutement, mules) avec aperçu « sceau »,
 *            contrôles liste noire / déjà actif / ancien membre à réintégrer, rang calculé depuis la date.
 *     mf   : ajout d'une mule à un membre existant (recherche du principal, même compte, classe).
 *     fx   : actions dans la fiche (pseudo, classe, recrutement + recruteur, note, mules, avertissements,
 *            signalement fantôme avec motif ≥ 10 caractères, chronique, archivage).
 *     cf   : confirmations (départ, départ d'une mule, échange principal/mule).
 *     roleBtns / canEnrol / canWarn : ce que chaque rôle voit (Membre, Enrôleur, Table ronde).
 * - reintegrateOld(a)           : réintégration d'un ancien membre archivé.
 */
class RegistreFlux {
  warnings(m) {
    const motifs = ['Absence prolongée sans prévenir', 'Propos déplacés sur le Discord', 'Non-respect des règles du coffre', 'Pas présent à une sortie inscrite'];
    const out = (m.warnList || []).slice();
    for (let i = out.length; i < m.warn; i++) out.push({ date: this.dateOf(Math.max(3, Math.floor(m.days * (0.3 + i * 0.3)))), motif: motifs[(m.id + i) % motifs.length], by: ['Vorgan', 'Siisko', 'Oxalis'][(m.id + i) % 3] });
    return out;
  }
  chronicle(m) {
    const K = this.meta(), ev = [];
    ev.push({ when: this.dateOf(m.days), what: 'Entre dans la guilde, recruté par ' + m.rec, kind: 'join' });
    for (let k = 1; k <= m.rank; k++) ev.push({ when: this.dateOf(m.days - K.rdays[k]), what: 'Atteint le palier ' + K.ranks[k], kind: 'rank' });
    m.mules.forEach((x, i) => ev.push({ when: this.dateOf(Math.max(1, Math.floor(m.days * (0.2 + i * 0.25)))), what: (x.archived ? 'Mule ' + x.pseudo + ' partie' : 'Ajoute la mule ' + x.pseudo), kind: 'mule' }));
    (m.log || []).forEach((e) => ev.push(e));
    return ev.reverse();
  }
  toast(text) { if (this.tt) clearTimeout(this.tt); const st = this.state, top = st.reg ? st.reg.top : (st.muleF ? st.muleF.top : (st.sel >= 0 || st.confirm ? st.sheetTop : 900)); this.setState({ toast: text, toastTop: Math.max(20, top - 70) }); this.tt = setTimeout(() => this.setState({ toast: '' }), 3800); }
  flowVals(ctx) {
    const s = this.state, K = this.meta(), mem = this.members, { IMG, clsName, RI, css, clsCol } = ctx;
    const BL = this.blacklist();
    const lc = (x) => (x || '').trim().toLowerCase();
    const known = (p) => { const q = lc(p); if (!q) return null; const a = mem.find((m) => lc(m.pseudo) === q); if (a && !a.archived) return { kind: 'active', m: a }; if (a && a.archived) return { kind: 'archived', m: a }; const b = this.archived.find((x) => lc(x.pseudo) === q); return b ? { kind: 'archivedOld', a: b } : null; };
    const role = s.role;
    const canEnrol = role !== 'member', canWarn = role === 'table';
    const set = (o) => this.setState(o);
    const bump = (o) => this.setState(Object.assign({ rev: (s.rev || 0) + 1 }, o || {}));
    const classes = K.classes.map((c) => ({ v: c[0], n: c[1], img: IMG[c[0]] }));
    const pickList = (cur, fn) => classes.map((c) => ({ n: c.n, img: c.img, ring: cur === c.v ? '#7a1422' : 'rgba(90,55,25,.35)', bg: cur === c.v ? 'rgba(142,27,42,.14)' : 'transparent', pressed: cur === c.v ? 'true' : 'false', go: () => fn(c.v) }));
    const recruiters = K.recruiters.map((r) => { const m = mem.find((x) => x.pseudo === r); return { v: r, n: r, role: K.leads[r] || '', img: m ? IMG[m.cls] : IMG.iop }; });

    // ——— Inscrire un membre : le registre d'enrôlement ———
    const R = s.reg || this.blankReg(0);
    let reg = { open: false };
    {
      const kn = known(R.pseudo), blP = BL.pseudos.indexOf(lc(R.pseudo)) >= 0, blA = BL.ankama.indexOf(lc(R.ank)) >= 0;
      const days = this.daysFrom(R.date), dateErr = !R.date ? 'La date d\'arrivée est obligatoire.' : (days < 0 ? 'La date ne peut pas être dans le futur.' : '');
      const rk = days >= 0 ? this.rankFor(days) : 0;
      const step1ok = !!R.pseudo.trim() && !!R.ank.trim() && !!R.cls && !blP && !blA && !(kn && kn.kind === 'active');
      const step2ok = !dateErr && !!R.rec;
      const mulesOk = R.mules.every((x) => x.pseudo.trim() && (x.same ? R.ank.trim() : x.ank.trim()) && x.cls && BL.pseudos.indexOf(lc(x.pseudo)) < 0);
      const ok = [step1ok, step2ok, mulesOk, true];
      const up = (o) => set({ reg: Object.assign({}, R, o) });
      const steps = ['Le personnage', 'Le recrutement', 'Les mules', 'La note'];
      const firstBad = ok.findIndex((v) => !v);
      reg = {
        open: !!s.reg, top: R.top, done: !!R.done, editing: !R.done,
        steps: steps.map((t, i) => ({ t, n: i + 1, cur: R.step === i, bg: R.step === i ? '#8e1b2a' : 'transparent', c: R.step === i ? '#fbefd6' : (ok[i] ? '#3a2414' : '#8a6a4a'), mark: ok[i] && i < 3 ? '✓' : '', go: () => up({ step: i }) })),
        s1: R.step === 0, s2: R.step === 1, s3: R.step === 2, s4: R.step === 3,
        pseudo: R.pseudo, ank: R.ank, date: R.date, note: R.note,
        onPseudo: (e) => up({ pseudo: e.target.value }), onAnk: (e) => up({ ank: e.target.value }), onDate: (e) => up({ date: e.target.value }), onNote: (e) => up({ note: e.target.value }),
        blP, blA, blPTxt: '« ' + R.pseudo.trim() + ' » est sur la liste noire d\'Erebor : l\'inscription est bloquée.', blATxt: 'Ce compte Ankama est sur la liste noire d\'Erebor.',
        dupActive: !!(kn && kn.kind === 'active'), dupActiveTxt: kn && kn.kind === 'active' ? kn.m.pseudo + ' est déjà dans le registre (' + K.ranks[kn.m.rank] + ').' : '',
        dupArch: !!(kn && kn.kind !== 'active'), dupArchTxt: kn && kn.kind === 'archived' ? kn.m.pseudo + ' a déjà été membre et a été archivé.' : (kn && kn.kind === 'archivedOld' ? kn.a.pseudo + ' a déjà été membre (' + kn.a.why.toLowerCase() + ', ' + kn.a.when + ').' : ''),
        reintegrate: () => { if (kn && kn.kind === 'archived') { const a = this.archived.find((z) => z.member === kn.m); if (a) this.reintegrateOld(a); else kn.m.archived = false; } else if (kn && kn.kind === 'archivedOld') { this.reintegrateOld(kn.a); } set({ reg: null }); this.toast(R.pseudo.trim() + ' est de retour dans la guilde.'); },
        classes: pickList(R.cls, (v) => up({ cls: v })), clsName: R.cls ? clsName[R.cls] : 'Choisis une classe',
        recruiters: recruiters.map((r) => Object.assign({}, r, { ring: R.rec === r.v ? '#7a1422' : 'rgba(90,55,25,.35)', bg: R.rec === r.v ? 'rgba(142,27,42,.14)' : 'transparent', pressed: R.rec === r.v ? 'true' : 'false', go: () => up({ rec: r.v }) })),
        dateErr, hasDateErr: !!dateErr, rankTxt: days >= 0 ? 'Il commencera au palier ' + K.ranks[rk] + (rk > 0 ? ' (ancienneté reprise)' : '') : '', rankIcon: RI[rk],
        mules: R.mules.map((x, i) => ({
          n: i + 1, pseudo: x.pseudo, ank: x.ank, same: x.same, sameTxt: 'Même compte Ankama que ' + (R.pseudo.trim() || 'le personnage'), cls: x.cls, clsName: x.cls ? clsName[x.cls] : 'Classe', img: x.cls ? IMG[x.cls] : '', hasImg: !!x.cls,
          bl: BL.pseudos.indexOf(lc(x.pseudo)) >= 0,
          onPseudo: (e) => { const m2 = R.mules.slice(); m2[i] = Object.assign({}, x, { pseudo: e.target.value }); up({ mules: m2 }); },
          onAnk: (e) => { const m2 = R.mules.slice(); m2[i] = Object.assign({}, x, { ank: e.target.value }); up({ mules: m2 }); },
          toggleSame: () => { const m2 = R.mules.slice(); m2[i] = Object.assign({}, x, { same: !x.same }); up({ mules: m2 }); },
          onCls: (e) => { const m2 = R.mules.slice(); m2[i] = Object.assign({}, x, { cls: e.target.value }); up({ mules: m2 }); },
          remove: () => { const m2 = R.mules.slice(); m2.splice(i, 1); up({ mules: m2 }); },
          sameOn: x.same ? 'true' : 'false', notSame: !x.same,
        })),
        noMules: R.mules.length === 0, addMule: () => up({ mules: R.mules.concat([{ pseudo: '', ank: '', same: true, cls: '' }]) }),
        clsOptions: classes,
        prev: () => up({ step: Math.max(0, R.step - 1) }), next: () => up({ step: Math.min(3, R.step + 1) }),
        hasPrev: R.step > 0, hasNext: R.step < 3, isLast: R.step === 3,
        canSeal: firstBad < 0, sealOp: firstBad < 0 ? 1 : 0.45, sealHint: firstBad < 0 ? 'Tout est prêt.' : 'À compléter : ' + steps[firstBad].toLowerCase() + '.',
        seal: () => {
          if (firstBad >= 0) { up({ step: firstBad }); return; }
          const id = mem.length; const d = Math.max(0, days);
          const m = { id, pseudo: R.pseudo.trim(), cls: R.cls, rank: this.rankFor(d), days: d, rec: R.rec, mules: R.mules.map((x) => ({ pseudo: x.pseudo.trim(), cls: x.cls })), warn: 0, ghost: 0, lead: '', note: R.note.trim(), ank: R.ank.trim(), fresh: true };
          mem.push(m);
          up({ done: true, newId: id });
          this.toast('Sceau apposé : ' + m.pseudo + ' est inscrit au registre.');
        },
        again: () => set({ reg: this.blankReg(R.top) }), openNew: () => set({ reg: null, sel: R.newId, sheetTop: R.top, ed: null }), close: () => set({ reg: null }),
        // l'aperçu de la fiche, qui se remplit en direct
        pv: { pseudo: R.pseudo.trim() || 'Nouveau membre', cls: R.cls ? clsName[R.cls] : 'Classe à choisir', img: R.cls ? IMG[R.cls] : '', hasImg: !!R.cls, noImg: !R.cls, medal: R.cls ? css(clsCol[R.cls]) : '#d9c39a', rank: days >= 0 ? K.ranks[rk] : '—', rankIcon: RI[rk], since: days >= 0 && R.date ? 'Arrivé le ' + this.dateOf(days) : 'Date d\'arrivée à préciser', rec: R.rec ? 'Recruté par ' + R.rec : 'Recruteur à choisir', mules: R.mules.filter((x) => x.pseudo.trim()).map((x) => ({ pseudo: x.pseudo.trim(), img: x.cls ? IMG[x.cls] : '', hasImg: !!x.cls })), hasMules: R.mules.some((x) => x.pseudo.trim()), note: R.note.trim(), hasNote: !!R.note.trim(), sealed: !!R.done },
      };
    }

    // ——— Ajouter une mule ———
    const F = s.muleF || { top: 0, mainId: -1, locked: false, q: '', pseudo: '', ank: '', same: true, cls: '' };
    let mf = { open: false };
    {
      const main = F.mainId >= 0 ? mem[F.mainId] : null;
      const q = lc(F.q);
      const blP = BL.pseudos.indexOf(lc(F.pseudo)) >= 0, ankV = F.same && main ? main.ank : F.ank, blA = BL.ankama.indexOf(lc(ankV)) >= 0;
      const dup = F.pseudo.trim() && (mem.some((m) => lc(m.pseudo) === lc(F.pseudo)) || mem.some((m) => m.mules.some((x) => lc(x.pseudo) === lc(F.pseudo))));
      const ok = !!main && !!F.pseudo.trim() && !!(ankV || '').trim() && !!F.cls && !blP && !blA && !dup;
      const up = (o) => set({ muleF: Object.assign({}, F, o) });
      mf = {
        open: !!s.muleF, top: F.top, done: !!F.done, editing: !F.done, locked: F.locked, free: !F.locked,
        hasMain: !!main, noMain: !main, mainName: main ? main.pseudo : '', mainImg: main ? IMG[main.cls] : '', mainLine: main ? clsName[main.cls] + ' · ' + K.ranks[main.rank] + ' · ' + main.mules.filter((x) => !x.archived).length + ' mule(s)' : '',
        q: F.q, onQ: (e) => up({ q: e.target.value }), changeMain: () => up({ mainId: -1 }),
        results: q.length < 1 ? [] : mem.filter((m) => !m.archived && lc(m.pseudo).indexOf(q) >= 0).slice(0, 6).map((m) => ({ pseudo: m.pseudo, img: IMG[m.cls], line: clsName[m.cls] + ' · ' + K.ranks[m.rank], go: () => up({ mainId: m.id, q: '' }) })),
        hasResults: q.length >= 1, noResult: q.length >= 1 && !mem.some((m) => !m.archived && lc(m.pseudo).indexOf(q) >= 0),
        pseudo: F.pseudo, onPseudo: (e) => up({ pseudo: e.target.value }), ank: F.ank, onAnk: (e) => up({ ank: e.target.value }),
        same: F.same, sameOn: F.same ? 'true' : 'false', notSame: !F.same, toggleSame: () => up({ same: !F.same }), sameTxt: 'Même compte Ankama que ' + (main ? main.pseudo : 'le personnage principal') + (main && F.same ? ' (' + main.ank + ')' : ''),
        classes: pickList(F.cls, (v) => up({ cls: v })), clsName: F.cls ? clsName[F.cls] : 'Choisis une classe',
        blP, blA, dup, dupTxt: '« ' + F.pseudo.trim() + ' » existe déjà dans le registre.',
        canAdd: ok, addOp: ok ? 1 : 0.45,
        add: () => { if (!ok) return; main.mules.push({ pseudo: F.pseudo.trim(), cls: F.cls }); (main.log = main.log || []).push({ when: this.dateOf(0), what: 'Ajoute la mule ' + F.pseudo.trim(), kind: 'mule' }); up({ done: true }); this.toast('Mule ' + F.pseudo.trim() + ' ajoutée à ' + main.pseudo + '.'); bump(); },
        again: () => set({ muleF: { top: F.top, mainId: F.mainId, locked: F.locked, q: '', pseudo: '', ank: '', same: true, cls: '' } }),
        openMain: () => set({ muleF: null, sel: main.id, sheetTop: F.top }), close: () => set({ muleF: null }),
        doneTxt: main ? F.pseudo.trim() + ' rejoint les mules de ' + main.pseudo + '.' : '',
      };
    }

    // ——— la fiche : gestion en place ———
    const sm = s.sel >= 0 ? mem[s.sel] : mem[0];
    const E = s.ed || {};
    let fx = { any: false };
    if (sm) {
      const startEdit = (field, extra) => set({ ed: Object.assign({ field }, extra || {}), muleMenu: -1 });
      const cancel = () => set({ ed: null });
      const blP = E.field === 'pseudo' && BL.pseudos.indexOf(lc(E.val)) >= 0;
      const dupP = E.field === 'pseudo' && lc(E.val) !== lc(sm.pseudo) && mem.some((m) => lc(m.pseudo) === lc(E.val));
      const warns = this.warnings(sm);
      fx = {
        any: true, canEnrol, canWarn, isMember: role === 'member',
        edPseudo: E.field === 'pseudo', notEdPseudo: E.field !== 'pseudo', edVal: E.val || '', onEdVal: (e) => set({ ed: Object.assign({}, E, { val: e.target.value }) }),
        startPseudo: () => startEdit('pseudo', { val: sm.pseudo }),
        pseudoErr: blP ? 'Ce pseudo est sur la liste noire.' : (dupP ? 'Ce pseudo est déjà pris dans le registre.' : (E.field === 'pseudo' && !(E.val || '').trim() ? 'Le pseudo ne peut pas être vide.' : '')),
        savePseudo: () => { const v = (E.val || '').trim(); if (!v || blP || dupP) return; const old = sm.pseudo; sm.pseudo = v; (sm.log = sm.log || []).push({ when: this.dateOf(0), what: 'Renommé (anciennement ' + old + ')', kind: 'edit' }); bump({ ed: null }); this.toast('Pseudo mis à jour : ' + old + ' devient ' + v + '.'); },
        cancel,
        edClass: E.field === 'class', startClass: () => startEdit('class'),
        classPick: pickList(sm.cls, (v) => { if (v !== sm.cls) { sm.cls = v; (sm.log = sm.log || []).push({ when: this.dateOf(0), what: 'Change de classe : ' + clsName[v], kind: 'edit' }); this.toast(sm.pseudo + ' est maintenant ' + clsName[v] + '.'); } bump({ ed: null }); }),
        edRec: E.field === 'rec', notEdRec: E.field !== 'rec', startRec: () => startEdit('rec', { date: this.isoOf(sm.days), rec: sm.rec }),
        edDate: E.date || '', onEdDate: (e) => set({ ed: Object.assign({}, E, { date: e.target.value }) }), edRecV: E.rec || '', onEdRec: (e) => set({ ed: Object.assign({}, E, { rec: e.target.value }) }),
        recOpts: recruiters,
        recErr: E.field === 'rec' ? (this.daysFrom(E.date) < 0 ? 'La date ne peut pas être dans le futur.' : '') : '',
        saveRec: () => { const d = this.daysFrom(E.date); if (d < 0) return; const k0 = sm.rank; sm.days = d; sm.rank = this.rankFor(d); sm.rec = E.rec; (sm.log = sm.log || []).push({ when: this.dateOf(0), what: 'Recrutement corrigé : ' + this.dateOf(d) + ', par ' + E.rec, kind: 'edit' }); bump({ ed: null }); this.toast('Recrutement mis à jour' + (k0 !== sm.rank ? ' : palier ' + K.ranks[sm.rank] + '.' : '.')); },
        edNote: E.field === 'note', notEdNote: E.field !== 'note', startNote: () => startEdit('note', { val: sm.note }), saveNote: () => { sm.note = (E.val || '').trim(); bump({ ed: null }); this.toast('Note enregistrée.'); },
        // mules
        mules: sm.mules.map((x, i) => ({
          pseudo: x.pseudo, cls: clsName[x.cls], img: IMG[x.cls], archived: !!x.archived, live: !x.archived, op: x.archived ? 0.5 : 1,
          menuOpen: s.muleMenu === i, toggleMenu: () => set({ muleMenu: s.muleMenu === i ? -1 : i, ed: null }),
          editing: E.field === 'mule' && E.i === i, notEditing: !(E.field === 'mule' && E.i === i), edVal: E.val || '',
          rename: () => startEdit('mule', { i, val: x.pseudo }), saveRename: () => { const v = (E.val || '').trim(); if (!v || BL.pseudos.indexOf(lc(v)) >= 0) return; x.pseudo = v; bump({ ed: null }); this.toast('Mule renommée : ' + v + '.'); },
          classing: E.field === 'muleClass' && E.i === i, reclass: () => startEdit('muleClass', { i }),
          classPick: pickList(x.cls, (v) => { x.cls = v; bump({ ed: null }); this.toast(x.pseudo + ' est maintenant ' + clsName[v] + '.'); }),
          promote: () => set({ muleMenu: -1, confirm: { kind: 'switch', i } }),
          archive: () => set({ muleMenu: -1, confirm: { kind: 'muleOut', i } }),
          restore: () => { x.archived = false; (sm.log = sm.log || []).push({ when: this.dateOf(0), what: 'Mule ' + x.pseudo + ' revenue', kind: 'mule' }); bump(); this.toast('Mule ' + x.pseudo + ' restaurée.'); },
        })),
        addMule: () => set({ muleF: { top: s.sheetTop + 40, mainId: sm.id, locked: true, q: '', pseudo: '', ank: '', same: true, cls: '' }, sel: -1, ed: null }),
        // avertissements
        warnCount: warns.length, warnTxt: warns.length ? warns.length + (warns.length > 1 ? ' avertissements' : ' avertissement') : 'Aucun avertissement',
        warnOpen: !!s.warnOpen, toggleWarn: () => set({ warnOpen: !s.warnOpen, warnAdd: false }), warnBtn: s.warnOpen ? 'Masquer' : 'Voir le détail', warnList: warns, hasWarns: warns.length > 0,
        warnAdd: !!s.warnAdd, startWarn: () => set({ warnAdd: true, warnOpen: true, warnNew: '' }), warnNew: s.warnNew || '', onWarnNew: (e) => set({ warnNew: e.target.value }),
        saveWarn: () => { const v = (s.warnNew || '').trim(); if (v.length < 5) return; (sm.warnList = this.warnings(sm)).push({ date: this.dateOf(0), motif: v, by: 'Siisko' }); sm.warn = sm.warnList.length; bump({ warnAdd: false, warnNew: '' }); this.toast('Avertissement enregistré pour ' + sm.pseudo + '.'); },
        warnShort: (s.warnNew || '').trim().length < 5, cancelWarn: () => set({ warnAdd: false }),
        // fantôme
        ghostOpen: !!s.ghostOpen, ghostVoted: !!s.mine[sm.id], ghostFree: !s.mine[sm.id] && !s.ghostOpen,
        startGhost: () => set({ ghostOpen: true, ghostReason: '' }), ghostReason: s.ghostReason || '', onGhost: (e) => set({ ghostReason: e.target.value }),
        ghostLeft: Math.max(0, 10 - (s.ghostReason || '').trim().length), ghostShort: (s.ghostReason || '').trim().length < 10,
        sendGhost: () => { if ((s.ghostReason || '').trim().length < 10) return; const mine = Object.assign({}, s.mine); mine[sm.id] = true; set({ mine, ghostOpen: false }); this.toast(sm.pseudo + ' signalé comme inactif. Les autres membres de la table ronde peuvent répondre sur la page Fantômes.'); },
        unGhost: () => { const mine = Object.assign({}, s.mine); delete mine[sm.id]; set({ mine }); this.toast('Signalement retiré.'); }, cancelGhost: () => set({ ghostOpen: false }),
        // chronique
        chronOpen: !!s.chronOpen, toggleChron: () => set({ chronOpen: !s.chronOpen }), chronBtn: s.chronOpen ? 'Masquer la chronique' : 'Voir la chronique', chron: this.chronicle(sm).slice(0, 8),
        // archiver
        archive: () => set({ confirm: { kind: 'leave' } }),
      };
    }

    // ——— confirmations ———
    const Cf = s.confirm || { kind: 'none', i: -1 };
    let cf = { open: false };
    if (sm) {
      const x = Cf.i >= 0 ? sm.mules[Cf.i] : null;
      const texts = {
        leave: { t: 'Archiver ' + sm.pseudo + ' ?', b: sm.pseudo + ' quittera le registre actif' + (sm.mules.length ? ', avec ses ' + sm.mules.length + ' mule(s)' : '') + '. Sa fiche, ses notes et son historique sont conservés : il pourra être réintégré depuis l\'onglet Archivés.', ok: 'Archiver', danger: true },
        muleOut: { t: 'Archiver la mule ' + (x ? x.pseudo : '') + ' ?', b: 'La mule restera visible, grisée, sur la fiche de ' + sm.pseudo + ' et pourra être restaurée.', ok: 'Archiver la mule', danger: true },
        switch: { t: 'Échanger ' + sm.pseudo + ' et ' + (x ? x.pseudo : '') + ' ?', b: (x ? x.pseudo : '') + ' devient le personnage principal et garde l\'ancienneté, le recruteur, les notes et les avertissements. ' + sm.pseudo + ' devient une mule.', ok: 'Échanger', danger: false },
      }[Cf.kind] || { t: '', b: '', ok: '', danger: false };
      cf = {
        open: !!s.confirm, title: texts.t, body: texts.b, okTxt: texts.ok, okBg: texts.danger ? '#7a1422' : '#3a2414', danger: texts.danger,
        cancel: () => set({ confirm: null }),
        ok: () => {
          if (Cf.kind === 'leave') { sm.archived = true; this.archived.unshift({ id: sm.id, pseudo: sm.pseudo, cls: sm.cls, why: 'Archivé depuis sa fiche', when: 'aujourd\'hui', member: sm }); bump({ confirm: null, sel: -1 }); this.toast(sm.pseudo + ' a été archivé.'); }
          else if (Cf.kind === 'muleOut' && x) { x.archived = true; (sm.log = sm.log || []).push({ when: this.dateOf(0), what: 'Mule ' + x.pseudo + ' partie', kind: 'mule' }); bump({ confirm: null }); this.toast('Mule ' + x.pseudo + ' archivée.'); }
          else if (Cf.kind === 'switch' && x) { const op = sm.pseudo, oc = sm.cls; sm.pseudo = x.pseudo; sm.cls = x.cls; x.pseudo = op; x.cls = oc; (sm.log = sm.log || []).push({ when: this.dateOf(0), what: 'Échange avec la mule ' + op, kind: 'edit' }); bump({ confirm: null }); this.toast(sm.pseudo + ' est maintenant le personnage principal.'); }
        },
      };
    }

    // ——— outils, rôle, archivés ———
    const roles = [['member', 'Membre'], ['enrol', 'Enrôleur'], ['table', 'Table ronde']];
    return {
      reg, mf, fx, cf,
      toastOn: !!s.toast, toastTxt: s.toast || '', toastTop: s.toastTop || 120,
      roleBtns: roles.map((r) => ({ n: r[1], pressed: role === r[0] ? 'true' : 'false', bg: role === r[0] ? '#d4a648' : 'transparent', c: role === r[0] ? '#1a0e0a' : '#f1e6d2', go: () => set({ role: r[0], staff: r[0] !== 'member', fWarn: r[0] === 'table' ? s.fWarn : false, fGhost: r[0] === 'member' ? false : s.fGhost, ed: null, reg: null, muleF: null }) })),
      canEnrol, canWarn,
      openReg: (e) => set({ reg: this.blankReg(Math.max(60, ((e && e.pageY) || 900) - 160)), tools: false, sel: -1 }),
      openMuleF: (e) => set({ muleF: { top: Math.max(60, ((e && e.pageY) || 900) - 160), mainId: -1, locked: false, q: '', pseudo: '', ank: '', same: true, cls: '' }, tools: false, sel: -1 }),
      toolsOpen: !!s.tools, toggleTools: () => set({ tools: !s.tools }),
      archivedRows: this.archived.map((a) => ({ pseudo: a.pseudo, img: IMG[a.cls], cls: clsName[a.cls], why: a.why, when: a.when, back: () => { this.reintegrateOld(a); bump(); this.toast(a.pseudo + ' est de retour dans la guilde.'); } })),
    };
  }
  blankReg(top) { return { top, step: 0, pseudo: '', ank: '', cls: '', date: this.isoOf(0), rec: this.state.role === 'member' ? '' : 'Siisko', mules: [], note: '', done: false }; }
  reintegrateOld(a) {
    const i = this.archived.indexOf(a); if (i >= 0) this.archived.splice(i, 1);
    if (a.member) { a.member.archived = false; (a.member.log = a.member.log || []).push({ when: this.dateOf(0), what: 'Réintégré dans la guilde', kind: 'join' }); return; }
    this.members.push({ id: this.members.length, pseudo: a.pseudo, cls: a.cls, rank: 0, days: 0, rec: 'Siisko', mules: [], warn: 0, ghost: 0, lead: '', note: 'Réintégré : ' + a.why.toLowerCase() + ' ' + a.when + '.', ank: a.pseudo.toLowerCase() + '#4242', log: [{ when: this.dateOf(0), what: 'Réintégré dans la guilde', kind: 'join' }] });
  }
}
