<template>
  <div class="en-page tv-shell">
    <TaverneGamesNav current="SORTDLE:NORMAL" />
    <div class="tv-shell-content">
      <header class="sv-head">
        <div class="sv-kicker">
          <Kicker size="lg">Sortdle · énigme du jour</Kicker>
          <span v-if="view?.x2" class="tv-x2">Renommée ×2</span>
        </div>
        <h1 class="tv-h1 er-carved">À qui est ce sort ?</h1>
        <p class="tv-intro">L’icône d’un sort de classe, floue au départ. Trouve la classe, puis nomme le sort pour le bonus.</p>
      </header>

      <DailyPlay
        game="SORTDLE"
        slug="sortdle"
        kind="spells"
        intro-title="Trouve la classe, puis le sort"
        :swatches="false"
        start-on-play
        :stop-label="inBonus ? 'Garder mes points' : ''"
        @update="onUpdate"
      >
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
          <FramePanel variant="gradient" class="sv-pick">
            <template v-if="stepOf(v) === 'class'">
              <h2 class="tv-h2">Quelle classe ?</h2>
              <ul class="sv-classes">
                <li v-for="c in v.boardData?.classes || []" :key="c.id">
                  <button
                    type="button"
                    class="sv-class"
                    :class="{ 'is-tried': tried(v, 'class').has(c.id) }"
                    :disabled="busy || tried(v, 'class').has(c.id)"
                    :aria-label="tried(v, 'class').has(c.id) ? `${c.name} (déjà proposée)` : c.name"
                    @click="submit(c.id)"
                  >
                    <DofusImage :src="serverImg(c.image)" alt="" width="54" height="56" class="sv-head-img" placeholder />
                    <span class="sv-class-name">{{ c.name }}</span>
                    <span v-if="tried(v, 'class').has(c.id)" class="sv-x" aria-hidden="true">×</span>
                  </button>
                </li>
              </ul>
            </template>
            <template v-else>
              <h2 class="tv-h2">Bonus : quel est ce sort ?</h2>
              <p class="tv-note sv-bonus-note">
                <strong>{{ foundClass(v) }}</strong> : trouvé, ta partie est gagnée.
                Nomme le sort pour <strong>+{{ v.boardData?.bonus }}</strong> :
                encore <strong>{{ v.boardData?.bonusLeft }}</strong> essai{{ v.boardData?.bonusLeft > 1 ? 's' : '' }}, jamais comptés comme ratés.
              </p>
              <ul class="sv-spells">
                <li v-for="s in v.boardData?.spells || []" :key="s.id">
                  <button
                    type="button"
                    class="sv-spell"
                    :class="{ 'is-tried': tried(v, 'spell').has(s.id) }"
                    :disabled="busy || tried(v, 'spell').has(s.id)"
                    :aria-label="tried(v, 'spell').has(s.id) ? `${s.name} (déjà proposé)` : s.name"
                    @click="submit(s.id)"
                  >
                    {{ s.name }}<span v-if="tried(v, 'spell').has(s.id)" aria-hidden="true"> ×</span>
                  </button>
                </li>
              </ul>
            </template>
            <p v-if="message" class="tv-error" role="alert">{{ message }}</p>
          </FramePanel>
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
    </div>
  </div>
</template>

<script setup>
// Sortdle (maquette N5) : l'icône d'un sort, floue (préparée par le serveur, servie par jeton).
// Étape 1, la grille des classes ; étape 2, le bonus : le nom du sort parmi ceux de la classe,
// sans leurs icônes. Le serveur dit l'étape (boardData.step) et juge chaque essai.
import { computed, ref } from 'vue';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import DailyPlay from '@/components/taverne/DailyPlay.vue';
import BoardImage from '@/components/taverne/BoardImage.vue';
import GuessList from '@/components/taverne/GuessList.vue';
import TaverneGamesNav from '@/components/taverne/TaverneGamesNav.vue';
import { useTaverneToday } from '@/composables/useTaverneToday';
import { isFinished, serverImg } from '@/utils/taverne';
import '@/components/taverne/taverne.css';

const BONUS = 10;
const BONUS_TRIES = 3;
const STEP_LABELS = { class: 'Classe', spell: 'Sort (bonus)' };

const view = ref(null);
const { patchDaily } = useTaverneToday();
function onUpdate(v) {
  view.value = v;
  if (v) patchDaily('SORTDLE', v);
}

const finishedOf = (v) => isFinished(v?.status);
const stepOf = (v) => v?.boardData?.step || 'class';
const inBonus = computed(() => !finishedOf(view.value) && stepOf(view.value) === 'spell');
const tried = (v, step) => new Set((v?.guesses || []).filter((g) => g.guess.step === step).map((g) => g.guess.id));
const foundClass = (v) => (v?.guesses || []).find((g) => g.guess.step === 'class' && g.guess.right)?.guess.name || '';
const gotBonus = computed(() => (view.value?.guesses || []).some((g) => g.guess.step === 'spell' && g.guess.right));

function caption(v) {
  if (finishedOf(v)) return 'L’icône du sort.';
  if (stepOf(v) === 'spell') return 'L’icône nette : quel est ce sort ?';
  const m = v.misses ?? 0;
  return m ? `${m} classe${m > 1 ? 's' : ''} ratée${m > 1 ? 's' : ''} : l’icône se précise.` : 'L’icône, floue. Elle se précise à chaque classe ratée.';
}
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
.sv-pick { display: flex; flex-direction: column; gap: 12px; padding: 16px; }
.sv-pick .tv-h2 { margin: 0; }
.sv-classes { display: grid; grid-template-columns: repeat(auto-fill, minmax(74px, 1fr)); gap: 8px; margin: 0; padding: 0; list-style: none; }
.sv-class {
  position: relative; display: flex; flex-direction: column; align-items: center; gap: 4px; width: 100%;
  min-height: 86px; padding: 8px 2px; border: 1px solid var(--er-line); background: var(--er-panel-2); color: var(--er-text);
  cursor: pointer;
}
.sv-class:hover:not(:disabled), .sv-class:focus-visible { border-color: var(--er-gold); color: var(--er-gold-pale); }
.sv-class:disabled { cursor: default; }
.sv-class.is-tried { opacity: 0.45; border-color: var(--er-guess-bad); }
.sv-head-img { width: 54px; height: 56px; object-fit: contain; }
.sv-class-name { font-size: 13px; font-weight: 600; text-align: center; }
.sv-x { position: absolute; top: 4px; right: 6px; font-size: 16px; font-weight: 700; color: var(--er-gold-pale); }
.sv-bonus-note { margin: 0; color: var(--er-text-soft); }
.sv-spells { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; padding: 0; list-style: none; }
.sv-spell {
  min-height: 44px; padding: 8px 14px; border: 1px solid var(--er-line); background: var(--er-panel-2);
  color: var(--er-text); font-size: 15px; font-weight: 600; cursor: pointer;
}
.sv-spell:hover:not(:disabled), .sv-spell:focus-visible { border-color: var(--er-gold); color: var(--er-gold-pale); }
.sv-spell.is-tried { opacity: 0.45; border-color: var(--er-guess-bad); text-decoration: line-through; cursor: default; }
.sv-text { margin-bottom: 8px; color: var(--er-text-soft); }
.sv-answer-img { width: 96px; height: 96px; object-fit: contain; }
.sv-answer-name { margin: 2px 0; font-family: var(--er-font-display); font-size: 28px; font-weight: 700; color: var(--er-gold-pale); }
.sv-bonus-won { color: var(--er-gold-light); }
</style>
