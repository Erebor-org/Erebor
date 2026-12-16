// Les parties de la Taverne côté page (lot 10) : la partie du jour et la course libre.
// Le serveur décide de tout ; ces fonctions envoient l'essai, gardent sa réponse et tiennent le
// verrou d'Erebordle à jour dans le menu (le serveur, lui, le vérifie à chaque requête).
import { computed, onBeforeUnmount, ref } from 'vue';
import { freeRun, taverne, taverneError } from '@/services/taverneApi';
import { isFinished } from '@/utils/taverne';
import { setSealed } from '@/utils/taverneSeal';
import { useAuthStore } from '@/stores/authStore';

/** Après une partie d'Erebordle finie, relire le verrou (une autre partie peut le tenir encore). */
function refreshSeal(slug, playing) {
  if (slug !== 'erebordle') return;
  if (playing) setSealed(true);
  else useAuthStore().syncRoles({ force: true });
}

/**
 * La partie du jour d'un jeu, à un niveau (Dofusdle : NORMAL ou EXPERT).
 * @param {string} slug
 * @param {import('vue').Ref<string>} level
 */
export function useDailyGame(slug, level) {
  const view = ref(null);
  const loading = ref(true);
  const error = ref('');
  const message = ref('');
  const busy = ref(false);
  const animate = ref(false);
  const rewards = ref([]);

  const finished = computed(() => isFinished(view.value?.status));
  const playing = computed(() => view.value?.status === 'EN_COURS');

  /** Les essais ratés (barème, indices, fin de partie) : un essai qui avance sans gagner n'en est pas un. */
  const misses = computed(() => view.value?.misses ?? view.value?.guesses.length ?? 0);

  /** Ce que rapporterait une bonne réponse au prochain essai (affichage seulement ; les indices sont gratuits). */
  const ifFound = computed(() => {
    const v = view.value;
    if (!v || finished.value) return null;
    const w = v.maxScore / 50;
    return Math.max(Math.round(10 * w), Math.round((50 - 5 * misses.value) * w));
  });

  async function load() {
    loading.value = true;
    error.value = '';
    message.value = '';
    animate.value = false;
    try {
      view.value = await taverne.daily(slug, level.value);
      refreshSeal(slug, view.value.status === 'EN_COURS');
    } catch (e) {
      view.value = null;
      error.value = taverneError(e);
    } finally {
      loading.value = false;
    }
  }

  async function act(fn) {
    if (busy.value) return null;
    busy.value = true;
    message.value = '';
    try {
      const data = await fn();
      view.value = data;
      if (data.rewards?.length) rewards.value = data.rewards;
      refreshSeal(slug, data.status === 'EN_COURS');
      return data;
    } catch (e) {
      message.value = taverneError(e);
      return null;
    } finally {
      busy.value = false;
    }
  }

  const guess = async (value) => {
    animate.value = true;
    return act(() => taverne.guess(slug, value, level.value));
  };
  const start = () => act(() => taverne.start(slug, level.value));
  const hint = () => act(() => taverne.hint(slug, level.value));
  const giveUp = () => act(() => taverne.giveUp(slug, level.value));
  const reset = () => {
    rewards.value = [];
    animate.value = false;
    return act(() => taverne.reset(slug, level.value));
  };

  return { view, loading, error, message, busy, animate, rewards, finished, playing, misses, ifFound, load, guess, start, hint, giveUp, reset };
}

const STORE_KEY = (slug) => `taverne-free-${slug}`;

/**
 * La course libre d'un jeu : 90 s chronométrées par le serveur. Le compte à rebours affiché
 * part du temps restant que donne le serveur ; à zéro, on relit la course (le serveur la clôt).
 */
export function useFreeRun(slug) {
  const run = ref(null);
  const message = ref('');
  const busy = ref(false);
  const remaining = ref(0);
  const animate = ref(false);
  let endsAt = 0;
  let timer = null;

  const open = computed(() => run.value?.status === 'EN_COURS');

  function tick() {
    remaining.value = Math.max(0, endsAt - performance.now());
    if (remaining.value <= 0 && open.value) {
      stopTimer();
      refresh();
    }
  }
  function startTimer() {
    stopTimer();
    timer = setInterval(tick, 200);
    tick();
  }
  function stopTimer() {
    if (timer) clearInterval(timer);
    timer = null;
  }

  function apply(data) {
    run.value = data;
    if (data.status === 'EN_COURS') {
      endsAt = performance.now() + (data.remainingMs || 0);
      sessionStorage.setItem(STORE_KEY(slug), String(data.id));
      startTimer();
    } else {
      stopTimer();
      remaining.value = 0;
      sessionStorage.removeItem(STORE_KEY(slug));
    }
    refreshSeal(slug, data.status === 'EN_COURS');
  }

  async function call(fn) {
    if (busy.value) return null;
    busy.value = true;
    message.value = '';
    try {
      const data = await fn();
      apply(data);
      return data;
    } catch (e) {
      message.value = taverneError(e);
      // Course close par le serveur (chrono fini) : on relit son état.
      if (e?.response?.status === 409 && run.value) await refresh();
      return null;
    } finally {
      busy.value = false;
    }
  }

  async function refresh() {
    if (!run.value?.id) return;
    try {
      apply(await freeRun.get(run.value.id));
    } catch {
      // l'état affiché reste le dernier connu
    }
  }

  /** Reprend une course encore ouverte de cet onglet (rechargement de la page). */
  async function resume() {
    const id = Number(sessionStorage.getItem(STORE_KEY(slug)));
    if (!id) return;
    try {
      const data = await freeRun.get(id);
      if (data.status === 'EN_COURS') apply(data);
      else sessionStorage.removeItem(STORE_KEY(slug));
    } catch {
      sessionStorage.removeItem(STORE_KEY(slug));
    }
  }

  const start = (difficulty) => {
    animate.value = false;
    return call(() => freeRun.start(slug, difficulty));
  };
  const guess = (value) => {
    animate.value = true;
    return call(() => freeRun.guess(run.value.id, value));
  };
  const hint = () => call(() => freeRun.hint(run.value.id));
  const end = () => call(() => freeRun.end(run.value.id));
  const reset = () => {
    stopTimer();
    run.value = null;
    message.value = '';
  };

  onBeforeUnmount(stopTimer);

  return { run, message, busy, remaining, animate, open, start, guess, hint, end, resume, reset };
}
