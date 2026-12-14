<template>
  <div class="en-page tv-page">
    <RouterLink to="/taverne" class="en-back">← La Taverne</RouterLink>

    <DailyPlay
      v-if="mode === 'jour'"
      game="EREBORDLE"
      slug="erebordle"
      kind="members"
      placeholder="Le pseudo d’un membre"
      @update="(v) => (view = v)"
    >
      <template #head>
        <header>
          <div class="ev-kicker">
            <Kicker size="lg">Erebordle · énigme du jour</Kicker>
            <span v-if="view?.x2" class="tv-x2">Renommée ×2</span>
          </div>
          <h1 class="tv-h1 er-carved">Quel membre d’Erebor ?</h1>
          <p class="tv-intro">Un membre actif, par son personnage principal. Les traits viennent de sa fiche publique.</p>
        </header>
      </template>
      <template #end>
        <button type="button" class="pf-btn" @click="setMode('libre')">Mode libre</button>
      </template>
      <template #legend>
        Rang : ↑ ↓ selon l’ancienneté (un rang de fonction n’a pas de flèche). Arrivée : ↑ ↓ au mois près.
        Métiers : ≈ si au moins un en commun. Les mules ne sont jamais proposées : seul le personnage principal compte.
      </template>
      <template #side-top>
        <ModePanel :mode="mode" @mode="setMode" />
        <FramePanel variant="gradient" flush class="ev-seal">
          <div class="ev-seal-head">
            <Kicker size="sm">Ce qui se passe sur « Membres »</Kicker>
            <span class="tv-tag">pendant la partie</span>
          </div>
          <SealedNotice :resume="false" />
          <p class="tv-note ev-seal-note">
            Vérifié par le serveur : les pages et l’API répondent « scellé » pour toi seulement, dès ton premier
            essai ou indice. Le lien Membres du menu porte un cadenas.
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

    <FreeRunPlay v-else game="EREBORDLE" slug="erebordle" kind="members" placeholder="Le pseudo d’un membre">
      <template #head>
        <header>
          <Kicker size="lg">Erebordle · mode libre</Kicker>
          <h1 class="tv-h1 er-carved">Le plus de membres en 90 secondes</h1>
          <p class="tv-intro">Pendant la course, les registres restent scellés pour toi.</p>
        </header>
      </template>
      <template #side-top>
        <ModePanel :mode="mode" @mode="setMode" />
      </template>
    </FreeRunPlay>
  </div>
</template>

<script setup>
// Erebordle (maquette N3) : deviner un membre ; pendant la partie, les registres sont scellés pour
// le joueur (le serveur répond 423 ; ici, l'avis et le cadenas du menu). ?mode=libre : la course.
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DailyPlay from '@/components/taverne/DailyPlay.vue';
import FreeRunPlay from '@/components/taverne/FreeRunPlay.vue';
import ModePanel from '@/components/taverne/ModePanel.vue';
import SealedNotice from '@/components/taverne/SealedNotice.vue';
import '@/components/taverne/taverne.css';

const route = useRoute();
const router = useRouter();
const mode = computed(() => (route.query.mode === 'libre' ? 'libre' : 'jour'));
const setMode = (m) => router.replace({ query: { ...route.query, mode: m === 'libre' ? 'libre' : undefined } });
const view = ref(null);
</script>

<style scoped>
.tv-page { display: flex; flex-direction: column; gap: 14px; }
.ev-kicker { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.ev-seal { padding: 14px 14px 16px; }
.ev-seal-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin: 2px 4px 12px; }
.ev-seal-note { margin: 12px 4px 0; }
.ev-text { margin-bottom: 8px; color: var(--er-text-soft); }
</style>
