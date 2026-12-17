// Les événements de guilde (lot 12, spec 12) : vocabulaire, dates de Paris et mises en forme,
// sans état. Tout ce qui compte (moment, droits, points, gagnants) vient du serveur : ici, on ne
// fait qu'afficher.

const PARIS = 'Europe/Paris';

/** Les types (§ 2), avec leur pictogramme (EventTypeIcon). */
export const EVENT_TYPES = {
  QUIZ: { label: 'Quiz', glyph: 'book' },
  SKIN: { label: 'Concours de skin', glyph: 'brush' },
  TOURNOI: { label: 'Tournoi', glyph: 'swords' },
  LOTO: { label: 'Loto Skeunk', glyph: 'wheel' },
  ORIENTATION: { label: 'Course d’orientation', glyph: 'compass' },
  AUTRE: { label: 'Autre', glyph: 'star' },
};

export const typeLabel = (type) => EVENT_TYPES[type]?.label ?? 'Événement';
export const typeGlyph = (type) => EVENT_TYPES[type]?.glyph ?? 'star';

/**
 * Le moment d'un événement (calculé par le serveur) : sa pastille. `tone` choisit la couleur de
 * la pastille (MomentPill), toujours accompagnée du texte.
 */
const MOMENTS = {
  DRAFT: { label: 'Brouillon', tone: 'muted' },
  POLL: { label: 'Sondage de date', tone: 'blue' },
  OPEN: { label: 'Inscriptions ouvertes', tone: 'green' },
  REGISTRATION_CLOSED: { label: 'Inscriptions closes', tone: 'soft' },
  LIVE: { label: 'En cours', tone: 'gold' },
  RESULTS_PENDING: { label: 'Résultats à venir', tone: 'gold' },
  DONE: { label: 'Terminé', tone: 'muted' },
  CANCELLED: { label: 'Annulé', tone: 'red' },
};

/** La pastille d'un événement : { label, tone }. Un concours en vote dit « En cours · vote ». */
export function momentPill(event) {
  const base = MOMENTS[event?.moment] ?? MOMENTS.DONE;
  if (inSkinVote(event)) return { label: 'En cours · vote', tone: 'gold' };
  if (event?.type === 'SKIN' && event.moment === 'OPEN') return { label: 'Dépôt ouvert', tone: 'green' };
  return base;
}

/** Vrai pendant le vote d'un concours de skin (le moment « en cours » du serveur). */
export const inSkinVote = (event) => event?.type === 'SKIN' && event.moment === 'LIVE';

/** Les filtres de la page (§ 9.1) : clé du filtre → groupe de l'API (null : tous). */
export const FILTERS = [
  { key: 'tous', label: 'Tous', group: null },
  { key: 'a-venir', label: 'À venir', group: 'upcoming' },
  { key: 'en-cours', label: 'En cours', group: 'live' },
  { key: 'termines', label: 'Terminés', group: 'done' },
];

// ── Les dates, toujours à l'heure de Paris ─────────────────────────────────────────────────────

function parts(iso) {
  const date = iso instanceof Date ? iso : new Date(iso);
  return Object.fromEntries(new Intl.DateTimeFormat('fr-FR', {
    timeZone: PARIS, weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
  }).formatToParts(date).map((p) => [p.type, p.value]));
}

/** « 21 h », « 18 h 30 ». */
export function hourText(iso) {
  if (!iso) return '';
  const p = parts(iso);
  const h = Number(p.hour);
  return p.minute === '00' ? `${h} h` : `${h} h ${p.minute}`;
}

/** « dimanche 20 décembre », avec l'année seulement si elle n'est pas celle de `now`. */
export function dayText(iso, now = new Date()) {
  if (!iso) return '';
  const p = parts(iso);
  const day = p.day === '1' ? '1ᵉʳ' : p.day;
  const year = Number(p.year) !== Number(parts(now).year) ? ` ${p.year}` : '';
  return `${p.weekday} ${day} ${p.month}${year}`;
}

/** « Dimanche 20 décembre · 21 h » (majuscule au début). */
export function whenText(iso, now = new Date()) {
  if (!iso) return 'Date à choisir';
  const text = `${dayText(iso, now)} · ${hourText(iso)}`;
  return text.charAt(0).toUpperCase() + text.slice(1);
}

