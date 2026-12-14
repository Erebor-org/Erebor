import { ref } from 'vue';
import { myEntraide } from '@/services/entraideApi';

// Les chiffres de l'entraide (GET /me/help-summary), partagés par la sous-navigation (badge de
// « Mes demandes »), la carte Entraide de l'accueil et « Mes demandes » : une action qui les
// change (valider une inscription, répondre à une invitation) les relit pour tout le monde.
export const entraideSummary = ref(null);
let pending = null;

export function loadEntraideSummary(force = false) {
  if (pending && !force) return pending;
  pending = myEntraide.summary()
    .then((data) => {
      entraideSummary.value = data;
      return data;
    })
    .finally(() => {
      pending = null;
    });
  return pending;
}
