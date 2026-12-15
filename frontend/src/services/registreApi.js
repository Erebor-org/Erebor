import axios from '@/config/axios';

// Appels du registre (/membres). Les droits sont vérifiés par le serveur ; le front
// n'appelle que ce que le rôle permet, pour éviter des 403 inutiles.
const API_URL = import.meta.env.VITE_API_URL;
const data = (r) => r.data;

// ── Consultation ──────────────────────────────────────────────────────────

/** Tous les personnages (actifs et archivés), avec leurs mules (archivées comprises). */
export const fetchCharacters = () => axios.get(`${API_URL}/characters/`).then(data);

/** Les rangs, dans l'ordre de l'API (rangs de fonction en tête, puis seuils décroissants). */
export const fetchRanks = () => axios.get(`${API_URL}/ranks`).then(data);

/** { [characterId]: nombre d'avertissements } (ROLE_SUPER_ADMIN). */
export const fetchWarningCounts = () => axios.get(`${API_URL}/warnings`).then((r) => {
  const counts = {};
  (r.data || []).forEach((w) => { const id = w.character?.id; if (id) counts[id] = (counts[id] || 0) + 1; });
  return counts;
});

/** Chronique d'un membre, la plus récente d'abord : [{ date, type, text, actor, mule, details }]. */
export const fetchChronicle = (id) => axios.get(`${API_URL}/characters/${id}/chronicle`).then(data);

export { fetchGhostTotals, fetchCurrentGhostRound, voteGhost, unvoteGhost } from './ghostApi';

// ── Enrôlement (ROLE_ADMIN) ───────────────────────────────────────────────

/** { status: 'active'|'archived'|'unknown', kind, id, pseudo, rank, mainId, mainPseudo }. */
export const lookupPseudo = (pseudo, config = {}) => axios
  .get(`${API_URL}/characters/lookup`, { params: { pseudo }, ...config }).then(data);

/** Personnages au rang recruteur : [{ id, pseudo, class, rank }]. */
export const fetchRecruiters = () => axios.get(`${API_URL}/characters/recruiters`).then(data);

/** Liste noire complète, avec les personnages associés (contrôle en direct). */
export const fetchBlacklist = () => axios.get(`${API_URL}/blacklist`).then(data);

/** { pseudo, ankamaPseudo, class, recruitedAt, recruiterId, notes, mules: [{ pseudo, ankamaPseudo, class }] }. */
export const createCharacter = (body) => axios.post(`${API_URL}/characters`, body).then(data);

/** { pseudo, ankamaPseudo, class, characterId }. */
export const createMule = (body) => axios.post(`${API_URL}/mules`, body).then(data);

// ── Gestion depuis la fiche ───────────────────────────────────────────────

export const renameCharacter = (id, pseudo) => axios.put(`${API_URL}/characters/${id}/update-pseudo`, { pseudo }).then(data);
export const changeCharacterClass = (id, cls) => axios.put(`${API_URL}/characters/${id}/update-class`, { class: cls }).then(data);
/** { recruitedAt: 'AAAA-MM-JJ', recruiterId }. */
export const updateRecruitment = (id, body) => axios.put(`${API_URL}/characters/${id}/update-recruitment`, body).then(data);
export const updateNotes = (id, notes) => axios.put(`${API_URL}/characters/${id}`, { notes }).then(data);
export const archiveCharacter = (id) => axios.put(`${API_URL}/characters/${id}/archive`, { isArchived: true }).then(data);
export const unarchiveCharacter = (id) => axios.put(`${API_URL}/characters/${id}/unarchive`, { isArchived: false }).then(data);
export const switchWithMule = (characterId, muleId, switchedBy) => axios
  .post(`${API_URL}/characters/${characterId}/switch-with-mule/${muleId}`, { switchedBy }).then(data);

export const renameMule = (id, pseudo) => axios.put(`${API_URL}/mules/${id}/update-pseudo`, { pseudo }).then(data);
export const changeMuleClass = (id, cls) => axios.put(`${API_URL}/mules/${id}/update-class`, { class: cls }).then(data);
export const archiveMule = (id) => axios.put(`${API_URL}/mule/archive/${id}`, { isArchived: true }).then(data);
export const unarchiveMule = (id) => axios.put(`${API_URL}/mules/${id}/unarchive`).then(data);

// ── Avertissements (ROLE_SUPER_ADMIN) ─────────────────────────────────────

/** [{ id, description, createdAt, authorCharacter: { id, pseudo, class } }]. */
export const fetchCharacterWarnings = (id) => axios.get(`${API_URL}/warnings/character/${id}`).then(data);

/** Personnages de rang lead, auteurs possibles d'un avertissement. */
export const fetchLeadCharacters = () => axios.get(`${API_URL}/characters/lead`).then(data);

/** { characterId, authorCharacterId, description }. */
export const createWarning = (body) => axios.post(`${API_URL}/warnings`, body).then(data);

// ── Erreurs ───────────────────────────────────────────────────────────────

/** Message lisible renvoyé par le serveur, ou message par défaut. */
export function apiError(error, fallback = 'L’action a échoué.') {
  const body = error?.response?.data;
  if (typeof body?.error === 'string') return body.error;
  if (Array.isArray(body?.errors) && body.errors.length) return body.errors.join(' ');
  if (typeof body?.message === 'string') return body.message;
  if (error?.response?.status === 403) return 'Ton rôle ne permet pas cette action.';
  return fallback;
}

// Compteurs de la colonne des outils (GET /registre/outils/resume) : seules les clés des outils
// que le rôle peut ouvrir sont présentes.
export function fetchToolCounts() {
  return axios.get(`${API_URL}/registre/outils/resume`).then((res) => res.data);
}

// Les fiches qui manquent à Erebordle (spec 10.1, § 1), pour les leads.
export function fetchErebordleIncomplete() {
  return axios.get(`${API_URL}/registre/outils/erebordle`).then((res) => res.data);
}
