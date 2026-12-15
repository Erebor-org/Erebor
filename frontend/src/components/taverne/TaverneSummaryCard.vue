<template>
  <FramePanel as="article" variant="pierre" still class="ts" aria-labelledby="ts-title">
    <div class="ts-head">
      <h3 id="ts-title" class="ts-title">La Taverne</h3>
      <span v-if="x2" class="tv-x2">{{ x2.label }} ×2</span>
    </div>
    <p v-if="failed" class="tv-note">Les jeux du jour n’ont pas pu être lus.</p>
    <template v-else>
      <ol class="ts-steps" :aria-label="today ? `${done} énigme${done > 1 ? 's' : ''} finie${done > 1 ? 's' : ''} sur ${puzzles.length}` : 'Chargement'">
        <li v-for="(p, i) in puzzles" :key="i" class="ts-step" :class="{ 'is-done': p.done }" />
      </ol>
      <p class="ts-text">
        <template v-if="today">
          {{ done }} énigme{{ done > 1 ? 's' : '' }} sur {{ puzzles.length }} finie{{ done > 1 ? 's' : '' }} ·
          {{ fmt(today.renownToday) }} de Renommée aujourd’hui<template v-if="today.streak > 0"> · série de {{ today.streak }} jour{{ today.streak > 1 ? 's' : '' }}</template>
        </template>
        <template v-else>…</template>
      </p>
      <p class="tv-note">Nouveaux jeux dans {{ countdown }}</p>
      <ButtonRoyal :to="next ? next.to : '/taverne'" block>{{ next ? `Jouer à ${next.label}` : 'Voir la Taverne' }}</ButtonRoyal>
    </template>
  </FramePanel>
</template>

<script setup>
// La carte Taverne de l'accueil (maquette N9) : énigmes du jour faites ou à faire, jeu ×2, ma
// Renommée du jour et ma série, et un bouton vers le prochain jeu à jouer.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import { useTaverneToday } from '@/composables/useTaverneToday';
import { GAMES, fmt, isFinished } from '@/utils/taverne';
import './taverne.css';

// L'état du jour partagé avec la Taverne : la carte montre tout de suite ce qui est déjà lu,
// puis le relit (audit des lenteurs : ouvrir la Taverne depuis l'accueil ne refait plus attendre).
const { today, error, load } = useTaverneToday();
const failed = computed(() => error.value && !today.value);
const countdown = ref('');

function tick() {
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Paris', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
    .formatToParts(new Date()).map((p) => [p.type, Number(p.value)]));
  const left = 24 * 60 - (parts.hour * 60 + parts.minute);
  countdown.value = `${Math.floor(left / 60)} h ${String(left % 60).padStart(2, '0')}`;
}
let timer = null;
onMounted(() => {
  tick();
  timer = setInterval(tick, 30000);
  load(true);
});
onBeforeUnmount(() => clearInterval(timer));

const playable = computed(() => (today.value?.games || []).filter((g) => GAMES[g.game]?.ready && g.available !== false));
const puzzles = computed(() => (today.value
  ? playable.value.flatMap((g) => g.puzzles.map((p) => ({ done: isFinished(p.status) })))
  : [{}, {}, {}]));
const done = computed(() => puzzles.value.filter((p) => p.done).length);
const x2 = computed(() => {
  const g = playable.value.find((x) => x.x2);
  return g ? GAMES[g.game] : null;
});
// Le prochain jeu : le ×2 s'il reste à faire, sinon le premier jeu pas fini.
const next = computed(() => {
  const open = playable.value.filter((g) => g.puzzles.some((p) => p.ready && !isFinished(p.status)));
  const g = open.find((x) => x.x2) || open[0];
  return g ? GAMES[g.game] : null;
});
</script>

<style scoped>
.ts { display: flex; flex-direction: column; gap: 12px; padding: 22px 24px; }
.ts-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.ts-title { margin: 0; font-family: var(--er-font-display); font-size: 26px; font-weight: 600; color: var(--er-gold-pale); }
.ts-steps { display: flex; gap: 6px; margin: 0; padding: 0; list-style: none; }
.ts-step { flex: 1; height: 8px; background: color-mix(in srgb, var(--er-gold) 18%, transparent); }
.ts-step.is-done { background: var(--er-gold); }
.ts-text { margin: 0; font-size: 16px; line-height: 1.5; color: var(--er-text-soft); }
</style>
