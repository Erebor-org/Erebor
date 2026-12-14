<template>
  <div class="en-page tv-shell">
    <TaverneGamesNav :current="mode === 'libre' ? 'libre:EREBORDLE' : 'EREBORDLE:NORMAL'" />
    <div class="tv-shell-content">

      <header class="ev-head">
        <div class="ev-kicker">
          <Kicker size="lg">{{ mode === 'libre' ? 'Erebordle · mode libre' : 'Erebordle · énigme du jour' }}</Kicker>
          <span v-if="mode === 'jour' && view?.x2" class="tv-x2">Renommée ×2</span>
        </div>
        <h1 class="tv-h1 er-carved">{{ mode === 'libre' ? 'Le plus de membres en 90 secondes' : 'Quel membre d’Erebor ?' }}</h1>
        <p class="tv-intro">
          <template v-if="mode === 'libre'">Pendant la partie, les registres restent scellés pour toi.</template>
          <template v-else>Un membre actif, par son personnage principal. Les traits viennent de sa fiche publique.</template>
        </p>
        <GameModeBar :mode="mode" :locked="running" @mode="setMode" />
      </header>

      <DailyPlay
        v-if="mode === 'jour'"
        game="EREBORDLE"
        slug="erebordle"
        kind="members"
        placeholder="Le pseudo d’un membre"
        @update="onUpdate"
      >
        <template #end>
          <button type="button" class="pf-btn" @click="setMode('libre')">Mode libre</button>
        </template>
        <template #legend>
          Rang : ↑ ↓ selon l’ancienneté (un rang de fonction n’a pas de flèche). Arrivée : ↑ ↓ au mois près.
          Métiers : ≈ si au moins un en commun. Les mules ne sont jamais proposées : seul le personnage principal compte.
        </template>
        <template #side-top>
          <FramePanel variant="gradient" flush class="ev-seal">
            <div class="ev-seal-head">
              <Kicker size="sm">Ce qui se passe sur « Membres »</Kicker>
              <span class="tv-tag">pendant la partie</span>
            </div>
            <SealedNotice :resume="false" />
            <p class="tv-note ev-seal-note">
              Vérifié par le serveur : les pages et l’API répondent « scellé » pour toi seulement, dès ton premier
              essai. Le lien Membres du menu porte un cadenas.
            </p>
          </FramePanel>
        </template>
        <template #side>
          <FramePanel variant="gradient">
            <h2 class="tv-h2">Qui est dans l’énigme ?</h2>
            <p class="tv-note ev-text">Tous les membres actifs, par leur personnage principal.</p>
            <p class="tv-note">Une énigme te concerne ? Tu ne la vois pas : tu as un autre membre ce jour-là.</p>
          </FramePanel>
        </template>
      </DailyPlay>

      <FreeRunPlay
        v-else
        game="EREBORDLE"
        slug="erebordle"
        kind="members"
        noun="membres"
        placeholder="Le pseudo d’un membre"
        @running="onRunning"
      />
    </div>
  </div>
</template>

<script setup>
// Erebordle (maquette N3) : deviner un membre ; pendant la partie, les registres sont scellés pour
// le joueur (le serveur répond 423 ; ici, l'avis et le cadenas du menu). ?mode=libre : le mode
// libre ; le mode se choisit en haut, au même endroit pour les deux.
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DailyPlay from '@/components/taverne/DailyPlay.vue';
import FreeRunPlay from '@/components/taverne/FreeRunPlay.vue';
import GameModeBar from '@/components/taverne/GameModeBar.vue';
import SealedNotice from '@/components/taverne/SealedNotice.vue';
import TaverneGamesNav from '@/components/taverne/TaverneGamesNav.vue';
import { useTaverneToday } from '@/composables/useTaverneToday';
import '@/components/taverne/taverne.css';

const route = useRoute();
const router = useRouter();
const mode = computed(() => (route.query.mode === 'libre' ? 'libre' : 'jour'));
const setMode = (m) => router.replace({ query: { ...route.query, mode: m === 'libre' ? 'libre' : undefined } });
const view = ref(null);
// Une partie libre en cours fige le mode (et scelle les classements, dans la colonne aussi).
const running = ref(false);
const { patchDaily, setFreeSeal } = useTaverneToday();
function onUpdate(v) {
  view.value = v;
  if (v) patchDaily('EREBORDLE', v);
}
function onRunning(r) {
  running.value = r;
  setFreeSeal(r);
}
</script>

<style scoped>
.ev-head { display: flex; flex-direction: column; gap: 10px; }
.ev-head .tv-intro { margin: 0; }
.ev-kicker { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.ev-seal { padding: 14px 14px 16px; }
.ev-seal-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin: 2px 4px 12px; }
.ev-seal-note { margin: 12px 4px 0; }
.ev-text { margin-bottom: 8px; color: var(--er-text-soft); }
</style>
