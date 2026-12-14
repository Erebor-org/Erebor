<template>
  <div class="en-page tv-shell">
    <TaverneGamesNav current="AVIS:NORMAL" />
    <div class="tv-shell-content">
      <header class="av-head">
        <div class="av-kicker">
          <Kicker size="lg">Avis de recherche · énigme du jour</Kicker>
          <span v-if="view?.x2" class="tv-x2">Renommée ×2</span>
        </div>
        <h1 class="tv-h1 er-carved">Qui est recherché ?</h1>
        <p class="tv-intro">Un monstre recherché ou un boss de donjon. L’affiche se complète au fil des essais ratés.</p>
      </header>

      <DailyPlay
        game="AVIS"
        slug="avis"
        kind="monsters"
        level="NORMAL"
        intro-title="Trouve la cible de l’affiche"
        placeholder="Un recherché ou un boss : Kimbo, Mekamouth…"
        :swatches="false"
        start-on-play
        @update="onUpdate"
      >
        <template #intro-facts>
          <li>L’affiche montre <strong>la zone et le niveau</strong> dès que tu cliques sur « Jouer »</li>
        </template>
        <template #start>
          <strong>Qui est la cible ?</strong> Propose un monstre recherché ou un boss de donjon.
        </template>
        <template #board-top="{ view: v }">
          <WantedPoster v-if="v.boardData" :data="v.boardData" :hints="v.hints" :unlocks="v.hintUnlocks || []" :answer="v.answer" />
        </template>
        <template #board="{ view: v }">
          <GuessList :guesses="v.guesses" />
        </template>
        <template #side>
          <FramePanel variant="gradient">
            <h2 class="tv-h2">Qui est dans l’énigme ?</h2>
            <p class="tv-note av-text">Les monstres recherchés (avis de recherche du jeu) et les boss de donjon.</p>
            <p class="tv-note">L’affiche n’a pas de prime : seule la bonne réponse compte.</p>
          </FramePanel>
        </template>
      </DailyPlay>
    </div>
  </div>
</template>

<script setup>
// Avis de recherche (maquette N4) : une affiche « Recherché » sur parchemin. Zone et niveau dès
// « Jouer » (la partie démarre au clic), puis famille, butin et silhouette après 4, 8, 12 essais
// ratés ; ils s'inscrivent sur l'affiche comme dans les indices.
import { ref } from 'vue';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DailyPlay from '@/components/taverne/DailyPlay.vue';
import GuessList from '@/components/taverne/GuessList.vue';
import WantedPoster from '@/components/taverne/WantedPoster.vue';
import TaverneGamesNav from '@/components/taverne/TaverneGamesNav.vue';
import { useTaverneToday } from '@/composables/useTaverneToday';
import '@/components/taverne/taverne.css';

const view = ref(null);
const { patchDaily } = useTaverneToday();
function onUpdate(v) {
  view.value = v;
  if (v) patchDaily('AVIS', v);
}
</script>

<style scoped>
.av-head { display: flex; flex-direction: column; gap: 10px; }
.av-head .tv-intro { margin: 0; }
.av-kicker { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.av-text { margin-bottom: 8px; color: var(--er-text-soft); }
</style>
