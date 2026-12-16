// Les tirages du loto, suivis en direct (spec 12, § 9.3) : une requête toutes les 3 s, seulement
// pendant la soirée (moment LIVE ou RESULTS_PENDING), tant qu'il n'y a pas de gagnant et que
// l'onglet est visible. `draws` vaut la réponse de GET /events/{slug}/draws.
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { events } from '@/services/eventsApi';

export const POLL_MS = 3000;
const LIVE = ['LIVE', 'RESULTS_PENDING'];

export function useLotoDraws(slug, initial, { fetcher = events.draws, everyMs = POLL_MS } = {}) {
  const state = ref(initial ?? null);
  let timer = null;
  let stopped = false;

  const active = computed(() => Boolean(state.value) && LIVE.includes(state.value.moment) && !state.value.won);

  async function refresh() {
    try {
      state.value = await fetcher(slug.value ?? slug);
    } catch {
      // Un raté réseau n'arrête pas le suivi : on réessaie au prochain tour.
    }
  }

  function schedule() {
    clearTimeout(timer);
    timer = null;
    if (stopped || !active.value || (typeof document !== 'undefined' && document.hidden)) return;
    timer = setTimeout(async () => {
      await refresh();
      schedule();
    }, everyMs);
  }

  const onVisibility = () => {
    if (!document.hidden && active.value) refresh().then(schedule);
    else schedule();
  };

  /** Remplace l'état (après un tirage de l'animateur, par exemple). */
  function set(value) {
    state.value = value;
    schedule();
  }

  watch(active, schedule);
  onMounted(() => {
    document.addEventListener('visibilitychange', onVisibility);
    schedule();
  });
  onBeforeUnmount(() => {
    stopped = true;
    clearTimeout(timer);
    document.removeEventListener('visibilitychange', onVisibility);
  });

  return { state, active, refresh, set };
}
