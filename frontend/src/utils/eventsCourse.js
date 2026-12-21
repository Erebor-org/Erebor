// La course d'orientation (lot 12.2, spec 12.2) : les calculs purs des écrans. Toutes les heures
// viennent du serveur ; le navigateur ne fait que décompter à partir de `serverNow` (corrigé du
// décalage de son horloge) et n'en décide rien : c'est le serveur qui refuse un secours trop tôt.

/** Au-delà, une étape en cours se voit dans la régie : jaune (le secours est dû), puis rouge. */
export const WARN_MIN = 10;
export const LATE_MIN = 20;
/** Le direct s'interroge toutes les 5 secondes (spec 12.2 § 4). */
export const LIVE_MS = 5000;

export const METHOD_TEXT = { CODE: 'mot de passe', HOLDER: 'par le donneur', MANAGER: 'à la main' };
export const methodText = (method) => METHOD_TEXT[method] ?? '';

/** Le décalage (ms) entre l'horloge du serveur et celle du navigateur, à la réception d'une réponse. */
export function serverOffset(serverNow, receivedAt = Date.now()) {
  const t = Date.parse(serverNow ?? '');
  return Number.isNaN(t) ? 0 : t - receivedAt;
}

/** L'heure du serveur maintenant, d'après le décalage. */
export const serverTime = (offset = 0, clientNow = Date.now()) => clientNow + offset;

/** « 06:12 », « 1:13:08 » (négatif : 00:00). */
export function chrono(ms) {
  const total = Math.max(0, Math.floor((ms ?? 0) / 1000));
  const h = Math.floor(total / 3600);
  const m = Math.floor((total % 3600) / 60);
  const s = total % 60;
  const two = (n) => String(n).padStart(2, '0');
  return h > 0 ? `${h}:${two(m)}:${two(s)}` : `${two(m)}:${two(s)}`;
}

/** Le temps écoulé depuis `iso`, en ms, à l'heure `now` (ms). */
export const elapsed = (iso, now) => (iso ? Math.max(0, now - Date.parse(iso)) : 0);

/** Le chrono d'un moment depuis le départ de la course (« 08:51 »). */
export const sinceStart = (startedAt, iso) => (startedAt && iso ? chrono(Date.parse(iso) - Date.parse(startedAt)) : '');

/**
 * Une aide (secours ou zone) de l'étape en cours :
 * - NONE : l'étape n'en a pas ;
 * - LOCKED : la zone attend le secours ;
 * - WAIT : pas encore l'heure (`remaining` ms) ;
 * - READY : on peut la voir ;
 * - SEEN : vue, son texte est là.
 */
export function aidState({ has, at, seenAt, text, after = null }, now) {
  if (!has) return { state: 'NONE', remaining: 0 };
  if (seenAt) return { state: 'SEEN', remaining: 0, text };
  if (after && !after.seenAt) return { state: 'LOCKED', remaining: 0 };
  const remaining = Math.max(0, Date.parse(at ?? '') - now);
  return { state: remaining > 0 ? 'WAIT' : 'READY', remaining };
}

/** Les deux aides de l'étape en cours de « Ma course ». */
export function aids(current, now) {
  if (!current) return { backup: { state: 'NONE', remaining: 0 }, zone: { state: 'NONE', remaining: 0 } };
  const backup = { has: current.hasBackup, at: current.backupAt, seenAt: current.backupSeenAt, text: current.backup };
  return {
    backup: aidState(backup, now),
    zone: aidState({ has: current.hasZone, at: current.zoneAt, seenAt: current.zoneSeenAt, text: current.zone, after: current.hasBackup ? backup : null }, now),
  };
}

/**
 * L'état de « Ma course » : RUNNING (une étape en cours), FINISHED (arrivé), ABANDONED, ou OVER (la
 * course est terminée sans que j'arrive).
 */
