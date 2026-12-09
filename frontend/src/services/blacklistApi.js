import axios from '@/config/axios';

// Liste noire (ROLE_ADMIN, vérifié par le serveur). Chaque écriture renvoie l'entrée complète :
// { id, pseudo, ankamaPseudo, reason, createdBy, createdAt, associatedCharacters: [{ id, pseudo, ankamaPseudo }] }.
const API_URL = import.meta.env.VITE_API_URL;
const data = (r) => r.data;

export { fetchBlacklist } from './registreApi';

/** { pseudo, ankamaPseudo, reason, associatedCharacters: [{ pseudo, ankamaPseudo|null }] }. */
export const createBlacklistEntry = (body) => axios.post(`${API_URL}/blacklist`, body).then(data);
/** { pseudo, ankamaPseudo, reason } : les associés se gèrent à part. */
export const updateBlacklistEntry = (id, body) => axios.put(`${API_URL}/blacklist/${id}`, body).then(data);
export const deleteBlacklistEntry = (id) => axios.delete(`${API_URL}/blacklist/${id}`).then(data);
/** { pseudo, ankamaPseudo|null }. */
export const addBlacklistCharacter = (id, body) => axios.post(`${API_URL}/blacklist/${id}/characters`, body).then(data);
export const removeBlacklistCharacter = (id, characterId) => axios.delete(`${API_URL}/blacklist/${id}/characters/${characterId}`).then(data);