/** « samedi 19 décembre à 18 h 30 ». */
export const atText = (iso, now = new Date()) => (iso ? `${dayText(iso, now)} à ${hourText(iso)}` : '');

/** « 20 déc. » (courte, pour les colonnes du classement). */
export function shortDay(iso) {
  if (!iso) return '';
  return new Intl.DateTimeFormat('fr-FR', { timeZone: PARIS, day: 'numeric', month: 'short' }).format(new Date(iso));
}

/**
 * Le compte à rebours jusqu'à `iso` : { days, hours, minutes, total } (en ms, jamais négatif).
 * `null` sans date.
 */
export function countdown(iso, now = new Date()) {
  if (!iso) return null;
  const total = Math.max(0, Date.parse(iso) - now.getTime());
  const minutes = Math.floor(total / 60000);
  return { days: Math.floor(minutes / 1440), hours: Math.floor((minutes % 1440) / 60), minutes: minutes % 60, total };
}

/** « 3 j 06 h », « 2 h 15 min », « 12 min » : le compte à rebours en une ligne. */
export function countdownText(iso, now = new Date()) {
  const c = countdown(iso, now);
  if (!c) return '';
  if (c.total === 0) return 'maintenant';
  if (c.days > 0) return `${c.days} j ${String(c.hours).padStart(2, '0')} h`;
  if (c.hours > 0) return `${c.hours} h ${String(c.minutes).padStart(2, '0')} min`;
  return `${Math.max(1, c.minutes)} min`;
}

// ── Les nombres ────────────────────────────────────────────────────────────────────────────────

/** « 6 500 000 » (espace fine insécable). */
export function kamas(n) {
  if (n === null || n === undefined || Number.isNaN(Number(n))) return '—';
  return Number(n).toLocaleString('fr-FR').replace(/\s/g, ' ');
}

/** « 1ᵉʳ », « 2ᵉ ». */
export const placeText = (place) => (place === 1 ? '1ᵉʳ' : `${place}ᵉ`);

/** « 1 inscrit », « 11 inscrits sur 20 places ». */
export function registeredText(registered, capacity = null) {
  const base = `${registered} inscrit${registered > 1 ? 's' : ''}`;
  return capacity ? `${base} sur ${capacity} place${capacity > 1 ? 's' : ''}` : base;
}

/** « + 2 objets » : les objets de la cagnotte (texte libre de l'animateur, une ligne par objet). */
export function potItemsCount(items) {
  if (!items) return 0;
  return String(items).split(/\n|,/).map((s) => s.trim()).filter(Boolean).length;
}

/** Le nombre d'objets de la cagnotte, quantités comprises (« 3 × Coiffe » compte pour 3). */
export function potItemsTotal(pot) {
  if (Array.isArray(pot?.itemList)) return pot.itemList.reduce((sum, i) => sum + (i.quantity || 1), 0);
  return potItemsCount(pot?.items);
}

/** La part de l'objectif atteinte, de 0 à 100 (null sans objectif). */
export function potProgress(pot) {
  if (!pot?.goal) return null;
  return Math.min(100, Math.round(((pot.kamas ?? 0) / pot.goal) * 100));
}

// ── Les cartes ─────────────────────────────────────────────────────────────────────────────────

/** La ligne de date d'une carte (§ 9.1). */
export function cardDateLine(event, now = new Date()) {
  if (event.moment === 'CANCELLED') return event.startsAt ? `Prévu ${atText(event.startsAt, now)}` : 'Annulé';
  if (event.moment === 'POLL') return 'Date à choisir';
  if (inSkinVote(event)) return `Vote jusqu’au ${atText(event.skinVoteEndsAt, now)}`;
  if (event.moment === 'DONE') return `Terminé le ${dayText(event.endsAt ?? event.startsAt, now)}`;
  if (event.moment === 'RESULTS_PENDING') return `Joué le ${dayText(event.startsAt, now)}`;
  return whenText(event.startsAt, now);
}

