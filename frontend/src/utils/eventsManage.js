// La gestion des événements (spec 12, § 9.7) : de petites fonctions sans état, testées à part.
// Le serveur refait toutes les vérifications ; ici, on ne fait que remplir et relire les champs.
import { atText, momentPill, placeText } from './events';

const PARIS = 'Europe/Paris';

/** Les onglets de la gestion, dans l'ordre des maquettes Q5 et Q8 (course d'orientation). */
export const MANAGE_TABS = [
  { key: 'infos', label: 'Infos' },
  { key: 'sondage', label: 'Sondage de date' },
  { key: 'inscrits', label: 'Inscrits' },
  { key: 'parcours', label: 'Parcours', course: true },
  { key: 'equipes', label: 'Équipes', team: true },
  { key: 'direct', label: 'En direct', course: true },
  { key: 'cagnotte', label: 'Cagnotte' },
  { key: 'resultats', label: 'Résultats' },
];

/**
 * Les onglets d'un événement : « Équipes » seulement par équipes (lot 12.1), « Parcours » et « En
 * direct » seulement pour une course d'orientation (lot 12.2).
 */
export const manageTabs = (detail) => MANAGE_TABS.filter((t) => (!t.team || detail?.participation === 'TEAM')
  && (!t.course || detail?.type === 'ORIENTATION'));

/** La phrase d'aide de chaque type, sous le choix du type. */
export const TYPE_HELP = {
  QUIZ: 'Tu saisis le classement à la fin.',
  SKIN: 'Les membres déposent une capture, puis votent : le classement vient des votes.',
  TOURNOI: 'Tu saisis le classement final.',
  LOTO: 'Chaque inscrit déclare sa prospection ; la roue désigne le gagnant.',
  ORIENTATION: 'Des étapes à indices : un personnage par étape, tenu en jeu par un donneur.',
  AUTRE: 'Tu saisis le classement à la fin, ou pas de classement.',
};

/** Une date ISO en valeur de champ `datetime-local`, à l'heure de Paris (« 2027-01-16T21:00 »). */
export function parisInput(iso) {
  if (!iso) return '';
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-GB', {
    timeZone: PARIS, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
  }).formatToParts(new Date(iso)).map((p) => [p.type, p.value]));
  return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

/**
 * Une valeur `datetime-local` décalée de `minutes`, en heure murale (« 2027-01-16T22:00 »). Le
 * serveur lit une date sans fuseau à l'heure de Paris.
 */
export function addMinutes(local, minutes) {
  if (!local) return '';
  const [d, t] = local.split('T');
  const [y, mo, da] = d.split('-').map(Number);
  const [h, mi] = t.split(':').map(Number);
  const next = new Date(Date.UTC(y, mo - 1, da, h, mi) + minutes * 60000);
  const pad = (n) => String(n).padStart(2, '0');
  return `${next.getUTCFullYear()}-${pad(next.getUTCMonth() + 1)}-${pad(next.getUTCDate())}T${pad(next.getUTCHours())}:${pad(next.getUTCMinutes())}`;
}

/** La durée en minutes entre deux dates ISO ; 60 par défaut. */
export function durationOf(startsAt, endsAt) {
  if (!startsAt || !endsAt) return 60;
  return Math.max(15, Math.round((Date.parse(endsAt) - Date.parse(startsAt)) / 60000));
}

/** Les durées proposées, en minutes. */
export const DURATIONS = [30, 45, 60, 90, 120, 180, 240];
export const durationText = (m) => (m < 60 ? `${m} min` : `${Math.floor(m / 60)} h${m % 60 ? ` ${String(m % 60).padStart(2, '0')}` : ''}`);

