import { shallowRef } from 'vue';
import { fetchBlacklist } from '@/services/registreApi';
import { matchesBlacklistedAnkamaPseudo, matchesBlacklistedPseudo } from '@/utils/blacklist';

// Liste noire pour les contrôles en direct des formulaires du registre (ROLE_ADMIN).
// Chargée une fois à l'ouverture d'un formulaire ; le serveur re-contrôle à l'envoi.
const list = shallowRef([]);
let pending = null;

export function useBlacklist() {
  function ensure() {
    if (!pending) {
      pending = fetchBlacklist()
        .then((data) => { list.value = Array.isArray(data) ? data : []; })
        .catch(() => { pending = null; }); // nouvel essai à la prochaine ouverture
    }
    return pending;
  }
  return {
    ensure,
    isPseudoBlacklisted: (pseudo) => matchesBlacklistedPseudo(pseudo, list.value),
    isAnkamaBlacklisted: (ankama) => matchesBlacklistedAnkamaPseudo(ankama, list.value),
  };
}