/** La ligne d'état d'une carte : ce qui se passe ou ce qui attend le membre. */
export function cardStateLine(event, now = new Date()) {
  switch (event.moment) {
    case 'POLL':
      return event.pollClosesAt ? `Sondage jusqu’au ${atText(event.pollClosesAt, now)}` : 'Donne tes disponibilités';
    case 'OPEN':
      if (event.myRegistration === 'REGISTERED') return event.type === 'SKIN' ? 'Ton skin est déposé' : 'Tu es inscrit';
      if (event.myRegistration === 'WAITLIST') return 'Tu es sur la liste d’attente';
      return event.registrationClosesAt ? `Clôture ${atText(event.registrationClosesAt, now)}` : 'Inscriptions ouvertes';
    case 'REGISTRATION_CLOSED':
      return event.myRegistration === 'REGISTERED' ? 'Tu es inscrit' : 'Inscriptions closes';
    case 'LIVE':
      return event.type === 'SKIN' ? `${event.registered} skin${event.registered > 1 ? 's' : ''} en lice · vote en cours` : 'C’est maintenant';
    case 'RESULTS_PENDING':
      return 'L’animateur prépare le classement';
    case 'CANCELLED':
      return event.cancelReason ? `Annulé : ${event.cancelReason}` : 'Annulé';
    default:
      return `${event.registered} participant${event.registered > 1 ? 's' : ''}`;
  }
}

/** Le nombre affiché en bas à droite d'une carte. */
export function cardCountLine(event) {
  if (event.moment === 'POLL') return 'Inscriptions après le sondage';
  const word = event.type === 'SKIN' ? 'participant' : 'inscrit';
  const people = `${event.registered} ${word}${event.registered > 1 ? 's' : ''}`;
  // Équipes libres (lot 12.1) : les places comptent les équipes.
  if (event.participation === 'TEAM' && event.teamFormation === 'FREE' && event.teamCount !== null && event.teamCount !== undefined) {
    return `${event.teamCount} équipe${event.teamCount > 1 ? 's' : ''} · ${people}`;
  }
  return people;
}

/** Le gagnant d'un terminé : « Kaelith », « Kaelith et Vorgan ». */
export function winnersText(winners = []) {
  const names = winners.map((w) => w.pseudo);
  if (names.length <= 1) return names[0] ?? '';
  return `${names.slice(0, -1).join(', ')} et ${names[names.length - 1]}`;
}

/** Le laurier (gagnant d'un événement depuis 30 jours) : `laurels` vient de l'API. */
export const hasLaurel = (laurels, userId) => Array.isArray(laurels) && userId != null && laurels.includes(userId);

// ── Le classement ──────────────────────────────────────────────────────────────────────────────

/**
 * La case d'un membre pour un événement (§ 9.5) : { kind, text }.
 * kind : gold, silver, bronze, points, absent, upcoming.
 */
export function rankingCell(row, event) {
  if (!event.done) return { kind: 'upcoming', text: '' };
  const cell = row.cells?.[event.id] ?? row.cells?.[String(event.id)];
  if (!cell) return { kind: 'absent', text: '·' };
  const medal = { 1: 'gold', 2: 'silver', 3: 'bronze' }[cell.place];
  return { kind: medal ?? 'points', text: String(cell.points), place: cell.place ?? null };
}

/** « 2 victoires · 4 participations » (ligne sous un pseudo). */
export function seasonLine(row) {
  const bits = [];
  if (row.wins) bits.push(`${row.wins} victoire${row.wins > 1 ? 's' : ''}`);
  else if (row.podiums) bits.push(`${row.podiums} podium${row.podiums > 1 ? 's' : ''}`);
  bits.push(`${row.participations} participation${row.participations > 1 ? 's' : ''}`);
  return bits.join(' · ');
}

/** Les onglets du classement : une saison par année, puis « Tous les temps » (clé `all`). */
export function seasonTabs(seasons = []) {
  return [...seasons.map((s) => ({ key: String(s), label: `Saison ${s}` })), { key: 'all', label: 'Tous les temps' }];
}

/** Le nombre de participations qui vaut le titre « Fidèle des événements » (spec 12, § 13). */
export const FAITHFUL_MIN = 8;

/**
 * « Ma saison » (§ 9.5) : ma place, l'écart avec le rang au-dessus, mes événements joués sur les
 * clôturés, ma meilleure place et mes gains. `null` si je ne suis pas classé.
 */
