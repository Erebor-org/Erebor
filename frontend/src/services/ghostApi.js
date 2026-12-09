import axios from '@/config/axios';

const API_URL = import.meta.env.VITE_API_URL;

// Single source of truth for the Ghost Members API calls — used by both
// GhostMembers.vue (dedicated page) and the registre (fiche d'un membre),
// so voting behaves identically from either place.

export function fetchCurrentGhostRound() {
  return axios.get(`${API_URL}/ghost/current`).then((res) => res.data);
}

// Signaler un membre (ou modifier son motif) : le motif est obligatoire.
export function voteGhost(characterId, reason) {
  return axios.post(`${API_URL}/ghost/characters/${characterId}/vote`, { reason }).then((res) => res.data);
}

// Répondre dans le fil d'un membre signalé, ou indiquer l'avoir vu actif (kind = 'seen_active').
export function addGhostComment(characterId, body, kind = 'comment') {
  return axios.post(`${API_URL}/ghost/characters/${characterId}/comments`, { body, kind }).then((res) => res.data);
}

export function deleteGhostComment(commentId) {
  return axios.delete(`${API_URL}/ghost/comments/${commentId}`).then((res) => res.data);
}

export function unvoteGhost(characterId) {
  return axios.delete(`${API_URL}/ghost/characters/${characterId}/vote`).then((res) => res.data);
}

// Règle du seuil (Meneur) : part des votants possibles, 33 | 50 | 67.
export function updateGhostThreshold(percent) {
  return axios.put(`${API_URL}/ghost/threshold`, { percent }).then((res) => res.data);
}

export function closeGhostRound(roundId) {
  return axios.post(`${API_URL}/ghost/close`, { roundId }).then((res) => res.data);
}

export function fetchGhostHistory(characterId) {
  return axios.get(`${API_URL}/ghost/characters/${characterId}/history`).then((res) => res.data);
}

// { [characterId]: signalements récents } : manche en cours + 3 dernières manches closes
export function fetchGhostTotals() {
  return axios.get(`${API_URL}/ghost/totals`).then((res) => res.data);
}

// Tous les membres déjà signalés, avec leurs manches retenues (récentes et au total)
export function fetchGhostRegistry() {
  return axios.get(`${API_URL}/ghost/registry`).then((res) => res.data);
}

// Closed rounds, most recent first, each with the list of characters who reached the threshold
export function fetchGhostRounds() {
  return axios.get(`${API_URL}/ghost/rounds`).then((res) => res.data);
}

// Message d'erreur lisible renvoyé par le serveur (règles de vote), ou message par défaut.
export function ghostErrorMessage(error, fallback) {
  return error?.response?.data?.error || fallback;
}

// Supprimer le signalement d'un autre lead (Meneur seulement, manche en cours) : renvoie la carte à jour.
export function deleteGhostVote(voteId) {
  return axios.delete(`${API_URL}/ghost/votes/${voteId}`).then((res) => res.data);
}
