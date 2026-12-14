// L'état du jour de la Taverne (GET /taverne/today), partagé par la colonne des jeux et les pages
// de jeu : un seul appel par visite, puis mis à jour sur place quand une partie avance (sans
// recharger). Le serveur reste seul juge : ces chiffres ne servent qu'à l'affichage.
import { computed, ref } from 'vue';
import { taverne } from '@/services/taverneApi';
import { isFinished } from '@/utils/taverne';

const today = ref(null);
const error = ref(false);
let pending = null;

async function load(force = false) {
  if (pending) return pending;
  if (today.value && !force) return today.value;
  pending = taverne
    .today()
    .then((t) => {
      today.value = t;
      error.value = false;
      return t;
    })
    .catch(() => {
      error.value = true;
      return null;
    })
    .finally(() => {
      pending = null;
    });
  return pending;
}

/** La page de la Taverne charge elle-même /taverne/today (erreurs détaillées) et le partage. */
function setToday(t) {
  today.value = t;
  error.value = false;
}

/** Reporte l'état d'une partie du jour (vue de DailyPlay) dans le récap, sans nouvel appel. */
function patchDaily(game, view) {
  const g = today.value?.games.find((x) => x.game === game);
  const p = g?.puzzles.find((x) => x.level === (view?.level || 'NORMAL'));
  if (!p || !view) return;
  const done = isFinished(view.status);
  p.status = view.status ?? null;
  p.score = done ? view.score : null;
  p.renown = done ? view.renown ?? null : null;
  if (game === 'EREBORDLE') today.value.sealed = view.status === 'EN_COURS' || today.value.sealed === 'libre';
}

/** Une partie libre d'Erebordle scelle aussi les registres tant qu'elle court. */
function setFreeSeal(running) {
  if (today.value) today.value.sealed = running ? 'libre' : false;
}

const puzzles = computed(() => (today.value?.games || []).filter((g) => g.available).flatMap((g) => g.puzzles.filter((p) => p.ready).map((p) => ({ ...p, game: g.game, slug: g.slug, label: g.label }))));
const earned = computed(() => puzzles.value.reduce((s, p) => s + (p.renown || 0), 0));
const possible = computed(() => puzzles.value.reduce((s, p) => s + (p.maxRenown || 0), 0));

export function useTaverneToday() {
  return { today, error, load, setToday, patchDaily, setFreeSeal, puzzles, earned, possible };
}
