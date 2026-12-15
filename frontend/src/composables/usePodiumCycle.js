import { computed, ref, unref } from 'vue';

export const CYCLE_MS = 10000;
const TICK_MS = 100;

/**
 * Le défilement du podium de l'accueil (spec 10.1, § 9) : l'Ascension et la Précision se
 * succèdent, 10 s chacune.
 * - pause au survol et au focus du bloc, et par le bouton « ⏸ Pause » / « ▶ Faire défiler »
 *   (tout ce qui bouge seul plus de 5 s doit pouvoir s'arrêter) ;
 * - un choix (bouton Ascension ou Précision) arrête le défilement pour la visite ;
 * - rien ne défile avec prefers-reduced-motion, ni quand l'onglet n'est pas visible ;
 * - le changement automatique n'est pas annoncé (aria-live « off ») ; après un choix, « polite ».
 *
 * @param {{ reduced?: import('vue').Ref<boolean>|boolean, hidden?: import('vue').Ref<boolean>|boolean, interval?: number }} options
 */
export function usePodiumCycle({ reduced = false, hidden = false, interval = CYCLE_MS } = {}) {
  const current = ref('ascension');
  const elapsed = ref(0);
  const chosen = ref(false);
  const paused = ref(false);
  const hovering = ref(false);
  const focused = ref(false);
  let timer = null;

  const canCycle = computed(() => !unref(reduced) && !chosen.value);
  const running = computed(() => canCycle.value && !paused.value && !hovering.value && !focused.value && !unref(hidden));
  const progress = computed(() => Math.min(1, elapsed.value / interval));
  const ariaLive = computed(() => (chosen.value ? 'polite' : 'off'));

  function tick() {
    if (!running.value) return;
    elapsed.value += TICK_MS;
    if (elapsed.value >= interval) {
      elapsed.value = 0;
      current.value = current.value === 'ascension' ? 'precision' : 'ascension';
    }
  }

  return {
    current,
    progress,
    running,
    canCycle,
    paused,
    ariaLive,
    start() {
      if (!timer) timer = setInterval(tick, TICK_MS);
    },
    stop() {
      clearInterval(timer);
      timer = null;
    },
    /** Un choix arrête le défilement pour la visite. */
    choose(key) {
      current.value = key;
      chosen.value = true;
      elapsed.value = 0;
    },
    togglePause() {
      paused.value = !paused.value;
    },
    setHover(v) {
      hovering.value = v;
    },
    setFocus(v) {
      focused.value = v;
    },
  };
}
