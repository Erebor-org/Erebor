import axios from '@/config/axios';

// Les Roues (lot 11) : seule la roue des membres appelle le serveur (spec 11, § 4.1). La route
// est scellée pendant une partie d'Erebordle (423 « sealed », géré par l'intercepteur).
const API_URL = import.meta.env.VITE_API_URL;

/** Les principaux actifs (apparence, couronne, allure du rang) et les rangs. */
export const fetchWheelMembers = () => axios.get(`${API_URL}/roues/membres`).then((r) => r.data);
