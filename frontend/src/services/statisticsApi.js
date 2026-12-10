import axios from '@/config/axios';

const API_URL = import.meta.env.VITE_API_URL;

// Page Statistiques : tout en un appel. Sans `filter`, le rang et le recruteur se combinent
// (spec 07) ; les dates bornent l'arrivée (AAAA-MM-JJ, incluses).
export function fetchStatistics({ roleId, recruiterId, startDate, endDate } = {}) {
  return axios
    .get(`${API_URL}/statistics`, {
      params: {
        roleId: roleId || undefined,
        recruiterId: recruiterId || undefined,
        startDate: startDate || undefined,
        endDate: endDate || undefined,
      },
    })
    .then((res) => res.data);
}

export const fetchRanks = () => axios.get(`${API_URL}/ranks`).then((res) => res.data);
export const fetchRecruiters = () => axios.get(`${API_URL}/characters/recruiters`).then((res) => res.data);
