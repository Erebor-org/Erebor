<template>
  <div class="en-page tv-shell">
    <TaverneGamesNav :current="mode === 'libre' ? 'libre:PANOPLIE' : 'PANOPLIE:NORMAL'" />
    <div class="tv-shell-content">
      <header class="pv-head">
        <div class="pv-kicker">
          <Kicker size="lg">Panoplie · {{ mode === 'libre' ? 'mode libre' : 'énigme du jour' }}</Kicker>
          <span v-if="mode === 'jour' && view?.x2" class="tv-x2">Renommée ×2</span>
        </div>
        <h1 class="tv-h1 er-carved">{{ mode === 'libre' ? 'Le plus de pièces en 90 secondes' : 'Retrouve toutes les pièces' }}</h1>
        <p class="tv-intro">
          <template v-if="mode === 'libre'">Chaque pièce trouvée compte ; la panoplie complète, la suivante arrive. Jamais celle du jour.</template>
          <template v-else>Le nom d’une panoplie et ses emplacements vides. Chaque pièce trouvée remplit le sien ; seules les mauvaises pièces comptent.</template>
        </p>
        <GameModeBar :mode="mode" :locked="running" @mode="setMode" />
      </header>

      <DailyPlay
        v-if="mode === 'jour'"
        game="PANOPLIE"
        slug="panoplie"
        kind="text"
        intro-title="Retrouve les pièces de la panoplie du jour"
        placeholder="Le nom d’une pièce : Coiffe du Bouftou…"
        :swatches="false"
        start-on-play
        @update="onUpdate"
      >
        <template #end>
          <button type="button" class="pf-btn" @click="setMode('libre')">Mode libre</button>
        </template>
        <template #intro-facts>
          <li>Une <strong>panoplie</strong> du niveau 100 à 200 : son nom et ses emplacements</li>
          <li>Une pièce trouvée <strong>ne compte pas</strong> comme essai raté</li>
        </template>
        <template #start>
          <strong>Quelles sont ses pièces ?</strong> Propose-les une à une. Une pièce juste remplit son emplacement.
        </template>

        <template #board-top="{ view: v }">
          <PanoplieBoard v-if="v.boardData" :view="v" />
        </template>

        <template #board="{ view: v }">
          <GuessList :guesses="v.guesses" />
        </template>

        <template #answer="{ answer }">
          <DofusImage v-if="answer?.image" :src="serverImg(answer.image)" alt="" width="96" height="96" class="pv-answer-img" />
          <div>
            <Kicker size="sm">{{ endKicker }}</Kicker>
            <p class="pv-answer-name">{{ answer?.name }}</p>
            <p v-if="answer" class="tv-note">Niveau {{ answer.level }} · {{ answer.pieces?.length }} pièces, toutes sur le plateau.</p>
          </div>
        </template>

        <template #side>
          <FramePanel variant="gradient">
            <h2 class="tv-h2">Comment ça marche ?</h2>
            <p class="tv-note pv-text">Écris le nom d’une pièce : ni la casse, ni les accents, ni les petites fautes ne comptent. Un nom qui ne ressemble à aucun objet ne coûte rien.</p>
            <p class="tv-note pv-text">Une mauvaise pièce est un essai raté. Une bonne remplit son emplacement et ne coûte rien.</p>
            <p class="tv-note">Les indices montrent le niveau des pièces, puis le type de chaque emplacement, puis la première lettre de chaque pièce.</p>
          </FramePanel>
        </template>
      </DailyPlay>

      <FreeRunPlay
        v-else
        game="PANOPLIE"
        slug="panoplie"
        kind="text"
        placeholder="Le nom d’une pièce : Coiffe du Bouftou…"
        @running="running = $event"
      >
        <template #board-top="{ view: v }">
          <PanoplieBoard v-if="v.boardData" :view="v" />
        </template>
        <template #board="{ view: v }">
          <GuessList v-if="v.guesses.length" :guesses="v.guesses" />
        </template>
      </FreeRunPlay>
    </div>
  </div>
</template>

<script setup>
// Panoplie (maquette N4) : le nom d'une panoplie et ses emplacements. Le serveur dit quelles
// pièces sont trouvées (boardData) ; les indices 2 et 3 (types, premières lettres) s'inscrivent
// dans les emplacements vides.
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import DailyPlay from '@/components/taverne/DailyPlay.vue';
import FreeRunPlay from '@/components/taverne/FreeRunPlay.vue';
import GameModeBar from '@/components/taverne/GameModeBar.vue';
import GuessList from '@/components/taverne/GuessList.vue';
import PanoplieBoard from '@/components/taverne/boards/PanoplieBoard.vue';
import TaverneGamesNav from '@/components/taverne/TaverneGamesNav.vue';
import { useTaverneToday } from '@/composables/useTaverneToday';
import { serverImg } from '@/utils/taverne';
import '@/components/taverne/taverne.css';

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
  if (v) patchDaily('PANOPLIE', v);
}

const endKicker = computed(() => ({ GAGNEE: 'Panoplie complète !', PERDUE: 'Perdu : c’était', ABANDON: 'Abandon : c’était' }[view.value?.status] || ''));
</script>

<style scoped>
.pv-head { display: flex; flex-direction: column; gap: 10px; }
.pv-head .tv-intro { margin: 0; }
.pv-kicker { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.pv-text { margin-bottom: 8px; color: var(--er-text-soft); }
.pv-answer-img { width: 96px; height: 96px; object-fit: contain; }
.pv-answer-name { margin: 2px 0; font-family: var(--er-font-display); font-size: 28px; font-weight: 700; color: var(--er-gold-pale); }
</style>