export function myState(mine) {
  if (!mine) return null;
  if (mine.runner?.state === 'FINISHED') return 'FINISHED';
  if (mine.runner?.state === 'ABANDONED') return 'ABANDONED';
  return mine.current ? 'RUNNING' : 'OVER';
}

/**
 * La frise de « Ma course » : les étapes passées (avec leur heure depuis le départ), l'étape en
 * cours, celles à venir. Les noms à venir ne s'affichent que si l'ordre est public (noms visibles
 * sans départs décalés) ; la dernière est toujours l'arrivée.
 */
export function trail(mine, names = [], namesOrdered = false) {
  if (!mine) return [];
  const count = mine.stepCount ?? 0;
  const passed = new Map((mine.passed ?? []).map((p) => [p.index, p]));
  const out = [];
  for (let i = 1; i <= count; i += 1) {
    const p = passed.get(i);
    const isCurrent = mine.current?.index === i;
    let name = '';
    if (p) name = p.characterName;
    else if (isCurrent) name = mine.current.characterName;
    else if (namesOrdered && names[i - 1]) name = names[i - 1];
    out.push({
      index: i,
      name,
      state: p ? 'PASSED' : isCurrent ? 'CURRENT' : 'NEXT',
      last: i === count,
      time: p ? sinceStart(mine.startedAt, p.validatedAt) : '',
      aid: p ? (p.zone ? 'zone' : p.backup ? 'secours' : '') : '',
    });
  }
  return out;
}

/**
 * Le classement en direct, dans l'ordre du serveur (place, puis nom) : barre d'étapes, chrono ou
 * étapes passées, abandon, et ma ligne repérée.
 */
export function liveRows(ranking = [], stepCount = 0, mineId = null) {
  return [...ranking]
    .sort((a, b) => (a.place ?? 999) - (b.place ?? 999) || String(a.name).localeCompare(String(b.name), 'fr'))
    .map((r) => ({
      ...r,
      mine: mineId !== null && r.id === mineId,
      bar: Array.from({ length: stepCount }, (_, i) => (i < r.validated ? 'done' : 'todo')),
      label: r.abandoned ? 'abandon' : r.chrono !== null && r.chrono !== undefined ? 'arrivée' : r.validated ? `étape ${r.validated} passée` : 'au départ',
      time: r.chrono !== null && r.chrono !== undefined ? chrono(r.chrono * 1000) : '',
    }));
}

/** Les membres d'un coureur, « Lezec et Siisko ». */
export function peopleText(members = []) {
  const names = members.map((m) => m.pseudo);
  if (names.length < 2) return names.join('');
  return `${names.slice(0, -1).join(', ')} et ${names[names.length - 1]}`;
}

const STATION_ORDER = { HERE: 0, NOT_YET: 1, PASSED: 2, ABANDONED: 3 };

/**
 * « Ma station » : les coureurs qui me cherchent d'abord (le plus ancien en tête), puis ceux qui ne
 * sont pas encore là, puis ceux passés (le plus récent en tête), puis les abandons.
 */
export function stationRows(step, startedAt, now) {
  const rows = [...(step?.runners ?? [])].sort((a, b) => {
    const o = STATION_ORDER[a.state] - STATION_ORDER[b.state];
    if (o) return o;
    if (a.state === 'HERE') return Date.parse(a.since) - Date.parse(b.since);
    if (a.state === 'PASSED') return Date.parse(b.validatedAt) - Date.parse(a.validatedAt);
    return String(a.name).localeCompare(String(b.name), 'fr');
  });
  return rows.map((r) => ({
    ...r,
    canValidate: r.state === 'HERE',
    text: r.state === 'HERE' ? `te cherche depuis ${chrono(elapsed(r.since, now))}`
      : r.state === 'PASSED' ? `validée à ${sinceStart(startedAt, r.validatedAt)} · ${methodText(r.method)}`
        : r.state === 'ABANDONED' ? 'abandon'
          : 'pas encore à ton étape',
  }));
}

