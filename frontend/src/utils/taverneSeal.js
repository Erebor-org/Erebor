// Le verrou d'Erebordle côté navigateur (spec 10, § 4 ; plan § 3.9). Le serveur reste seul juge :
// il répond 423 « sealed » au joueur pendant sa partie. Ici, on ne fait que l'afficher : l'entrée
// Membres grisée, et un avis à la place des pages qui montrent des membres. L'état vient de
// /user/profile (`sealed`), de /taverne/today, des parties d'Erebordle et de l'intercepteur 423.
import { useAuthStore } from '@/stores/authStore';

export const SEALED_TITLE = 'Les registres sont scellés';
export const SEALED_TEXT = 'Les registres sont scellés le temps de ta partie.';
export const RESUME_PATH = '/taverne/erebordle';

/** Note l'état du verrou pour le compte connecté (sans rien écrire s'il ne change pas). */
export function setSealed(value) {
  const auth = useAuthStore();
  if (!auth.user || Boolean(auth.user.sealed) === Boolean(value)) return;
  auth.patchUser({ sealed: Boolean(value) });
}

/** Vrai si l'erreur est le refus du verrou. */
export function isSealedError(error) {
  return error?.response?.status === 423 && error.response.data?.error === 'sealed';
}
