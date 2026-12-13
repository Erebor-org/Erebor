import { onBeforeUnmount, ref } from 'vue';
import { errorMessage, profileTarget, withProfileTarget } from '@/services/profileApi';

// Enregistrement à la modification (lot 08, spec § 6 L2) : chaque changement est mis en
// file sous une clé (« played:character:12 », « dungeons »…) et part après un délai
// (600 ms pour les champs texte, plus court pour un clic). Une nouvelle saisie sur la même
// clé remplace l'envoi en attente. En cas d'erreur, la valeur saisie reste à l'écran et le
// message s'affiche : rien n'est effacé.
//
// Chaque envoi garde le profil visé au moment de la saisie (le sien, ou celui d'un membre que
// la table ronde modifie, étape 6) : un envoi différé ne change jamais de destinataire.
//
// status : 'idle' | 'pending' | 'saving' | 'saved' | 'error'.
export function useSaver(defaultDelay = 600) {
  const status = ref('idle');
  const error = ref('');
  const pending = new Map();
  const running = new Set();

  function refresh() {
    if (pending.size) status.value = 'pending';
    else if (running.size) status.value = 'saving';
    else status.value = error.value ? 'error' : 'saved';
  }

  function queue(key, task, delay = defaultDelay) {
    const previous = pending.get(key);
    if (previous) clearTimeout(previous.timer);
    const target = profileTarget();
    const entry = { task: () => withProfileTarget(target, task), timer: setTimeout(() => run(key), delay) };
    pending.set(key, entry);
    status.value = 'pending';
  }

  function run(key) {
    const entry = pending.get(key);
    if (!entry) return Promise.resolve();
    clearTimeout(entry.timer);
    pending.delete(key);
    const promise = (async () => {
      try {
        await entry.task();
        error.value = '';
      } catch (e) {
        error.value = errorMessage(e, 'L\'enregistrement a échoué. Ta saisie est gardée : réessaie.');
      }
    })();
    running.add(promise);
    refresh();
    return promise.finally(() => {
      running.delete(promise);
      refresh();
    });
  }

  /** Envoie tout de suite ce qui attend et attend la fin des envois. Vrai si tout est passé. */
  async function flush() {
    await Promise.all([...pending.keys()].map(run));
    await Promise.all([...running]);
    return !error.value;
  }

  /** Une erreur venue d'ailleurs (validation d'une étape…) affichée au même endroit. */
  function fail(message) {
    error.value = message;
    refresh();
  }

  function clearError() {
    error.value = '';
    if (status.value === 'error') status.value = 'idle';
  }

  // En quittant la page, ce qui attend part quand même.
  onBeforeUnmount(() => {
    flush();
  });

  return { status, error, queue, flush, fail, clearError };
}