/**
 * Une case du tableau de la régie (coureurs × étapes) : passée, en cours (jaune après 10 minutes,
 * rouge après 20), ou vide.
 */
export function cellTone(cell, now) {
  if (!cell) return 'empty';
  if (cell.state === 'PASSED') return 'passed';
  const min = elapsed(cell.startedAt, now) / 60000;
  if (min >= LATE_MIN) return 'late';
  if (min >= WARN_MIN) return 'warn';
  return 'here';
}

/** Le texte d'une case : l'heure de passage depuis le départ, ou « depuis 06:12 ». */
export function cellText(cell, startedAt, now) {
  if (!cell) return '–';
  return cell.state === 'PASSED' ? sinceStart(startedAt, cell.validatedAt) : `depuis ${chrono(elapsed(cell.startedAt, now))}`;
}

/** Les aides vues sur une case (« secours vu », « secours et zone »). */
export function cellAids(cell) {
  if (!cell) return '';
  if (cell.zoneSeenAt) return 'secours et zone';
  return cell.backupSeenAt ? 'secours vu' : '';
}

/**
 * « À surveiller » : les coureurs bloqués (étape en cours depuis 10 minutes ou plus, les plus longs
 * d'abord), puis les arrivées (les plus récentes d'abord).
 */
export function watchList(admin, now) {
  if (!admin) return [];
  const steps = new Map((admin.steps ?? []).map((s) => [s.id, s]));
  const blocked = [];
  const arrived = [];
  for (const r of admin.runners ?? []) {
    if (r.finishedAt) {
      arrived.push({ kind: 'FINISH', runner: r, at: r.finishedAt, title: `${r.name} arrivée en ${r.chrono !== null ? chrono(r.chrono * 1000) : ''}`.trim() });
      continue;
    }
    if (r.abandonedAt) continue;
    for (const [stepId, cell] of Object.entries(r.cells ?? {})) {
      if (cell.state !== 'HERE') continue;
      const ms = elapsed(cell.startedAt, now);
      if (ms < WARN_MIN * 60000) continue;
      const step = steps.get(Number(stepId));
      blocked.push({
        kind: 'BLOCKED',
        runner: r,
        ms,
        tone: ms >= LATE_MIN * 60000 ? 'late' : 'warn',
        title: `${r.name} bloquée sur ${step?.characterName ?? 'son étape'} depuis ${chrono(ms)}`,
        text: cell.zoneSeenAt ? 'Indice de secours et zone vus.' : cell.backupSeenAt ? 'Indice de secours vu.' : 'Aucune aide vue.',
      });
    }
  }
  blocked.sort((a, b) => b.ms - a.ms);
  arrived.sort((a, b) => Date.parse(b.at) - Date.parse(a.at));
  return [...blocked, ...arrived];
}

/** Une ligne du fil de la régie. */
export function feedText(item) {
  const who = item.runner ?? 'Un coureur';
  switch (item.kind) {
    case 'VALIDATED': return `${who} a trouvé ${item.step}`;
    case 'FINISH': return `${who} est arrivée`;
    case 'BACKUP': return `${who} a vu l’indice de secours de ${item.step}`;
    case 'ZONE': return `${who} a vu la zone de ${item.step}`;
    case 'CANCEL': return `Validation annulée pour ${who} : ${item.text ?? ''}`;
    case 'ABANDON': return `${who} abandonne`;
    case 'MESSAGE': return `Message : « ${item.text ?? ''} »`;
    default: return '';
  }
}

/** La précision à droite d'une ligne du fil (la méthode, et qui a validé). */
export function feedNote(item) {
  if (!['VALIDATED', 'FINISH'].includes(item.kind)) return item.byName ? `par ${item.byName}` : '';
  const how = methodText(item.method);
  return item.method !== 'CODE' && item.byName ? `${how} (${item.byName})` : how;
}

