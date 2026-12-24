import axios from '@/config/axios';

// Lot 16 : entrer sur le site. `ticket` : le ticket Discord d'un nouveau venu ; nul pour un compte
// déjà connecté. Les règles (rôle Discord, blacklist, pseudo pris) sont vérifiées par le serveur.
const API_URL = import.meta.env.VITE_API_URL;
const post = (path, body, ticket) => axios.post(`${API_URL}/entree/${path}`, ticket ? { ...body, ticket } : body).then((r) => r.data);

export const entryApi = {
  /** Changer son propre personnage d'ami ou de voyageur : les champs de la création → { user }. */
  update: (character) => axios.put(`${API_URL}/me/character`, character).then((r) => r.data),
  /** { pseudo, class, sex, since, until, direct } ; `direct` : relié sans vérification. */
  search: (kind, pseudo, ticket) => post('recherche', { kind, pseudo }, ticket),
  /** { user, token? } : `token` pour un nouveau compte. */
  link: (kind, pseudo, ticket) => post('relier', { kind, pseudo }, ticket),
  create: (character, ticket) => post('personnage', character, ticket),
};
