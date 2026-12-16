import axios from '@/config/axios';

// La Taverne (lot 10) : jeux du jour, course libre, classements, récompenses, Apparence.
// Le serveur décide de tout (retours, indices, score, Renommée, chrono) : le navigateur
// n'envoie que l'essai. Les adresses des jeux utilisent le slug (« dofusdle », « erebordle »).
const API_URL = import.meta.env.VITE_API_URL;

const get = (path, params) => axios.get(`${API_URL}${path}`, { params }).then((r) => r.data);
const post = (path, body = {}) => axios.post(`${API_URL}${path}`, body).then((r) => r.data);
const put = (path, body) => axios.put(`${API_URL}${path}`, body).then((r) => r.data);

export const taverne = {
  /** Les 7 jeux du jour, ma journée, le classement du jour, les réponses d'hier, le verrou. */
  today: () => get('/taverne/today'),
  /** Ma partie du jour (level : NORMAL ou EXPERT pour Dofusdle). */
  daily: (slug, level) => get(`/taverne/${slug}/daily`, level ? { level } : undefined),
  guess: (slug, value, level) => post(`/taverne/${slug}/daily/guess`, { value, level }),
  /** Démarrer la partie d'un jeu à image (le plateau se voit avant le premier essai). */
  start: (slug, level) => post(`/taverne/${slug}/daily/start`, { level }),
  hint: (slug, level) => post(`/taverne/${slug}/daily/hint`, { level }),
  giveUp: (slug, level) => post(`/taverne/${slug}/daily/give-up`, { level }),
  /** Meneur seulement (vérifié par le serveur) : nouvelle cible, parties de l'ancienne effacées. */
  reset: (slug, level) => post(`/taverne/${slug}/daily/reset`, { level }),
  /** Autocomplétion : kind = monsters (level) ou members (pseudo seul). */
  search: (kind, q, level) => get(`/taverne/search/${kind}`, { q, level }),
  /** Classement : ladder = jeux, entraide, duels, libre ; params : period, season, game, difficulty. */
  ladder: (ladder, params = {}) => get(`/taverne/ladders/${ladder}`, params),
  /** Le podium du mois de l'accueil : Ascension, Précision, champions, mes rangs (spec 10.1, § 9). */
  podium: () => get('/taverne/ladders/podium'),
  /** Le Panthéon des champions du mois (spec 10.1, § 11). */
  pantheon: () => get('/taverne/ladders/pantheon'),
};

export const freeRun = {
  start: (slug, difficulty) => post(`/taverne/${slug}/free/start`, { difficulty }),
  get: (id) => get(`/taverne/free/${id}`),
  guess: (id, value) => post(`/taverne/free/${id}/guess`, { value }),
  hint: (id) => post(`/taverne/free/${id}/hint`),
  end: (id) => post(`/taverne/free/${id}/end`),
};

export const rewards = {
  catalog: () => get('/rewards'),
  progress: () => get('/me/taverne/progress'),
  /** L'onglet Taverne de la fiche publique d'un membre (par l'id de son personnage). */
  member: (characterId) => get(`/members/${characterId}/taverne`),
};

export const appearance = {
  get: () => get('/me/appearance'),
  /** { skin?, titleCode?, ornamentCode?, titleGender?, ladderHidden? } (null retire). */
  update: (body) => put('/me/appearance', body),
  favorites: (codes) => put('/me/appearance/favorites', { codes }),
};

/**
 * Une image préparée par le serveur (silhouette), servie par jeton derrière la connexion :
 * une balise <img> n'enverrait pas le jeton de session, on la lit donc en blob.
 * @returns {Promise<string>} une adresse blob: à libérer avec URL.revokeObjectURL
 */
export async function hintImage(path) {
  const r = await axios.get(`${API_URL}${path}`, { responseType: 'blob' });
  return URL.createObjectURL(r.data);
}

/** Le message d'une erreur de la Taverne, pour l'afficher tel quel. */
export function taverneError(error, fallback = 'La Taverne ne répond pas. Réessaie dans un instant.') {
  const data = error?.response?.data;
  if (data?.message) return data.message;
  if (error?.response?.status === 429) return 'Doucement : trop d’essais d’un coup. Attends quelques secondes.';
  return fallback;
}
