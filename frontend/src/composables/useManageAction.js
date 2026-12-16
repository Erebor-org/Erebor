// Une action de la gestion des événements : un seul envoi à la fois, le message d'erreur du
// serveur, et un court message de réussite. Le serveur vérifie les droits et les règles.
import { ref } from 'vue';
import { eventsError } from '@/services/eventsApi';

export function useManageAction() {
  const busy = ref(false);
  const error = ref('');
  const done = ref('');
  let timer = null;

  /** Lance `call` ; renvoie son résultat, ou `null` en cas d'erreur (le message est dans `error`). */
  async function run(call, success = '') {
    if (busy.value) return null;
    busy.value = true;
    error.value = '';
    done.value = '';
    clearTimeout(timer);
    try {
      const result = await call();
      if (success) {
        done.value = success;
        timer = setTimeout(() => { done.value = ''; }, 4000);
      }
      return result;
    } catch (e) {
      error.value = eventsError(e);
      return null;
    } finally {
      busy.value = false;
    }
  }

  return { busy, error, done, run };
}
