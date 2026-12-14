<template>
  <div class="en-page tv-shell">
    <TaverneGamesNav current="FRAGMENT:NORMAL" />
    <div class="tv-shell-content">
      <header class="fv-head">
        <div class="fv-kicker">
          <Kicker size="lg">Fragment · énigme du jour</Kicker>
          <span v-if="view?.x2" class="tv-x2">Renommée ×2</span>
        </div>
        <h1 class="tv-h1 er-carved">À qui est ce morceau ?</h1>
        <p class="tv-intro">Un boss de donjon ou l’illustration d’une classe. À chaque essai raté, le cadre s’élargit.</p>
      </header>

      <DailyPlay
        game="FRAGMENT"
        slug="fragment"
        kind="fragment"
        intro-title="Trouve le boss ou la classe du jour"
        placeholder="Un boss de donjon ou une classe"
        :swatches="false"
        start-on-play
        @update="onUpdate"
      >
        <template #intro-facts>
          <li>Un <strong>morceau</strong> d’image : un boss de donjon, ou le dieu d’une classe</li>
        </template>
        <template #start>
          <strong>Que montre ce morceau ?</strong> Propose un boss de donjon ou une classe. Chaque essai raté élargit le cadre.
        </template>
        <template #board-top="{ view: v }">
          <FramePanel v-if="v.board" variant="gradient" class="fv-board">
            <BoardImage :src="v.board" :alt="finishedOf(v) ? `L’image entière : ${v.answer?.name || ''}` : 'Un morceau de l’image à deviner'" :caption="caption(v)" />
          </FramePanel>
        </template>
        <template #board="{ view: v }">
          <GuessList :guesses="v.guesses" />
        </template>
        <template #answer="{ answer }">
          <DofusImage v-if="answer?.image" :src="serverImg(answer.image)" alt="" width="96" height="96" class="fv-answer-img" />
          <div>
            <Kicker size="sm">{{ endKicker }}</Kicker>
            <p class="fv-answer-name">{{ answer?.name }}</p>
            <p v-if="answer" class="tv-note">{{ answer.type }}<template v-if="answer.level"> · niveau {{ answer.level }}</template></p>
          </div>
        </template>
        <template #side>
          <FramePanel variant="gradient">
            <h2 class="tv-h2">Qui est dans l’énigme ?</h2>
            <p class="tv-note fv-text">Les boss de donjon du bestiaire, et les classes jouables par l’illustration de leur dieu.</p>
            <p class="tv-note">Le cadre part d’un point de l’image et s’agrandit à chaque essai raté. À la fin, l’image entière.</p>
          </FramePanel>
        </template>
      </DailyPlay>
    </div>
  </div>
</template>

<script setup>
// Fragment (maquette N4) : un morceau d'image préparé par le serveur (découpé, servi par jeton),
// qui s'élargit à chaque essai raté. La partie démarre à « Jouer », pour montrer le morceau.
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

const view = ref(null);
const { patchDaily } = useTaverneToday();
function onUpdate(v) {
  view.value = v;
  if (v) patchDaily('FRAGMENT', v);
}
const finishedOf = (v) => isFinished(v?.status);
const caption = (v) => (finishedOf(v) ? 'L’image entière.' : `Cadre ${Math.min(15, (v.misses ?? 0) + 1)} sur 16`);
const endKicker = computed(() => ({ GAGNEE: 'Trouvé !', PERDUE: 'Perdu : c’était', ABANDON: 'Abandon : c’était' }[view.value?.status] || ''));
</script>

<style scoped>
.fv-head { display: flex; flex-direction: column; gap: 10px; }
.fv-head .tv-intro { margin: 0; }
.fv-kicker { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.fv-board { padding: 14px; }
.fv-text { margin-bottom: 8px; color: var(--er-text-soft); }
.fv-answer-img { width: 96px; height: 96px; object-fit: contain; }
.fv-answer-name { margin: 2px 0; font-family: var(--er-font-display); font-size: 28px; font-weight: 700; color: var(--er-gold-pale); }
</style>