/** Le formulaire Infos, rempli depuis le détail de gestion (ou vide pour un nouvel événement). */
export function infoForm(detail = null) {
  const raw = detail?.raw ?? {};
  return {
    title: detail?.title ?? '',
    type: detail?.type ?? 'QUIZ',
    theme: detail?.theme ?? '',
    // La vue d'illustration { kind, value, url, thumbUrl } : `value` part à l'enregistrement.
    illustration: detail?.illustration ?? null,
    startsAt: parisInput(detail?.startsAt),
    duration: durationOf(detail?.startsAt, detail?.endsAt),
    registrationClosesAt: parisInput(detail?.registrationClosesAt),
    skinVoteStartsAt: parisInput(detail?.skinVoteStartsAt),
    skinVoteEndsAt: parisInput(detail?.skinVoteEndsAt),
    resultsExpectedAt: parisInput(detail?.resultsExpectedAt),
    capacity: raw.capacity ?? null,
    location: detail?.location ?? '',
    description: detail?.description ?? '',
    hostUserId: raw.hostUserId ?? null,
    potGoalKamas: raw.potGoalKamas ?? null,
    skinVotesPerMember: raw.skinVotesPerMember ?? 3,
    lotoRangeMin: raw.lotoRangeMin ?? null,
    lotoRangeMax: raw.lotoRangeMax ?? null,
    countsForSeason: detail?.countsForSeason ?? true,
    announceDiscord: raw.announceDiscord ?? true,
    reminders: raw.reminders ?? true,
    // La participation (lot 12.1) : individuelle, ou par équipes libres ou tirées au sort.
    participation: raw.participation ?? 'INDIVIDUAL',
    teamFormation: raw.teamFormation ?? 'FREE',
    teamMin: raw.teamMin ?? 2,
    teamMax: raw.teamMax ?? 4,
  };
}

const orNull = (v) => (v === '' || v === undefined ? null : v);
const intOrNull = (v) => (v === '' || v === null || v === undefined || Number.isNaN(Number(v)) ? null : Math.trunc(Number(v)));

/**
 * Le corps de PUT /admin/events/{id} (ou de la création) depuis le formulaire. Un concours de skin
 * n'a pas de fin à part (c'est la fin du vote) ; les autres finissent après la durée prévue.
 */
export function infoPayload(form) {
  const skin = form.type === 'SKIN';
  const body = {
    title: form.title.trim(),
    type: form.type,
    theme: orNull(form.theme?.trim()),
    illustration: form.illustration?.value ?? null,
    startsAt: orNull(form.startsAt),
    registrationClosesAt: orNull(form.registrationClosesAt),
    resultsExpectedAt: orNull(form.resultsExpectedAt),
    capacity: skin ? null : intOrNull(form.capacity),
    location: orNull(form.location?.trim()),
    description: orNull(form.description?.trim()),
    hostUserId: form.hostUserId ?? null,
    potGoalKamas: intOrNull(form.potGoalKamas),
    countsForSeason: Boolean(form.countsForSeason),
    announceDiscord: Boolean(form.announceDiscord),
    reminders: Boolean(form.reminders),
    participation: form.participation === 'TEAM' ? 'TEAM' : 'INDIVIDUAL',
  };
  if (body.participation === 'TEAM') {
    body.teamFormation = form.teamFormation;
    body.teamMin = intOrNull(form.teamMin);
    body.teamMax = intOrNull(form.teamMax);
  }
  if (skin) {
    body.skinVoteStartsAt = orNull(form.skinVoteStartsAt);
    body.skinVoteEndsAt = orNull(form.skinVoteEndsAt);
    body.skinVotesPerMember = intOrNull(form.skinVotesPerMember) ?? 3;
  } else {
    body.endsAt = form.startsAt ? addMinutes(form.startsAt, Number(form.duration) || 60) : null;
  }
  return body;
}

/** La plage du loto a-t-elle changé ? (elle s'enregistre par sa propre route). */
export const rangeChanged = (form, detail) => intOrNull(form.lotoRangeMin) !== (detail?.raw?.lotoRangeMin ?? null)
  || intOrNull(form.lotoRangeMax) !== (detail?.raw?.lotoRangeMax ?? null);

