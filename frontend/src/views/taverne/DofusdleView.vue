<template>
  <div class="en-page tv-shell">
    <TaverneGamesNav :current="mode === 'libre' ? 'libre:DOFUSDLE' : `DOFUSDLE:${level}`" />
    <div class="tv-shell-content">
      <header class="dv-head">
        <Kicker size="lg">{{ mode === 'libre' ? 'Dofusdle · mode libre' : 'Dofusdle · énigmes du jour' }}</Kicker>
        <h1 class="tv-h1 er-carved">{{ mode === 'libre' ? 'Le plus de monstres en 90 secondes' : 'Quel est ce monstre ?' }}</h1>
        <p class="tv-intro">
          <template v-if="mode === 'libre'">Les mêmes viviers que les énigmes du jour, sans jamais l’énigme du jour elle-même.</template>
          <template v-else>
            Chaque jour, une énigme Normal et une énigme Expert (points ×1,5), chacune jouable une fois.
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
          <ButtonRoyal v-if="view.level === 'NORMAL' && !expertDone" size="sm" @click="setLevel('EXPERT')">Jouer l’énigme Expert</ButtonRoyal>
          <ButtonRoyal v-else-if="view.level === 'EXPERT' && !normalDone" size="sm" @click="setLevel('NORMAL')">Jouer l’énigme Normal</ButtonRoyal>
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
  </div>
</template>

<script setup>
// Dofusdle (maquette N2) : deux énigmes par jour, Normal et Expert, chacune jouable une fois ; et
// le mode libre. Le mode et le niveau se choisissent en haut, au même endroit pour les deux modes ;
// ?niveau=expert et ?mode=libre gardent le choix dans l'adresse.
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DailyPlay from '@/components/taverne/DailyPlay.vue';
import GameModeBar from '@/components/taverne/GameModeBar.vue';
import FreeRunPlay from '@/components/taverne/FreeRunPlay.vue';
import TaverneGamesNav from '@/components/taverne/TaverneGamesNav.vue';
import { useTaverneToday } from '@/composables/useTaverneToday';
import { LEVELS, isFinished } from '@/utils/taverne';
import '@/components/taverne/taverne.css';

const route = useRoute();
const router = useRouter();

const level = computed(() => (route.query.niveau === 'expert' ? 'EXPERT' : 'NORMAL'));
const mode = computed(() => (route.query.mode === 'libre' ? 'libre' : 'jour'));

const setLevel = (l) => router.replace({ query: { ...route.query, niveau: l === 'EXPERT' ? 'expert' : undefined } });
const setMode = (m) => router.replace({ query: { ...route.query, mode: m === 'libre' ? 'libre' : undefined } });

// L'état des deux énigmes du jour (bascule, colonne) et le nombre de joueurs : GET /taverne/today,
// partagé avec la colonne des jeux et mis à jour à chaque essai.
const { today, patchDaily } = useTaverneToday();
const dofusdle = computed(() => today.value?.games.find((g) => g.game === 'DOFUSDLE')?.puzzles || []);
const states = computed(() => Object.fromEntries(dofusdle.value.map((p) => [p.level, p])));
const players = computed(() => ({ NORMAL: states.value.NORMAL?.players || 0, EXPERT: states.value.EXPERT?.players || 0 }));

function onUpdate(view) {
  if (view) patchDaily('DOFUSDLE', view);
}

// Une partie libre en cours fige le mode et le niveau.
const running = ref(false);

const levelOptions = computed(() => ['NORMAL', 'EXPERT'].map((l) => ({ value: l, label: mode.value === 'libre' ? LEVELS[l].label : levelButton(l) })));

const expertDone = computed(() => isFinished(states.value.EXPERT?.status));
const normalDone = computed(() => isFinished(states.value.NORMAL?.status));

// Le bouton dit où en est l'énigme, sans chiffre : le score maximum est dans la carte de départ.
const LEVEL_STATES = { GAGNEE: 'trouvé ✓', PERDUE: 'perdu', ABANDON: 'abandonné', EN_COURS: 'en cours' };
function levelButton(l) {
  const base = l === 'NORMAL' ? 'Normal' : 'Expert · ×1,5';
  return `${base} · ${LEVEL_STATES[states.value[l]?.status] || 'à jouer'}`;
}

</script>

<style scoped>
.dv-head { display: flex; flex-direction: column; gap: 10px; }
.dv-head .tv-intro { margin: 0; }
.dv-pool { margin: 0; }
</style>
