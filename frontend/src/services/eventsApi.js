import axios from '@/config/axios';

// Les événements de guilde (lot 12, spec 12 § 8), côté membres. Les droits sont vérifiés par le
// serveur (ROLE_USER ; EVENT_MANAGE pour /admin/events, voir la page de gestion) : ces appels ne
// font que choisir l'adresse. Les actions sur un événement renvoient son détail à jour.
const API_URL = import.meta.env.VITE_API_URL;

const get = (path, params) => axios.get(`${API_URL}${path}`, { params }).then((r) => r.data);
const post = (path, body) => axios.post(`${API_URL}${path}`, body).then((r) => r.data);
const patch = (path, body) => axios.patch(`${API_URL}${path}`, body).then((r) => r.data);
const put = (path, body) => axios.put(`${API_URL}${path}`, body).then((r) => r.data);
const del = (path) => axios.delete(`${API_URL}${path}`).then((r) => r.data);

export const events = {
  /** Sans groupe : { counts, laurels, upcoming, live, done (les 3 derniers) }. */
  overview: () => get('/events'),
  /** Un groupe (upcoming, live, done) ; « done » est paginé : { counts, group, page, pages, items, laurels }. */
  group: (group, page = 1) => get('/events', { group, page }),
  /** L'accueil : { event, actions, laurels }. */
  next: () => get('/events/next'),
  detail: (slug) => get(`/events/${slug}`),
  register: (slug, prospection = null) => post(`/events/${slug}/registration`, prospection === null ? {} : { prospection }),
  updateProspection: (slug, prospection) => patch(`/events/${slug}/registration`, { prospection }),
  withdraw: (slug) => del(`/events/${slug}/registration`),
  /** answer : YES, MAYBE, NO ou null (retirer ma réponse). */
  answerPoll: (slug, slotId, answer) => put(`/events/${slug}/poll/${slotId}`, { answer }),
  draws: (slug) => get(`/events/${slug}/draws`),
  /** Le fichier agenda : l'API demande le jeton, il est donc lu puis proposé au téléchargement. */
  async calendar(slug) {
    const r = await axios.get(`${API_URL}/events/${slug}.ics`, { responseType: 'blob' });
    return r.data;
  },
  /** { season: 2026 | 'all' } : { season, seasons, scale, participation, events, rows, me, laurels }. */
  ranking: (season) => get('/events/ranking', season ? { season } : undefined),
  /**
   * Pour le profil : { season, standing, allTime, upcoming, history }. Sans argument, les miens ;
   * { character } pour le profil d'un membre (son personnage principal).
   */
  history: (who = {}) => get('/events/history', who.character ? { character: who.character } : undefined),
};

/**
 * Les équipes, côté membres (lot 12.1, spec 12.1 § 8). Le serveur vérifie le capitaine, l'invité
 * et le personnage principal ; chaque action renvoie le détail de l'événement à jour.
 */
const slugTeams = (slug) => `/events/${slug}/teams`;
export const teams = {
  create: (slug, name, prospection = null) => post(slugTeams(slug), { name: name || null, ...(prospection === null ? {} : { prospection }) }),
  update: (slug, teamId, data) => patch(`${slugTeams(slug)}/${teamId}`, data),
  join: (slug, teamId, prospection = null) => post(`${slugTeams(slug)}/${teamId}/join`, prospection === null ? {} : { prospection }),
  /** Le capitaine : { items: [{ userId, pseudo, class, invited }] }. */
  invitable: (slug, q) => get(`${slugTeams(slug)}/invitable`, { q }),
  invite: (slug, teamId, userId) => post(`${slugTeams(slug)}/${teamId}/invites`, { userId }),
  cancelInvite: (slug, teamId, inviteId) => del(`${slugTeams(slug)}/${teamId}/invites/${inviteId}`),
  accept: (slug, inviteId, prospection = null) => post(`/events/${slug}/invites/${inviteId}/accept`, prospection === null ? {} : { prospection }),
  refuse: (slug, inviteId) => post(`/events/${slug}/invites/${inviteId}/refuse`, {}),
  passCaptain: (slug, teamId, userId) => put(`${slugTeams(slug)}/${teamId}/captain`, { userId }),
  /** Le capitaine retire un membre ; avec son propre identifiant : quitter l'équipe. */
  removeMember: (slug, teamId, userId) => del(`${slugTeams(slug)}/${teamId}/members/${userId}`),
};

