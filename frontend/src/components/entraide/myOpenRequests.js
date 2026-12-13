import { myEntraide } from '@/services/entraideApi';

// Mes demandes ouvertes, pour les menus « Inviter ▾ » de l'annuaire et de la fiche publique.
// Une seule lecture partagée par tous les menus de la page, relue au plus toutes les minutes
// (ou à la demande, après une invitation refusée par exemple).
let pending = null;
let loadedAt = 0;

export function loadMyOpenRequests(force = false) {
  if (!force && pending && Date.now() - loadedAt < 60_000) return pending;
  loadedAt = Date.now();
  pending = myEntraide.requests()
    .then((data) => (data.mine || []).filter((r) => r.status === 'OUVERTE'))
    .catch((error) => {
      pending = null;
      throw error;
    });
  return pending;
}
