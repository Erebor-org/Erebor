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

// Le profil visé : null pour le sien (/me/*), ou le personnage principal d'un membre dont la
// table ronde modifie le profil (/members/{id}/profile/*, étape 6). Le routeur le règle d'après
// ?membre= sur /profil et /profil/parcours, et le remet à null partout ailleurs. Le serveur
// vérifie le droit (Voter PROFILE_EDIT) : ce réglage ne fait que choisir l'adresse.
let target = null;
export function setProfileTarget(characterId) {
  target = Number(characterId) > 0 ? Number(characterId) : null;
}
export const profileTarget = () => target;
/**
 * Lance `fn` avec le profil visé `t` (l'adresse de l'appel est calculée au départ, avant tout
 * await). Sert aux enregistrements différés : ils partent vers le profil où la saisie a été
 * faite, même si l'on a changé de page entre-temps.
 */
export function withProfileTarget(t, fn) {
  const previous = target;
  target = t;
  try {
    return fn();
  } finally {
    target = previous;
  }
}
const base = () => (target ? `/members/${target}/profile` : '/me');

export const me = {
  profile: () => get(target ? base() : '/me/help-profile'),
  /** Contact, disponibilités, puces et notes : seuls les champs envoyés changent. */
  update: (body) => put(target ? base() : '/me/help-profile', body),
  updatePlayed: (type, id, body) => put(`${base()}/played/${type}/${id}`, body),
  /** La liste complète des métiers d'un personnage : [{jobId, level}]. */
  replaceJobs: (type, id, jobs) => put(`${base()}/played/${type}/${id}/jobs`, jobs),
  /** Lot 08.1 : la liste complète des stuffs d'un personnage, [{label, url, featured}]. */
  replaceStuffs: (type, id, stuffs) => put(`${base()}/played/${type}/${id}/stuffs`, stuffs),
  /** Lot 08.1 : la liste complète de la bibliothèque, [{label, url}] ; le serveur déduit le site. */
  replaceLinks: (links) => put(`${base()}/links`, links),
  /** [{dungeonId, status|null, withExpedition}] ; null retire l'état. */
  updateDungeons: (rows) => put(`${base()}/dungeons`, rows),
  replaceTargets: (dungeonId, achievementIds) => put(`${base()}/achievement-targets`, { dungeonId, achievementIds }),
  validateStep: (step, body) => post(`${base()}/onboarding/steps/${step}`, body),
  // Toujours le compte connecté, jamais celui d'un autre.
  markPrompted: () => post('/me/onboarding/prompted'),
  dismissCard: () => post('/me/onboarding/dismiss-card'),
  discordLinkStart: () => post('/me/discord/link/start'),
  discordUnlink: () => del('/me/discord'),
  setPassword: (password, currentPassword) => post('/me/password', { password, currentPassword }),
};

export const members = {
  /** L'onglet Entraide de la fiche d'un membre (son personnage principal). */
  helpProfile: (characterId) => get(`/members/${characterId}/help-profile`),
  /** L'onglet Stuffs de la fiche (lot 08.1) : stuffs des personnages actifs, puis la bibliothèque. */
  stuffs: (characterId) => get(`/members/${characterId}/stuffs`),
};

export const discordAuth = {
  /** Adresse de départ de « Se connecter avec Discord » (le serveur redirige vers Discord). */
  // L'adresse complète de l'API (VITE_AUTH_URL) : le cookie d'état doit être posé sur le domaine
  // où Discord renvoie (DISCORD_REDIRECT_URI), même quand les appels passent par /api.
  loginUrl: () => `${import.meta.env.VITE_AUTH_URL || API_URL}/auth/discord/start?mode=login`,
  exchange: (code) => post('/auth/discord/exchange', { code }),
  ticket: (ticket) => post('/auth/discord/ticket', { ticket }),
  linkTicket: (ticket) => post('/auth/discord/ticket/link', { ticket }),
  register: (username, characterId, discordTicket) => post('/register', { username, characterId, discordTicket }),
};

// Mot de passe oublié (étape 6). Les droits sont vérifiés par le serveur : la génération du lien
// est réservée aux Owners ; la page du lien est publique (jeton à usage unique, 24 h).
export const passwordReset = {
  issue: (userId) => post(`/admin/users/${userId}/password-reset`),
  show: (token) => get(`/password-reset/${encodeURIComponent(token)}`),
  apply: (token, password) => post(`/password-reset/${encodeURIComponent(token)}`, { password }),
};

// Juste après une connexion par Discord, le serveur accepte un nouveau mot de passe sans l'ancien
// pendant 15 minutes (jeton amr=discord). Le front le note pour ne pas demander l'ancien ; il
// garde une minute de marge. `next` : où aller après la connexion (page « mot de passe oublié »).
const DISCORD_LOGIN_KEY = 'erebor.discordLoginAt';
const DISCORD_NEXT_KEY = 'erebor.discordNext';
export const discordLogin = {
  WINDOW_MS: 14 * 60 * 1000,
  mark: () => sessionStorage.setItem(DISCORD_LOGIN_KEY, String(Date.now())),
  isFresh: () => Date.now() - Number(sessionStorage.getItem(DISCORD_LOGIN_KEY) || 0) < discordLogin.WINDOW_MS,
  setNext: (path) => sessionStorage.setItem(DISCORD_NEXT_KEY, path),
  takeNext: () => {
    const next = sessionStorage.getItem(DISCORD_NEXT_KEY);
    sessionStorage.removeItem(DISCORD_NEXT_KEY);
    return next && next.startsWith('/') && !next.startsWith('//') ? next : null;
  },
};

/** Le message d'erreur du serveur, ou un message par défaut. */
export function errorMessage(error, fallback = 'Une erreur est survenue. Réessaie dans un instant.') {
  if (!error?.response) return 'Le serveur ne répond pas. Vérifie ta connexion et réessaie.';
  return error.response.data?.error || fallback;
}

/** Le code d'erreur métier du serveur (discord_taken, discord_ticket…), s'il y en a un. */
export const errorCode = (error) => error?.response?.data?.code ?? null;
