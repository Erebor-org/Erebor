<template>
  <div class="en-page tv-shell">
    <TaverneGamesNav :current="mode === 'libre' ? 'libre:ARTISAN' : 'ARTISAN:NORMAL'" />
    <div class="tv-shell-content">
      <header class="av-head">
        <div class="av-kicker">
          <Kicker size="lg">Chaîne d’artisan · {{ mode === 'libre' ? 'mode libre' : 'énigme du jour' }}</Kicker>
          <span v-if="mode === 'jour' && view?.x2" class="tv-x2">Renommée ×2</span>
        </div>
        <h1 class="tv-h1 er-carved">{{ mode === 'libre' ? 'Le plus de maillons en 90 secondes' : 'Relie les objets par leurs recettes' }}</h1>
        <p class="tv-intro">
          <template v-if="mode === 'libre'">Chaque maillon fermé compte ; la chaîne complète, la suivante arrive. Jamais celle du jour.</template>
          <template v-else>Quatre objets, trois maillons. Pour chaque maillon, trouve la ressource qui entre dans les deux recettes.</template>
        </p>
        <GameModeBar :mode="mode" :locked="running" @mode="setMode" />
      </header>

      <DailyPlay
        v-if="mode === 'jour'"
        game="ARTISAN"
        slug="artisan"
        kind="resources"
        intro-title="Relie les quatre objets du jour"
        placeholder="Une ressource : Laine de Bouftou, Corne de Bouftou…"
        :swatches="false"
        start-on-play
        @update="onUpdate"
      >
        <template #end>
          <button type="button" class="pf-btn" @click="setMode('libre')">Mode libre</button>
        </template>
        <template #intro-facts>
          <li><strong>Quatre objets</strong> jusqu’au niveau 100 : trois maillons à relier, dans l’ordre</li>
          <li>Toute ressource commune aux deux recettes compte ; un maillon fermé <strong>ne compte pas</strong> comme essai raté</li>
        </template>
        <template #start>
          <strong>Quelle ressource relie les deux premiers objets ?</strong> Elle doit entrer dans leurs deux recettes.
        </template>

        <template #board-top="{ view: v }">
          <ArtisanChain v-if="v.boardData" :view="v" />
        </template>

        <template #board="{ view: v }">
          <GuessList :guesses="v.guesses" :step-labels="STEP_LABELS" />
        </template>

        <template #answer="{ answer }">
          <DofusImage v-if="answer?.image" :src="serverImg(answer.image)" alt="" width="96" height="96" class="av-answer-img" />
          <div>
            <Kicker size="sm">{{ endKicker }}</Kicker>
            <p class="av-answer-name">{{ answer?.name }}</p>
            <p class="tv-note">Toutes les ressources communes sont sur la chaîne.</p>
          </div>
        </template>

        <template #side>
          <FramePanel variant="gradient">
            <h2 class="tv-h2">Ce que tu vois</h2>
            <ul class="tv-note av-list">
              <li>Les deux recettes du maillon, avec leurs ressources et leurs quantités.</li>
              <li>Les ressources <strong>communes</strong> sont cachées dans les deux recettes : case « ? » dorée, quantité visible.</li>
              <li>Une ressource déjà trouvée reste affichée pour la suite.</li>
              <li>Toute ressource commune aux deux recettes ferme le maillon.</li>
            </ul>
            <p class="tv-note av-text">Les indices du maillon : les métiers des deux objets, puis le type de la ressource commune, puis sa première lettre.</p>
            <p class="tv-note">En mode libre, Difficile cache <strong>toutes</strong> les ressources des deux recettes (seules les quantités restent).</p>
          </FramePanel>
        </template>
      </DailyPlay>

      <FreeRunPlay
        v-else
        game="ARTISAN"
        slug="artisan"
        kind="resources"
        placeholder="Une ressource : Laine de Bouftou, Corne de Bouftou…"
        @running="running = $event"
      >
        <template #board-top="{ view: v }">
          <ArtisanChain v-if="v.boardData" :view="v" />
        </template>
        <template #board="{ view: v }">
          <GuessList v-if="v.guesses.length" :guesses="v.guesses" :step-labels="STEP_LABELS" />
        </template>
      </FreeRunPlay>
    </div>
  </div>
</template>

<script setup>
// Chaîne d'artisan (maquette N4, rendue explicite par la spec 10.1, § 5) : quatre objets reliés par
// trois maillons. Le serveur donne la chaîne, le maillon en cours et ses deux recettes, ressources
// communes masquées (boardData) ; chaque essai dit dans quelle recette est la ressource proposée.
// Les indices (métiers, type, première lettre) sont ceux du maillon en cours.
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import DailyPlay from '@/components/taverne/DailyPlay.vue';
import FreeRunPlay from '@/components/taverne/FreeRunPlay.vue';
import GameModeBar from '@/components/taverne/GameModeBar.vue';
import GuessList from '@/components/taverne/GuessList.vue';
import ArtisanChain from '@/components/taverne/boards/ArtisanChain.vue';
import TaverneGamesNav from '@/components/taverne/TaverneGamesNav.vue';
import { useTaverneToday } from '@/composables/useTaverneToday';
import { serverImg } from '@/utils/taverne';
import '@/components/taverne/taverne.css';

const STEP_LABELS = { 0: 'Maillon 1', 1: 'Maillon 2', 2: 'Maillon 3' };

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
  if (v) patchDaily('ARTISAN', v);
}

const endKicker = computed(() => ({ GAGNEE: 'Chaîne complète !', PERDUE: 'Perdu : la chaîne', ABANDON: 'Abandon : la chaîne' }[view.value?.status] || ''));
</script>

<style scoped>
.av-head { display: flex; flex-direction: column; gap: 10px; }
.av-head .tv-intro { margin: 0; }
.av-kicker { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.av-text { margin-bottom: 8px; color: var(--er-text-soft); }
.av-list { display: flex; flex-direction: column; gap: 6px; margin: 0 0 10px; padding-left: 18px; color: var(--er-text-soft); }
.av-answer-img { width: 96px; height: 96px; object-fit: contain; }
.av-answer-name { margin: 2px 0; font-family: var(--er-font-display); font-size: 26px; font-weight: 700; color: var(--er-gold-pale); }

</style>
