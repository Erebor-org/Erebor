import axios from '@/config/axios';

// Les Roues (lot 11) : la roue des membres (spec 11, § 4.1) et la fiche de classe de « Construis
// ton équipe » (§ 5.8) appellent le serveur. Les deux routes sont scellées pendant une partie
// d'Erebordle (423 « sealed », géré par l'intercepteur).
const API_URL = import.meta.env.VITE_API_URL;

/** Les principaux actifs (apparence, couronne, allure du rang) et les rangs. */
export const fetchWheelMembers = () => axios.get(`${API_URL}/roues/membres`).then((r) => r.data);

/** « Dans la guilde » : { count, stuffs: [{ characterId, pseudo, mule, level, element, label, url }] }. */
export const fetchClassStuffs = (breedId) => axios.get(`${API_URL}/roues/classes/${breedId}/stuffs`).then((r) => r.data);
