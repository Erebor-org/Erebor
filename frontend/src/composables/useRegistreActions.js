import { useAuthStore } from '@/stores/authStore';
import { useToasts } from '@/composables/useToasts';
import { classLabel } from '@/utils/classes';
import * as api from '@/services/registreApi';

// Gestes de gestion du registre (fiche, mules, archivés) : appel à l'API, toast de réussite
// ou d'échec (avec le message du serveur), puis rechargement ciblé pour que la fiche, les
// cartes et la salle 3D se mettent à jour sans recharger la page. Chaque geste renvoie true
// s'il a réussi. Le serveur reste juge des droits : un refus s'affiche tel quel.
export const REGISTRE_KEY = Symbol('registre');

/** @param {{ refresh: (opts?: object) => Promise<void>, active: import('vue').Ref<object[]> }} registre */
export function useRegistreActions(registre) {
  const auth = useAuthStore();
  const { toast, toastError } = useToasts();

  async function run(call, success, { fallback, refresh = {} } = {}) {
    try {
      await call();
    } catch (e) {
      toastError(api.apiError(e, fallback));
      return false;
    }
    try {
      await registre.refresh(refresh);
    } catch {
      toastError('L’action est faite, mais le registre n’a pas pu être rechargé : actualise la page.');
      return true;
    }
    if (success) toast(typeof success === 'function' ? success() : success);
    return true;
  }

  return {
    rename: (m, pseudo) => run(() => api.renameCharacter(m.id, pseudo),
      `Pseudo mis à jour : ${m.pseudo} devient ${pseudo}.`, { fallback: 'Le pseudo n’a pas pu être changé.' }),

    changeClass: (m, cls) => run(() => api.changeCharacterClass(m.id, cls),
      `${m.pseudo} est maintenant ${classLabel(cls)}.`, { fallback: 'La classe n’a pas pu être changée.' }),

    correctRecruitment: (m, body) => run(() => api.updateRecruitment(m.id, body),
      `Recrutement de ${m.pseudo} mis à jour.`, { fallback: 'Le recrutement n’a pas pu être corrigé.' }),

    saveNotes: (m, notes) => run(() => api.updateNotes(m.id, notes),
      'Note enregistrée.', { fallback: 'La note n’a pas pu être enregistrée.' }),

    archive: (m) => run(() => api.archiveCharacter(m.id),
      `${m.pseudo} a été archivé.`, { fallback: 'L’archivage a échoué.', refresh: { ghostState: true } }),

    unarchive: (m) => run(() => api.unarchiveCharacter(m.id),
      `${m.pseudo} est de retour dans la guilde.`, { fallback: 'La réintégration a échoué.' }),

    renameMule: (m, mule, pseudo) => run(() => api.renameMule(mule.id, pseudo),
      `Mule renommée : ${pseudo}.`, { fallback: 'La mule n’a pas pu être renommée.' }),

    changeMuleClass: (m, mule, cls) => run(() => api.changeMuleClass(mule.id, cls),
      `${mule.pseudo} est maintenant ${classLabel(cls)}.`, { fallback: 'La classe de la mule n’a pas pu être changée.' }),

    archiveMule: (m, mule) => run(() => api.archiveMule(mule.id),
      `Mule ${mule.pseudo} archivée.`, { fallback: 'La mule n’a pas pu être archivée.' }),

    restoreMule: (m, mule) => run(() => api.unarchiveMule(mule.id),
      `Mule ${mule.pseudo} restaurée.`, { fallback: 'La mule n’a pas pu être restaurée.' }),

    /** Échange principal et mule : renvoie l'id du nouveau principal (le serveur en crée un), ou null. */
    async promoteMule(m, mule) {
      const ok = await run(() => api.switchWithMule(m.id, mule.id, auth.user?.username || ''),
        `${mule.pseudo} est maintenant le personnage principal.`, { fallback: 'L’échange a échoué.', refresh: { warningCounts: true, ghostState: true } });
      if (!ok) return null;
      const lc = mule.pseudo.trim().toLowerCase();
      return registre.active.value.find((x) => x.pseudo.trim().toLowerCase() === lc)?.id ?? null;
    },

    addWarning: (m, authorCharacterId, description) => run(
      () => api.createWarning({ characterId: m.id, authorCharacterId, description }),
      `Avertissement enregistré pour ${m.pseudo}.`, { fallback: 'L’avertissement n’a pas pu être enregistré.', refresh: { warningCounts: true } },
    ),

    ghostVote: (m, reason) => run(() => api.voteGhost(m.id, reason),
      `${m.pseudo} est signalé comme inactif. Les autres peuvent répondre sur la page Fantômes.`,
      { fallback: 'Le signalement n’a pas pu être envoyé.', refresh: { ghostState: true } }),

    ghostUnvote: (m) => run(() => api.unvoteGhost(m.id),
      'Signalement retiré.', { fallback: 'Le signalement n’a pas pu être retiré.', refresh: { ghostState: true } }),

    /** Pour les formulaires (enrôlement, mule) qui gèrent eux-mêmes leur appel. */
    run,
    toast,
    toastError,
  };
}