export const skins = {
  list: (slug) => get(`/events/${slug}/skins`),
  /** Dépôt ou remplacement (multipart : image, title). */
  submit(slug, file, title) {
    const form = new FormData();
    form.append('image', file);
    if (title) form.append('title', title);
    return axios.post(`${API_URL}/events/${slug}/skins`, form).then((r) => r.data);
  },
  withdraw: (slug) => del(`/events/${slug}/skins/mine`),
  vote: (slug, entryId) => put(`/events/${slug}/skins/${entryId}/vote`, {}),
  unvote: (slug, entryId) => del(`/events/${slug}/skins/${entryId}/vote`),
};

export const typePolls = {
  current: () => get('/events/type-polls/current'),
  vote: (id, optionId) => put(`/events/type-polls/${id}/vote`, { optionId }),
  idea: (text) => post('/events/ideas', { text }),
};

/** Pour le tirage du loto par l'animateur (le serveur vérifie EVENT_MANAGE). */
export const adminDraws = {
  record: (eventId, number) => post(`/admin/events/${eventId}/draws`, { number }),
};

/**
 * La gestion (/evenements/gestion, spec 12 § 9.7) : le serveur vérifie EVENT_MANAGE à chaque appel.
 * Chaque action sur un événement renvoie son détail de gestion à jour.
 */
const ev = (id) => `/admin/events/${id}`;
export const adminEvents = {
  /** { items (avec pending), ideasUnseen, typePoll }. */
  list: () => get('/admin/events'),
  detail: (id) => get(ev(id)),
  create: (data) => post('/admin/events', data),
  update: (id, data) => put(ev(id), data),
  remove: (id) => del(ev(id)),
  publish: (id) => post(`${ev(id)}/publish`, {}),
  cancel: (id, reason) => post(`${ev(id)}/cancel`, { reason }),
  members: () => get('/admin/events/members'),
  illustrations: () => get('/admin/events/illustrations'),
  /** Une image envoyée : { illustration: 'media:…', url, thumbUrl, width, height }. */
  upload(file) {
    const form = new FormData();
    form.append('image', file);
    return axios.post(`${API_URL}/admin/media`, form).then((r) => r.data);
  },
  // Le sondage de date
  openPoll: (id, pollClosesAt) => post(`${ev(id)}/open-poll`, { pollClosesAt }),
  addSlot: (id, startsAt) => post(`${ev(id)}/poll-slots`, { startsAt }),
  moveSlot: (id, slotId, startsAt) => put(`${ev(id)}/poll-slots/${slotId}`, { startsAt }),
  removeSlot: (id, slotId) => del(`${ev(id)}/poll-slots/${slotId}`),
  remindPoll: (id) => post(`${ev(id)}/poll/remind`, {}),
  chooseSlot: (id, slotId, data = {}) => post(`${ev(id)}/poll/choose/${slotId}`, data),
  // Les inscrits
  register: (id, userId, prospection = null) => post(`${ev(id)}/registrations`, prospection === null ? { userId } : { userId, prospection }),
  unregister: (id, userId) => del(`${ev(id)}/registrations/${userId}`),
  setPresent: (id, userId, present) => put(`${ev(id)}/registrations/${userId}/present`, { present }),
  judgeSkin: (id, entryId, data) => put(`${ev(id)}/skins/${entryId}`, data),
  lotoRange: (id, min, max) => put(`${ev(id)}/loto/range`, { min, max }),
  // Les équipes (lot 12.1) : chaque action renvoie le détail de gestion à jour.
  /** Inscrire en équipes libres : dans `teamId`, ou dans une nouvelle équipe (`teamName`). */
  registerInTeam: (id, userId, teamId, teamName = null, prospection = null) => post(`${ev(id)}/registrations`, {
    userId, ...(teamId ? { teamId } : { teamName: teamName || null }), ...(prospection === null ? {} : { prospection }),
  }),
  createTeam: (id, name, userIds) => post(`${ev(id)}/teams`, { name: name || null, userIds }),
  updateTeam: (id, teamId, data) => patch(`${ev(id)}/teams/${teamId}`, data),
  dissolveTeam: (id, teamId) => del(`${ev(id)}/teams/${teamId}`),
  composeTeam: (id, teamId, userIds) => put(`${ev(id)}/teams/${teamId}/members`, { userIds }),
  /** Le tirage : le détail, plus `short` (les équipes sous le minimum). */
  drawTeams: (id) => post(`${ev(id)}/teams/draw`, {}),
  announceTeams: (id) => post(`${ev(id)}/teams/announce`, {}),
  // La cagnotte
  /** `itemList` : [{ id, quantity }] pour un objet du jeu, [{ name, quantity }] pour un lot libre. */
  pot: (id, kamas, itemList, note) => put(`${ev(id)}/pot`, { kamas, itemList, note }),
  items: (q) => get(`/admin/events/items?q=${encodeURIComponent(q)}`),
  prizes: (id, prizes) => put(`${ev(id)}/prizes`, { prizes }),
  // Les résultats
  results: (id, results) => put(`${ev(id)}/results`, { results }),
  delivered: (id, userId, delivered) => put(`${ev(id)}/results/${userId}/delivered`, { delivered }),
  close: (id) => post(`${ev(id)}/close`, {}),
  reopen: (id) => post(`${ev(id)}/reopen`, {}),
  // Le vote du prochain type et les idées
  createTypePoll: (data) => post('/admin/events/type-poll', data),
  updateTypePoll: (id, data) => put(`/admin/events/type-polls/${id}`, data),
  ideas: () => get('/admin/events/ideas'),
  ideasSeen: () => post('/admin/events/ideas/seen', {}),
};