export function mySeason(ranking) {
  const me = ranking?.me;
  if (!me) return null;
  const rows = ranking.rows ?? [];
  const above = rows.filter((r) => r.rank < me.rank).at(-1) ?? null;
  let gap = 'en tête';
  if (above) {
    const diff = above.points - me.points;
    gap = diff === 0 ? `à égalité de points avec le ${placeText(above.rank)}` : `${diff} de moins que le ${placeText(above.rank)}`;
  }
  const events = ranking.events ?? [];
  let best = null;
  for (const e of events) {
    const cell = me.cells?.[e.id] ?? me.cells?.[String(e.id)];
    if (cell?.place && (!best || cell.place < best.place)) best = { place: cell.place, title: e.title };
  }
  return {
    rank: me.rank,
    points: me.points,
    gap,
    played: me.participations,
    closed: events.filter((e) => e.done).length,
    best: best ? `${placeText(best.place)} à « ${best.title} »` : null,
    kamas: me.kamas > 0 ? `${kamas(me.kamas)} kamas` : 'aucun pour l’instant',
    toFaithful: Math.max(0, FAITHFUL_MIN - me.participations),
  };
}

// ── L'accueil ──────────────────────────────────────────────────────────────────────────────────

/** Le petit compte à rebours de la carte de l'accueil : « clôture dans 3 j 06 h », « dans 2 h 15 min ». */
export function homeCountdown(event, now = new Date()) {
  if (!event) return '';
  switch (event.moment) {
    case 'POLL':
      return event.pollClosesAt ? `sondage clos dans ${countdownText(event.pollClosesAt, now)}` : 'date à choisir';
    case 'OPEN':
      return event.registrationClosesAt ? `clôture dans ${countdownText(event.registrationClosesAt, now)}` : 'inscriptions ouvertes';
    case 'LIVE':
      return inSkinVote(event) ? `vote clos dans ${countdownText(event.skinVoteEndsAt, now)}` : 'c’est maintenant';
    case 'RESULTS_PENDING':
      return 'résultats à venir';
    default:
      return event.startsAt ? `dans ${countdownText(event.startsAt, now)}` : '';
  }
}

/** Une ligne d'action de la carte de l'accueil (§ 9.6) : { text, cta }. `action` : { kind, slug, type, title, deadline, remaining? }. */
export function actionLine(action, now = new Date()) {
  switch (action.kind) {
    case 'vote':
      return { text: `Vote ouvert : il te reste ${action.remaining} vote${action.remaining > 1 ? 's' : ''}`, cta: 'Voter' };
    case 'poll':
      return { text: 'Donne tes disponibilités', cta: 'Répondre' };
    case 'skin':
      return { text: `Dépôt des skins jusqu’au ${atText(action.deadline, now)}`, cta: 'Déposer' };
    default:
      return { text: `Les inscriptions ferment ${atText(action.deadline, now)}`, cta: 'M’inscrire' };
  }
}

// ── Le loto ────────────────────────────────────────────────────────────────────────────────────

/** Les nombres encore sur la roue : la plage, moins les nombres déjà sortis. */
export function lotoNumbers(range, draws = []) {
  if (!range || range.max < range.min) return [];
  const out = new Set(draws.map((d) => d.number));
  const list = [];
  for (let n = range.min; n <= range.max; n += 1) if (!out.has(n)) list.push(n);
  return list;
}

/** La phrase d'un tirage : « Tiré : 318. Personne n'a cette prospection. » ou les gagnants. */
export function drawLine(draw) {
  if (!draw.winners?.length) return `Tiré : ${draw.number}. Personne n’a cette prospection.`;
  return `Tiré : ${draw.number}. ${winnersText(draw.winners)} ${draw.winners.length > 1 ? 'gagnent' : 'gagne'} !`;
}

// ── Les images envoyées ────────────────────────────────────────────────────────────────────────

/**
 * L'adresse d'une image servie par l'API (/media/…) : relative si l'API n'a pas d'adresse
 * publique configurée, elle est alors préfixée par celle du front (VITE_API_URL).
 */
export function mediaUrl(url, base = import.meta.env.VITE_API_URL || '') {
  if (!url) return null;
  return url.startsWith('/media/') ? `${base}${url}` : url;
}
