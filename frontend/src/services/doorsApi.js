import axios from '@/config/axios';

// Lot 16 : « Les portes » (enrôleurs et table ronde). Le serveur vérifie chaque droit.
const API_URL = import.meta.env.VITE_API_URL;
const data = (r) => r.data;

export const doorsApi = {
  /** { requests, linked, travelers, friends } */
  all: () => axios.get(`${API_URL}/portes`).then(data),
  /** characterId : la fiche choisie quand le registre a ce pseudo en double. */
  accept: (id, characterId) => axios.post(`${API_URL}/portes/demandes/${id}/valider`, { characterId }).then(data),
  refuse: (id) => axios.post(`${API_URL}/portes/demandes/${id}/refuser`).then(data),
  /** Table ronde seulement. La fiche reste au registre. */
  unlink: (userId) => axios.delete(`${API_URL}/portes/comptes/${userId}/fiche`).then(data),
  /** { pseudo, ankamaPseudo, class, recruitedAt, recruiterId, confirmed: true, notes?, mules? } → { id, pseudo, rank } */
  recruit: (characterId, body) => axios.post(`${API_URL}/portes/voyageurs/${characterId}/recruter`, body).then(data),
  /** La fiche d'un ami ou d'un voyageur. */
  sheet: (characterId) => axios.get(`${API_URL}/fiches/${characterId}`).then(data),
};