/** Ce qui est rempli d'une étape, pour sa ligne repliée dans Parcours. */
export function stepFilled(step) {
  const parts = [];
  if (step.clue) parts.push('indice');
  if (step.backupClue) parts.push('secours');
  if (step.zone) parts.push('zone');
  if (step.answer) parts.push('réponse');
  return parts;
}

/** Ce qui manque à une étape pour le top départ (le serveur le revérifie). */
export function stepMissing(step) {
  const missing = [];
  if (!step.holderId && !step.holder) missing.push('un donneur');
  if (!step.clue?.trim()) missing.push('un indice');
  if (!step.password?.trim()) missing.push('un mot de passe');
  return missing;
}

/** « [21,6] » ou « [-25,36] ». */
export const coords = (x, y) => (x === null || x === undefined || y === null || y === undefined ? '' : `[${x},${y}]`);

/** Lit « [21,6] », « 21, 6 » ou « -25 36 » : { x, y }, ou null si ce n'est pas une position. */
export function parseCoords(text) {
  const m = String(text ?? '').trim().match(/^\[?\s*(-?\d{1,3})\s*[,; ]\s*(-?\d{1,3})\s*\]?$/);
  return m ? { x: Number(m[1]), y: Number(m[2]) } : null;
}

// Les mots proposés par « Un autre » : des mots simples, faciles à dicter en jeu.
const WORDS = ['lanterne', 'boussole', 'parchemin', 'sablier', 'grimoire', 'plume', 'chandelle', 'clef', 'tonneau', 'miroir',
  'sceau', 'tambour', 'forge', 'cristal', 'ancre', 'corbeau', 'chaudron', 'bannière', 'carillon', 'pinceau', 'lierre', 'citrouille'];

/** Un mot de passe au hasard, différent de ceux déjà pris. */
export function suggestPassword(taken = [], random = Math.random) {
  const used = new Set(taken.map((t) => String(t ?? '').toLowerCase()));
  const free = WORDS.filter((w) => !used.has(w));
  const pool = free.length ? free : WORDS;
  const word = pool[Math.floor(random() * pool.length)];
  return word.charAt(0).toUpperCase() + word.slice(1);
}

/** Déplace l'élément `from` à `to` (glisser ou ▲▼), sans modifier la liste reçue. */
export function move(list, from, to) {
  if (from === to || from < 0 || to < 0 || from >= list.length || to >= list.length) return list;
  const out = [...list];
  const [item] = out.splice(from, 1);
  out.splice(to, 0, item);
  return out;
}

/** Ce que la course envoie pour enregistrer les étapes (PUT …/course/steps). */
export function stepsPayload(steps) {
  const text = (v) => (v && String(v).trim() ? String(v).trim() : null);
  return steps.map((s) => {
    const pos = parseCoords(s.coords);
    return {
      ...(s.id ? { id: s.id } : {}),
      characterName: (s.characterName ?? '').trim(),
      holderId: s.holderId ?? null,
      mapX: pos ? pos.x : null,
      mapY: pos ? pos.y : null,
      place: text(s.place),
      clue: text(s.clue),
      backupClue: text(s.backupClue),
      zone: text(s.zone),
      answer: text(s.answer),
      password: text(s.password),
    };
  });
}

/** Une étape de la régie en brouillon modifiable. */
export function stepDraft(step = {}) {
  return {
    id: step.id ?? null,
    key: step.id ? `s${step.id}` : `n${Math.random().toString(36).slice(2, 9)}`,
    characterName: step.characterName ?? '',
    holderId: step.holder?.userId ?? null,
    coords: coords(step.mapX, step.mapY),
    place: step.place ?? '',
    clue: step.clue ?? '',
    backupClue: step.backupClue ?? '',
    zone: step.zone ?? '',
    answer: step.answer ?? '',
    password: step.password ?? '',
  };
}

/** « 2 équipes », « 14 coureurs ». */
export function runnersText(n, team) {
  return team ? `${n} équipe${n > 1 ? 's' : ''}` : `${n} coureur${n > 1 ? 's' : ''}`;
}
