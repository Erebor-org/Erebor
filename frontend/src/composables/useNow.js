// L'heure qui avance, pour les comptes à rebours des événements : une mise à jour toutes les
// `everyMs` (30 s par défaut), arrêtée quand l'onglet est caché et reprise à son retour.
import { onBeforeUnmount, onMounted, ref } from 'vue';

export function useNow(everyMs = 30000) {
  const now = ref(new Date());
  let timer = null;
  const tick = () => { now.value = new Date(); };
  const start = () => {
    if (timer) return;
    tick();
    timer = setInterval(tick, everyMs);
  };
  const stop = () => {
    clearInterval(timer);
    timer = null;
  };
  const onVisibility = () => (document.hidden ? stop() : start());

  onMounted(() => {
    start();
    document.addEventListener('visibilitychange', onVisibility);
  });
  onBeforeUnmount(() => {
    stop();
    document.removeEventListener('visibilitychange', onVisibility);
  });
  return now;
}