// La course d'orientation (lot 12.2, spec 12.2 § 4). Les vues en direct passent par `live()`.
const slugCourse = (slug) => `/events/${slug}/course`;
export const course = {
  view: (slug) => get(slugCourse(slug)),
  mine: (slug) => get(`${slugCourse(slug)}/mine`),
  code: (slug, code) => post(`${slugCourse(slug)}/mine/code`, { code }),
  backup: (slug) => post(`${slugCourse(slug)}/mine/backup`, {}),
  zone: (slug) => post(`${slugCourse(slug)}/mine/zone`, {}),
  abandon: (slug) => post(`${slugCourse(slug)}/mine/abandon`, {}),
  offerHelp: (slug) => post(`/events/${slug}/helpers`, {}),
  withdrawHelp: (slug) => del(`/events/${slug}/helpers`),
  station: (slug) => get(`${slugCourse(slug)}/station`),
  validateAtStation: (slug, stepId, runnerId) => post(`${slugCourse(slug)}/station/${stepId}/runners/${runnerId}/validate`, {}),
};

const adminCourseBase = (id) => `${ev(id)}/course`;
export const adminCourse = {
  view: (id) => get(adminCourseBase(id)),
  settings: (id, data) => put(`${adminCourseBase(id)}/settings`, data),
  steps: (id, steps) => put(`${adminCourseBase(id)}/steps`, { steps }),
  start: (id) => post(`${adminCourseBase(id)}/start`, {}),
  validate: (id, runnerId) => post(`${adminCourseBase(id)}/runners/${runnerId}/validate`, {}),
  cancel: (id, runnerId) => del(`${adminCourseBase(id)}/runners/${runnerId}/validate/last`),
  abandon: (id, runnerId) => post(`${adminCourseBase(id)}/runners/${runnerId}/abandon`, {}),
  message: (id, text) => post(`${adminCourseBase(id)}/message`, { text }),
  finish: (id) => post(`${adminCourseBase(id)}/finish`, {}),
  ending: (id, data) => put(`${adminCourseBase(id)}/end-message`, data),
};

/**
 * Une vue en direct (spec 12.2 § 4) : `If-None-Match` avec l'ETag reçu, et 304 quand rien n'a
 * changé (`data` vaut alors null). Le chemin est celui de l'API, sans son préfixe.
 */
export function live(path, etag = null) {
  return axios.get(`${API_URL}${path}`, {
    headers: etag ? { 'If-None-Match': etag } : {},
    validateStatus: (status) => (status >= 200 && status < 300) || status === 304,
  }).then((r) => ({ status: r.status, data: r.status === 304 ? null : r.data, etag: r.headers?.etag ?? null }));
}

/** Le message d'erreur de l'API ({ error: code, message }), ou un message par défaut. */
export function eventsError(error, fallback = 'Une erreur est survenue. Réessaie dans un instant.') {
  if (!error?.response) return 'Le serveur ne répond pas. Vérifie ta connexion et réessaie.';
  const data = error.response.data || {};
  if (error.response.status === 404) return data.message || 'Cet événement n’existe pas, ou plus.';
  return data.message || fallback;
}
