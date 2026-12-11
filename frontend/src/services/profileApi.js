import axios from '@/config/axios';

// Le profil d'entraide, le parcours et Discord (lot 08). Les droits sont vérifiés par le
// serveur : /me/* ne touche que le compte connecté.
const API_URL = import.meta.env.VITE_API_URL;

// Les référentiels ne changent qu'à la synchronisation dofusdb : une seule lecture par
// session de page (le serveur répond aussi avec un ETag).
const cache = new Map();
function cached(key, load) {
  if (!cache.has(key)) {
    cache.set(key, load().catch((error) => {
      cache.delete(key);
      throw error;
    }));
  }
  return cache.get(key);
}

const get = (path, params) => axios.get(`${API_URL}${path}`, { params }).then((r) => r.data);
const put = (path, body) => axios.put(`${API_URL}${path}`, body).then((r) => r.data);
const post = (path, body) => axios.post(`${API_URL}${path}`, body).then((r) => r.data);
const del = (path) => axios.delete(`${API_URL}${path}`).then((r) => r.data);

export const referentials = {
  jobs: () => cached('jobs', () => get('/referentials/jobs')),
  areas: () => cached('areas', () => get('/referentials/areas')),
  // Tous les donjons classiques (environ 130) : les filtres se font ensuite dans la page.
  dungeons: () => cached('dungeons', () => get('/referentials/dungeons', { kind: 'CLASSIQUE' })),
  achievements: (dungeonId) => cached(`achievements:${dungeonId}`, () => get(`/referentials/dungeons/${dungeonId}/achievements`)),
};

export const me = {
  profile: () => get('/me/help-profile'),
  /** Contact, disponibilités, puces et notes : seuls les champs envoyés changent. */
  update: (body) => put('/me/help-profile', body),
  updatePlayed: (type, id, body) => put(`/me/played/${type}/${id}`, body),
  /** La liste complète des métiers d'un personnage : [{jobId, level}]. */
  replaceJobs: (type, id, jobs) => put(`/me/played/${type}/${id}/jobs`, jobs),
  /** [{dungeonId, status|null, withExpedition}] ; null retire l'état. */
  updateDungeons: (rows) => put('/me/dungeons', rows),
  replaceTargets: (dungeonId, achievementIds) => put('/me/achievement-targets', { dungeonId, achievementIds }),
  validateStep: (step, body) => post(`/me/onboarding/steps/${step}`, body),
  markPrompted: () => post('/me/onboarding/prompted'),
  dismissCard: () => post('/me/onboarding/dismiss-card'),
  discordLinkStart: () => post('/me/discord/link/start'),
  discordUnlink: () => del('/me/discord'),
  setPassword: (password, currentPassword) => post('/me/password', { password, currentPassword }),
};

export const members = {
  /** L'onglet Entraide de la fiche d'un membre (son personnage principal). */
  helpProfile: (characterId) => get(`/members/${characterId}/help-profile`),
};

export const discordAuth = {
  /** Adresse de départ de « Se connecter avec Discord » (le serveur redirige vers Discord). */
  loginUrl: () => `${API_URL}/auth/discord/start?mode=login`,
  exchange: (code) => post('/auth/discord/exchange', { code }),
  ticket: (ticket) => post('/auth/discord/ticket', { ticket }),
  linkTicket: (ticket) => post('/auth/discord/ticket/link', { ticket }),
  register: (username, characterId, discordTicket) => post('/register', { username, characterId, discordTicket }),
};

/** Le message d'erreur du serveur, ou un message par défaut. */
export function errorMessage(error, fallback = 'Une erreur est survenue. Réessaie dans un instant.') {
  if (!error?.response) return 'Le serveur ne répond pas. Vérifie ta connexion et réessaie.';
  return error.response.data?.error || fallback;
}

/** Le code d'erreur métier du serveur (discord_taken, discord_ticket…), s'il y en a un. */
export const errorCode = (error) => error?.response?.data?.code ?? null;