/** Ce qui attend dans la liste de gauche : « Résultats », « Équipes à régler », « Sondage », sinon rien. */
export function pendingBadge(item) {
  if (item.pending?.results) return { label: 'Résultats', tone: 'red' };
  if (item.moment === 'DRAFT') return null;
  if (item.pending?.teams) return { label: 'Équipes à régler', tone: 'red' };
  if (item.pending?.poll) return { label: 'Sondage', tone: 'blue' };
  return null;
}

/** La petite ligne sous le titre, dans la liste de gauche. */
export function listLine(item, now = new Date()) {
  const pill = momentPill(item).label;
  switch (item.moment) {
    case 'OPEN':
    case 'REGISTRATION_CLOSED':
      if (item.participation === 'TEAM' && item.teamFormation === 'FREE') {
        return `${pill} · ${item.teamCount ?? 0} équipe${(item.teamCount ?? 0) > 1 ? 's' : ''}${item.capacity ? ` / ${item.capacity}` : ''}`;
      }
      return item.type === 'SKIN'
        ? `${pill} · ${item.registered} skin${item.registered > 1 ? 's' : ''}`
        : `${pill} · ${item.registered}${item.capacity ? ` / ${item.capacity}` : ''}`;
    case 'RESULTS_PENDING':
      return 'À clôturer';
    case 'POLL':
      return item.pollClosesAt ? `${pill} · jusqu’au ${atText(item.pollClosesAt, now)}` : pill;
    default:
      return pill;
  }
}

/** Les actions de l'onglet Infos selon le statut : { save, delete, openPoll, publish, cancel }. */
export function infoActions(detail) {
  const status = detail?.status ?? 'NEW';
  const editable = !['CLOSED', 'CANCELLED'].includes(status);
  return {
    save: editable,
    delete: status === 'DRAFT',
    openPoll: status === 'DRAFT' && detail?.type !== 'SKIN',
    publish: ['DRAFT', 'POLL'].includes(status),
    cancel: ['POLL', 'PUBLISHED'].includes(status),
  };
}

/** Les points d'une place (le barème vient du serveur ; `scoring` nul = pour le plaisir). */
export function pointsFor(place, scoring) {
  if (!scoring) return 0;
  return scoring.participation + (place ? (scoring.scale?.[place] ?? 0) : 0);
}

/** Les lignes éditables de l'onglet Résultats, depuis `resultsDraft`. */
export function resultRows(draft = []) {
  return draft.map((r) => ({
    userId: r.userId,
    person: r.person,
    place: r.place ?? null,
    kamasWon: r.kamasWon ?? r.proposedKamas ?? null,
    itemsWon: r.itemsWon ?? '',
    note: r.note ?? '',
    deliveredAt: r.deliveredAt ?? null,
    saved: r.kamasWon !== null && r.kamasWon !== undefined,
  }));
}

/** Les classés d'abord (par place), puis les présents non classés. */
export function sortRows(rows) {
  return [...rows].sort((a, b) => (a.place === null) - (b.place === null) || (a.place ?? 0) - (b.place ?? 0));
}

/**
 * Monter ou descendre un classé : il échange sa place avec son voisin (les ex æquo restent ex æquo
 * entre eux). Renvoie de nouvelles lignes.
 */
export function moveRow(rows, userId, delta) {
  const ranked = sortRows(rows).filter((r) => r.place !== null);
  const i = ranked.findIndex((r) => r.userId === userId);
  const j = i + delta;
  if (i < 0 || j < 0 || j >= ranked.length) return rows;
  const a = ranked[i];
  const b = ranked[j];
  return rows.map((r) => {
    if (r.userId === a.userId) return { ...r, place: b.place };
    if (r.userId === b.userId) return { ...r, place: a.place };
    return r;
  });
}

/** Le corps de PUT /results : tous les présents, classés ou non. */
export function resultsPayload(rows) {
  return rows.map((r) => ({
    userId: r.userId,
    place: r.place === '' || r.place === null ? null : Number(r.place),
    kamasWon: r.kamasWon === '' || r.kamasWon === null ? null : Math.trunc(Number(r.kamasWon)),
    itemsWon: r.itemsWon?.trim() || null,
    note: r.note?.trim() || null,
  }));
}

