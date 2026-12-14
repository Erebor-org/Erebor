<template>
  <div class="en-page tv-page">
    <RouterLink to="/taverne" class="en-back">← La Taverne</RouterLink>

    <header class="dv-head">
      <Kicker size="lg">{{ mode === 'libre' ? 'Dofusdle · mode libre' : 'Dofusdle · énigmes du jour' }}</Kicker>
      <h1 class="tv-h1 er-carved">{{ mode === 'libre' ? 'Le plus de monstres en 90 secondes' : 'Quel est ce monstre ?' }}</h1>
      <p class="tv-intro">
        <template v-if="mode === 'libre'">Les mêmes viviers que les énigmes du jour, sans jamais l’énigme du jour elle-même.</template>
        <template v-else>
          Chaque jour, une énigme Normal et une énigme Expert (points ×1,5), chacune jouable une fois.
          Chaque essai colore ses traits. Vert : identique · Or : proche · Rouge : différent.
        </template>
      </p>
      <GameModeBar :mode="mode" :levels="levelOptions" :level="level" :locked="running" @mode="setMode" @level="setLevel" />
      <p class="tv-note dv-pool">{{ LEVELS[level].label }} : {{ LEVELS[level].pool.toLowerCase() }}.</p>
    </header>

    <DailyPlay
      v-if="mode === 'jour'"
      game="DOFUSDLE"
      slug="dofusdle"
      kind="monsters"
      :level="level"
      :placeholder="LEVELS[level].placeholder"
      @update="onUpdate"
    >
      <template #end="{ view }">
        <ButtonRoyal v-if="view.level === 'NORMAL' && !expertDone" size="sm" @click="setLevel('EXPERT')">Tenter l’Expert</ButtonRoyal>
        <button type="button" class="pf-btn" @click="setMode('libre')">Mode libre</button>
      </template>
      <template #side>
        <FramePanel variant="gradient">
          <h2 class="tv-h2 tv-h2--row">Aujourd’hui <span class="tv-tag">{{ players[level] }} joueur{{ players[level] > 1 ? 's' : '' }}</span></h2>
          <p class="tv-note">Aucun nom de monstre n’apparaît ici avant minuit : les réponses d’hier sont sur la page de la Taverne.</p>
        </FramePanel>
      </template>
    </DailyPlay>

    <FreeRunPlay
      v-else
      game="DOFUSDLE"
      slug="dofusdle"
      kind="monsters"
      noun="monstres"
      :difficulties="['NORMAL', 'EXPERT']"
      :initial-difficulty="level"
      :choose-difficulty="false"
      :placeholder="LEVELS[level].placeholder"
      @running="running = $event"
    />
  </div>
</template>

<script setup>
// Dofusdle (maquette N2) : deux énigmes par jour, Normal et Expert, chacune jouable une fois ; et
// le mode libre. Le mode et le niveau se choisissent en haut, au même endroit pour les deux modes ;
// ?niveau=expert et ?mode=libre gardent le choix dans l'adresse.
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DailyPlay from '@/components/taverne/DailyPlay.vue';
import GameModeBar from '@/components/taverne/GameModeBar.vue';
import FreeRunPlay from '@/components/taverne/FreeRunPlay.vue';
import { taverne } from '@/services/taverneApi';
import { LEVELS, STATUS_LABELS, isFinished } from '@/utils/taverne';
import '@/components/taverne/taverne.css';

const route = useRoute();
const router = useRouter();

const level = computed(() => (route.query.niveau === 'expert' ? 'EXPERT' : 'NORMAL'));
const mode = computed(() => (route.query.mode === 'libre' ? 'libre' : 'jour'));

const setLevel = (l) => router.replace({ query: { ...route.query, niveau: l === 'EXPERT' ? 'expert' : undefined } });
const setMode = (m) => router.replace({ query: { ...route.query, mode: m === 'libre' ? 'libre' : undefined } });

// L'état des deux énigmes du jour (bascule) et le nombre de joueurs : GET /taverne/today.
const states = reactive({ NORMAL: null, EXPERT: null });
const players = reactive({ NORMAL: 0, EXPERT: 0 });
onMounted(async () => {
  try {
    const today = await taverne.today();
    const game = today.games.find((g) => g.game === 'DOFUSDLE');
    for (const p of game?.puzzles || []) {
      states[p.level] = p;
      players[p.level] = p.players;
    }
  } catch {
    // la bascule reste sans état
  }
});

function onUpdate(view) {
  if (!view) return;
  states[view.level] = { ...(states[view.level] || {}), status: view.status, score: view.score };
}

// Une partie libre en cours fige le mode et le niveau.
const running = ref(false);

const levelOptions = computed(() => ['NORMAL', 'EXPERT'].map((l) => ({ value: l, label: mode.value === 'libre' ? LEVELS[l].label : levelButton(l) })));

const expertDone = computed(() => isFinished(states.EXPERT?.status));

function levelButton(l) {
  const s = states[l];
  const base = l === 'NORMAL' ? 'Normal · 50 max' : 'Expert · ×1,5 · 75 max';
  if (!s?.status) return base;
  if (isFinished(s.status)) return `${base} · ${STATUS_LABELS[s.status]}${s.score != null ? ` ${s.score}` : ''}`;
  return `${base} · en cours`;
}

</script>

<style scoped>
.tv-page { display: flex; flex-direction: column; gap: 14px; }
.dv-head { display: flex; flex-direction: column; gap: 10px; }
.dv-head .tv-intro { margin: 0; }
.dv-pool { margin: 0; }
</style>
