<template>
  <div class="en-page tv-page">
    <RouterLink to="/taverne" class="en-back">← La Taverne</RouterLink>

    <DailyPlay
      v-if="mode === 'jour'"
      ref="playRef"
      game="DOFUSDLE"
      slug="dofusdle"
      kind="monsters"
      :level="level"
      :placeholder="LEVELS[level].placeholder"
      :hint-note="level === 'EXPERT' ? ' (Expert)' : ''"
      @update="onUpdate"
    >
      <template #head>
        <header>
          <Kicker size="lg">Dofusdle · énigmes du jour</Kicker>
          <h1 class="tv-h1 er-carved">Quel est ce monstre ?</h1>
          <p class="tv-intro">
            {{ level === 'EXPERT' ? 'Expert : tout le bestiaire, archimonstres et monstres de quête compris, points ×1,5.' : 'Normal : les boss de donjon et les monstres recherchés (avis de recherche).' }}
            Chaque essai colore ses traits. Vert : identique · Or : proche · Rouge : différent.
          </p>
        </header>
        <div class="en-seg dv-levels" role="group" aria-label="Énigme">
          <button v-for="l in ['NORMAL', 'EXPERT']" :key="l" type="button" :aria-pressed="level === l ? 'true' : 'false'" @click="setLevel(l)">
            {{ levelButton(l) }}
          </button>
        </div>
      </template>
      <template #end="{ view }">
        <ButtonRoyal v-if="view.level === 'NORMAL' && !expertDone" size="sm" @click="setLevel('EXPERT')">Tenter l’Expert</ButtonRoyal>
        <button type="button" class="pf-btn" @click="setMode('libre')">Mode libre</button>
      </template>
      <template #side-top>
        <ModePanel :mode="mode" @mode="setMode">
          <dl class="dv-pools">
            <div class="dv-pool"><dt>Normal <span>50 max</span></dt><dd>{{ LEVELS.NORMAL.pool }}</dd></div>
            <div class="dv-pool dv-pool--expert"><dt>Expert <span>×1,5 · 75 max</span></dt><dd>{{ LEVELS.EXPERT.pool }}</dd></div>
          </dl>
          <p class="tv-note">Chaque jour, une énigme Normal et une énigme Expert, chacune jouable une fois. Le mode libre propose les mêmes deux viviers, avec ses propres records.</p>
        </ModePanel>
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
      :difficulties="['NORMAL', 'EXPERT']"
      :initial-difficulty="level"
      :placeholder="LEVELS[level].placeholder"
    >
      <template #head>
        <header>
          <Kicker size="lg">Dofusdle · mode libre</Kicker>
          <h1 class="tv-h1 er-carved">Le plus de monstres en 90 secondes</h1>
        </header>
      </template>
      <template #side-top>
        <ModePanel :mode="mode" @mode="setMode" />
      </template>
    </FreeRunPlay>
  </div>
</template>

<script setup>
// Dofusdle (maquette N2) : deux énigmes par jour, Normal et Expert, chacune jouable une fois ; et
// la course libre. ?niveau=expert et ?mode=libre gardent le choix dans l'adresse.
import { computed, onMounted, reactive } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DailyPlay from '@/components/taverne/DailyPlay.vue';
import ModePanel from '@/components/taverne/ModePanel.vue';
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

const expertDone = computed(() => isFinished(states.EXPERT?.status));

function levelButton(l) {
  const s = states[l];
  const base = l === 'NORMAL' ? 'Normal · boss et recherchés' : 'Expert · tout le bestiaire · ×1,5';
  if (!s?.status) return base;
  if (isFinished(s.status)) return `${base} · ${STATUS_LABELS[s.status]}${s.score != null ? ` ${s.score}` : ''}`;
  return `${base} · en cours`;
}

</script>

<style scoped>
.tv-page { display: flex; flex-direction: column; gap: 14px; }
.dv-levels { align-self: flex-start; }
.dv-pools { display: flex; flex-direction: column; gap: 10px; margin: 0 0 12px; }
.dv-pool { padding: 10px 12px; border: 1px solid var(--er-line); }
.dv-pool--expert { border-color: var(--er-rarity-epique); }
.dv-pool dt { display: flex; justify-content: space-between; font-weight: 700; color: var(--er-text); }
.dv-pool dt span { font-size: 14px; color: var(--er-gold-pale); }
.dv-pool dd { margin: 4px 0 0; font-size: 14px; color: var(--er-muted); }
</style>