/** Les places en double ou hors 1 à 10 : le message à montrer avant d'envoyer (le serveur revérifie). */
export function placesProblem(rows) {
  const places = rows.map((r) => r.place).filter((p) => p !== null && p !== '');
  if (places.some((p) => !Number.isInteger(Number(p)) || Number(p) < 1 || Number(p) > 10)) return 'Une place va de 1 à 10.';
  // Comme le serveur : des ex æquo sautent les places suivantes (deux 2ᵉ, puis un 4ᵉ).
  const counts = {};
  places.forEach((p) => { counts[Number(p)] = (counts[Number(p)] ?? 0) + 1; });
  const ordinal = (n) => (n === 1 ? '1ʳᵉ' : `${n}ᵉ`);
  let expected = 1;
  for (const place of Object.keys(counts).map(Number).sort((a, b) => a - b)) {
    if (place < expected) return `La ${ordinal(place)} place ne peut pas exister : la place d’avant est partagée.`;
    if (place > expected) return `Il manque la ${ordinal(expected)} place.`;
    expected = place + counts[place];
  }
  return null;
}

/** Une ligne de l'historique de la cagnotte : « 3 000 000 → 6 500 000 », etc. */
export function potHistoryLine(u, fmt) {
  const items = u.items && u.items !== u.previousItems ? ` · objets : ${u.items}` : '';
  return `${fmt(u.previousKamas ?? 0)} → ${fmt(u.kamas)}${items}`;
}

/** La répartition par défaut proposée selon le type (le serveur garde la sienne si on n'envoie rien). */
export function prizesText(prizes = []) {
  return prizes.map((p) => `${placeText(p.place)} : ${p.percent} %`).join(' · ');
}

/** Les réponses du sondage : la part de « oui » sur toutes les réponses, pour la barre. */
export function slotShare(slot) {
  const c = slot.counts ?? {};
  const total = (c.YES ?? 0) + (c.MAYBE ?? 0) + (c.NO ?? 0);
  return total ? Math.round(((c.YES ?? 0) / total) * 100) : 0;
}

/**
 * Les gains proposés selon les places (règle du serveur, EventScoring::prizeShares) : des ex æquo
 * partagent les parts des places qu'ils occupent, arrondi au millier. `prizes` : [{ place, percent }].
 */
export function prizeShares(potKamas, prizes, rows) {
  const byPlace = Object.fromEntries(prizes.map((p) => [p.place, p.percent]));
  const counts = {};
  rows.forEach((r) => { if (r.place) counts[r.place] = (counts[r.place] ?? 0) + 1; });
  return Object.fromEntries(rows.map((r) => {
    if (!r.place) return [r.userId, null];
    let percent = 0;
    for (let p = r.place; p < r.place + counts[r.place]; p += 1) percent += byPlace[p] ?? 0;
    return [r.userId, percent > 0 ? Math.round((potKamas * percent) / (100 * counts[r.place]) / 1000) * 1000 : null];
  }));
}

/** L'ordre de la liste de gauche : ce qui attend une action d'abord, les terminés à la fin. */
const LIST_ORDER = ['RESULTS_PENDING', 'LIVE', 'POLL', 'REGISTRATION_CLOSED', 'OPEN', 'DRAFT', 'DONE', 'CANCELLED'];
export function sortManageList(items = []) {
  const rank = (i) => {
    const r = LIST_ORDER.indexOf(i.moment);
    return r < 0 ? LIST_ORDER.length : r;
  };
  const time = (i) => Date.parse(i.startsAt ?? i.dates?.startsAt ?? '') || 0;
  return [...items].sort((a, b) => rank(a) - rank(b)
    // À venir : le plus proche d'abord ; terminés et annulés : le plus récent d'abord.
    || (['DONE', 'CANCELLED'].includes(a.moment) ? time(b) - time(a) : time(a) - time(b))
    || b.id - a.id);
}
