<template>
  <div class="en-page tv-shell">
    <TaverneGamesNav :current="mode === 'libre' ? 'libre:SORTDLE' : 'SORTDLE:NORMAL'" />
    <div class="tv-shell-content">
      <header class="sv-head">
        <div class="sv-kicker">
          <Kicker size="lg">Sortdle · {{ mode === 'libre' ? 'mode libre' : 'énigme du jour' }}</Kicker>
          <span v-if="mode === 'jour' && view?.x2" class="tv-x2">Renommée ×2</span>
        </div>
        <h1 class="tv-h1 er-carved">{{ mode === 'libre' ? 'Le plus de sorts en 90 secondes' : 'À qui est ce sort ?' }}</h1>
        <p class="tv-intro">
          <template v-if="mode === 'libre'">Pour chaque icône, trouve la classe : c’est gagné, sort suivant. Jamais l’énigme du jour.</template>
          <template v-else>L’icône d’un sort de classe, floue au départ. Trouve la classe, puis nomme le sort pour le bonus.</template>
        </p>
        <GameModeBar :mode="mode" :locked="running" @mode="setMode" />
      </header>

      <DailyPlay
        v-if="mode === 'jour'"
        game="SORTDLE"
        slug="sortdle"
        kind="spells"
        intro-title="Trouve la classe, puis le sort"
        :swatches="false"
        start-on-play
        :stop-label="inBonus ? 'Garder mes points' : ''"
        @update="onUpdate"
      >
        <template #end>
          <button type="button" class="pf-btn" @click="setMode('libre')">Mode libre</button>
        </template>
        <template #intro-facts>
          <li>L’icône d’un <strong>sort de classe</strong>, floue : elle se précise à chaque classe ratée</li>
          <li>Classe trouvée : nomme le sort en <strong>{{ BONUS_TRIES }} essais</strong> pour <strong>+{{ BONUS }}</strong>, sans dépasser le maximum</li>
        </template>
        <template #start>
          <strong>À quelle classe est ce sort ?</strong> Choisis un portrait. Chaque classe ratée rend l’icône plus nette.
        </template>

        <template #board-top="{ view: v }">
          <FramePanel v-if="v.board" variant="gradient" class="sv-board">
            <BoardImage :src="v.board" :alt="boardAlt(v)" :caption="caption(v)" />
          </FramePanel>
        </template>

        <template #input="{ view: v, busy, message, submit }">
          <SortdlePick :view="v" :busy="busy" :message="message" @submit="submit" />
        </template>

        <template #board="{ view: v }">
          <GuessList :guesses="v.guesses" :step-labels="STEP_LABELS" />
        </template>

        <template #answer="{ answer }">
          <DofusImage v-if="answer?.image" :src="serverImg(answer.image)" alt="" width="96" height="96" class="sv-answer-img" />
          <div>
            <Kicker size="sm">{{ endKicker }}</Kicker>
            <p class="sv-answer-name">{{ answer?.name }}</p>
            <p v-if="answer" class="tv-note">
              {{ answer.class }}<template v-if="answer.ap"> · {{ answer.ap }} PA</template><template v-if="answer.elements?.length"> · {{ answer.elements.join(', ') }}</template>
            </p>
            <p v-if="gotBonus" class="tv-note sv-bonus-won">Sort trouvé : +{{ BONUS }} de bonus.</p>
          </div>
        </template>

        <template #side>
          <FramePanel variant="gradient">
            <h2 class="tv-h2">Comment ça marche ?</h2>
            <p class="tv-note sv-text">Le sort est l’un des sorts d’une classe jouable, de son premier au dernier.</p>
            <p class="tv-note sv-text">Chaque classe ratée compte comme un essai raté et rend l’icône plus nette.</p>
            <p class="tv-note">La classe trouvée, l’icône devient nette et ta partie est gagnée. Le nom du sort rapporte un bonus ; tu peux aussi garder tes points.</p>
          </FramePanel>
        </template>
      </DailyPlay>

      <FreeRunPlay
        v-else
        game="SORTDLE"
        slug="sortdle"
        kind="spells"
        @running="running = $event"
      >
        <template #board-top="{ view: v }">
          <FramePanel v-if="v.board" variant="gradient" class="sv-board">
            <BoardImage :src="v.board" alt="L’icône du sort à deviner" :caption="freeCaption(v)" />
          </FramePanel>
        </template>
        <template #input="{ view: v, busy, message, submit }">
          <SortdlePick :view="v" :busy="busy" :message="message" @submit="submit" />
        </template>
        <template #board="{ view: v }">
          <GuessList v-if="v.guesses.length" :guesses="v.guesses" :step-labels="STEP_LABELS" />
        </template>
      </FreeRunPlay>
    </div>
  </div>
