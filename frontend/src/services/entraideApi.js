import axios from '@/config/axios';

// L'entraide (lot 09) : demandes, inscriptions, annuaire, notifications du site. Les droits
// sont vérifiés par le serveur (ROLE_USER, auteur, table ronde) : ces appels ne font que
// choisir l'adresse. Toutes les actions sur une demande renvoient son détail à jour.
const API_URL = import.meta.env.VITE_API_URL;

const get = (path, params) => axios.get(`${API_URL}${path}`, { params }).then((r) => r.data);
const post = (path, body) => axios.post(`${API_URL}${path}`, body).then((r) => r.data);
const patch = (path, body) => axios.patch(`${API_URL}${path}`, body).then((r) => r.data);
const put = (path, body) => axios.put(`${API_URL}${path}`, body).then((r) => r.data);

export const helpRequests = {
  /** Le tableau : { type?, when: ALL|TODAY|WEEK|ASAP, match?: 1, q? }. */
  board: (filters = {}) => get('/help-requests', filters),
  create: (body) => post('/help-requests', body),
  /** L'aperçu de l'assistant : { matching, names, slot: { day, slot, count, names } | null }. */
  preview: (body) => post('/help-requests/preview', body),
  detail: (id) => get(`/help-requests/${id}`),
  update: (id, body) => patch(`/help-requests/${id}`, body),
  close: (id) => post(`/help-requests/${id}/close`),
  /** { characterType: character|mule, characterId, message? } */
  join: (id, body) => post(`/help-requests/${id}/join`, body),
  leave: (id) => post(`/help-requests/${id}/leave`),
  /** decision : accept, refuse ou remove. */
  decide: (id, userId, decision) => post(`/help-requests/${id}/members/${userId}/${decision}`),
  invite: (id, userId, message = null) => post(`/help-requests/${id}/invite`, { userId, message }),
  acceptInvitation: (id, body) => post(`/help-requests/${id}/invitation/accept`, body),
  declineInvitation: (id) => post(`/help-requests/${id}/invitation/decline`),
};

export const myEntraide = {
  /** { mine, joined, invitations, done } */
  requests: () => get('/me/help-requests'),
  /** { matching, toValidate, invitations, openRequests } : badges de la sous-navigation. */
  summary: () => get('/me/help-summary'),
  reminders: () => get('/me/dm-reminders'),
  updateReminders: (enabled, minutes) => put('/me/dm-reminders', { enabled, minutes }),
};

export const directory = {
  popularDungeons: () => get('/directory/dungeons/popular'),
  /** Membres concernés par donjon, succès et métier : { dungeons, achievements, jobs }. */
  counts: () => get('/directory/counts'),
  dungeon: (id, when = 'ANY') => get(`/directory/dungeons/${id}`, { when }),
  achievement: (id, when = 'ANY') => get(`/directory/achievements/${id}`, { when }),
  job: (id, minLevel = 0, when = 'ANY') => get(`/directory/jobs/${id}`, { minLevel, when }),
  canHelp: (when = 'ANY') => get('/directory/can-help', { when }),
  offerPassage: (dungeonId, userIds) => post('/directory/offer-passage', { dungeonId, userIds }),
};

export const notifications = {
  list: (limit = 20) => get('/notifications', { limit }),
  /** Sans ids : tout marquer comme lu. */
  read: (ids = null) => post('/notifications/read', ids ? { ids } : {}),
};

/** Le message d'erreur de l'entraide ({ error: code, message }), ou un message par défaut. */
export function entraideError(error, fallback = 'Une erreur est survenue. Réessaie dans un instant.') {
  if (!error?.response) return 'Le serveur ne répond pas. Vérifie ta connexion et réessaie.';
  const data = error.response.data || {};
  return data.message || (typeof data.error === 'string' && data.error.includes(' ') ? data.error : null) || fallback;
}

/** Le code d'erreur de l'entraide (limit_reached, full, busy…). */
export const entraideErrorCode = (error) => error?.response?.data?.error ?? null;
