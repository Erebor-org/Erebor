import axios from '@/config/axios';

// Appels du registre (/membres). Les droits sont vérifiés par le serveur ; le front
// n'appelle que ce que le rôle permet, pour éviter des 403 inutiles.
const API_URL = import.meta.env.VITE_API_URL;

/** Tous les personnages (actifs et archivés), avec leurs mules (archivées comprises). */
export const fetchCharacters = () => axios.get(`${API_URL}/characters/`).then((r) => r.data);

/** Les rangs, dans l'ordre de l'API (rangs de fonction en tête, puis seuils décroissants). */
export const fetchRanks = () => axios.get(`${API_URL}/ranks`).then((r) => r.data);

/** { [characterId]: nombre d'avertissements } (ROLE_SUPER_ADMIN). */
export const fetchWarningCounts = () => axios.get(`${API_URL}/warnings`).then((r) => {
  const counts = {};
  (r.data || []).forEach((w) => { const id = w.character?.id; if (id) counts[id] = (counts[id] || 0) + 1; });
  return counts;
});

export { fetchGhostTotals } from './ghostApi';