</template>

<script setup>
// Sortdle (maquette N5) : l'icône d'un sort, floue (préparée par le serveur, servie par jeton).
// Étape 1, la grille des classes ; étape 2, le bonus : le nom du sort parmi ceux de la classe,
// sans leurs icônes. Le serveur dit l'étape (boardData.step) et juge chaque essai.
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import DailyPlay from '@/components/taverne/DailyPlay.vue';
import FreeRunPlay from '@/components/taverne/FreeRunPlay.vue';
import GameModeBar from '@/components/taverne/GameModeBar.vue';
import BoardImage from '@/components/taverne/BoardImage.vue';
import GuessList from '@/components/taverne/GuessList.vue';
import SortdlePick from '@/components/taverne/boards/SortdlePick.vue';
import TaverneGamesNav from '@/components/taverne/TaverneGamesNav.vue';
import { useTaverneToday } from '@/composables/useTaverneToday';
import { isFinished, serverImg } from '@/utils/taverne';
import '@/components/taverne/taverne.css';

const BONUS = 10;
const BONUS_TRIES = 3;
const STEP_LABELS = { class: 'Classe', spell: 'Sort (bonus)' };

// ?mode=libre : le mode libre, choisi en haut comme pour Dofusdle ; une partie libre en cours le fige.
const route = useRoute();
const router = useRouter();
const mode = computed(() => (route.query.mode === 'libre' ? 'libre' : 'jour'));
const setMode = (m) => router.replace({ query: { ...route.query, mode: m === 'libre' ? 'libre' : undefined } });
const running = ref(false);

const view = ref(null);
const { patchDaily } = useTaverneToday();
function onUpdate(v) {
  view.value = v;
  if (v) patchDaily('SORTDLE', v);
}

const finishedOf = (v) => isFinished(v?.status);
const stepOf = (v) => v?.boardData?.step || 'class';
const inBonus = computed(() => !finishedOf(view.value) && stepOf(view.value) === 'spell');
const gotBonus = computed(() => (view.value?.guesses || []).some((g) => g.guess.step === 'spell' && g.guess.right));

function caption(v) {
  if (finishedOf(v)) return 'L’icône du sort.';
  if (stepOf(v) === 'spell') return 'L’icône nette : quel est ce sort ?';
  const m = v.misses ?? 0;
  return m ? `${m} classe${m > 1 ? 's' : ''} ratée${m > 1 ? 's' : ''} : l’icône se précise.` : 'L’icône, floue. Elle se précise à chaque classe ratée.';
}
// Mode libre : la même icône floue (Facile, Difficile), ou déformée sans jamais se préciser (Expert).
const freeCaption = (v) => (v.difficulty === 'EXPERT' ? 'Icône déformée : elle ne se précise pas.' : caption(v));
const boardAlt = (v) => (finishedOf(v) ? `L’icône du sort ${v.answer?.name || ''}` : 'L’icône du sort à deviner');

const endKicker = computed(() => {
  const s = view.value?.status;
  if (s === 'GAGNEE') return gotBonus.value ? 'Classe et sort trouvés !' : 'Classe trouvée ! Le sort était';
  return { PERDUE: 'Perdu : c’était', ABANDON: 'Abandon : c’était' }[s] || '';
});
</script>

<style scoped>
.sv-head { display: flex; flex-direction: column; gap: 10px; }
.sv-head .tv-intro { margin: 0; }
.sv-kicker { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.sv-board { padding: 14px; }
/* L'icône du jeu fait 96 px : on l'agrandit un peu, sans la pixeliser. */
.sv-board :deep(.bi-img) { min-width: 0; width: 192px; max-width: 100%; height: auto; }
.sv-text { margin-bottom: 8px; color: var(--er-text-soft); }
.sv-answer-img { width: 96px; height: 96px; object-fit: contain; }
.sv-answer-name { margin: 2px 0; font-family: var(--er-font-display); font-size: 28px; font-weight: 700; color: var(--er-gold-pale); }
.sv-bonus-won { color: var(--er-gold-light); }
</style>
