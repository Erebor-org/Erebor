<template>
  <div class="en-page tv-shell">
    <TaverneGamesNav :current="mode === 'libre' ? 'libre:AVIS' : 'AVIS:NORMAL'" />
    <div class="tv-shell-content">
      <header class="av-head">
        <div class="av-kicker">
          <Kicker size="lg">Avis de recherche · {{ mode === 'libre' ? 'mode libre' : 'énigme du jour' }}</Kicker>
          <span v-if="mode === 'jour' && view?.x2" class="tv-x2">Renommée ×2</span>
        </div>
        <h1 class="tv-h1 er-carved">{{ mode === 'libre' ? 'Le plus de cibles en 90 secondes' : 'Qui est recherché ?' }}</h1>
        <p class="tv-intro">
          <template v-if="mode === 'libre'">Les recherchés et les boss de donjon, une affiche après l’autre. Jamais la cible du jour.</template>
          <template v-else>Un monstre recherché ou un boss de donjon. L’affiche se complète au fil des essais ratés.</template>
        </p>
        <GameModeBar :mode="mode" :locked="running" @mode="setMode" />
      </header>

      <DailyPlay
        v-if="mode === 'jour'"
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
        <template #end>
          <button type="button" class="pf-btn" @click="setMode('libre')">Mode libre</button>
        </template>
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

      <FreeRunPlay
        v-else
        game="AVIS"
        slug="avis"
        kind="monsters"
        placeholder="Un recherché ou un boss : Kimbo, Mekamouth…"
        @running="running = $event"
      >
        <template #board-top="{ view: v }">
          <WantedPoster v-if="v.boardData" :data="v.boardData" :hints="v.hints" :unlocks="[]" />
        </template>
        <template #board="{ view: v }">
          <GuessList v-if="v.guesses.length" :guesses="v.guesses" />
        </template>
      </FreeRunPlay>
    </div>
  </div>
</template>

<script setup>
// Avis de recherche (maquette N4) : une affiche « Recherché » sur parchemin. Zone et niveau dès
// « Jouer » (la partie démarre au clic), puis famille, butin et silhouette après 4, 8, 12 essais
// ratés ; ils s'inscrivent sur l'affiche comme dans les indices.
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DailyPlay from '@/components/taverne/DailyPlay.vue';
import FreeRunPlay from '@/components/taverne/FreeRunPlay.vue';
import GameModeBar from '@/components/taverne/GameModeBar.vue';
import GuessList from '@/components/taverne/GuessList.vue';
import WantedPoster from '@/components/taverne/WantedPoster.vue';
import TaverneGamesNav from '@/components/taverne/TaverneGamesNav.vue';
import { useTaverneToday } from '@/composables/useTaverneToday';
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
  if (v) patchDaily('AVIS', v);
}
</script>

<style scoped>
.av-head { display: flex; flex-direction: column; gap: 10px; }
.av-head .tv-intro { margin: 0; }
.av-kicker { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.av-text { margin-bottom: 8px; color: var(--er-text-soft); }
</style>
