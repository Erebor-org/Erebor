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

/** Le message d'erreur de l'API ({ error: code, message }), ou un message par défaut. */
export function eventsError(error, fallback = 'Une erreur est survenue. Réessaie dans un instant.') {
  if (!error?.response) return 'Le serveur ne répond pas. Vérifie ta connexion et réessaie.';
  const data = error.response.data || {};
  if (error.response.status === 404) return data.message || 'Cet événement n’existe pas, ou plus.';
  return data.message || fallback;
}
