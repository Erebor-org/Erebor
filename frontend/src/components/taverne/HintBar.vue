<template>
  <ol class="hb">
    <li v-for="(label, i) in labels" :key="label" class="hb-item" :class="{ 'is-open': i < hints.length }">
      <span class="hb-num" aria-hidden="true">{{ ROMAN[i] }}</span>
      <div class="hb-body">
        <template v-if="i < hints.length">
          <span class="hb-label">{{ hints[i].label || label }}</span>
          <!-- Silhouette : préparée par le serveur, servie par jeton -->
          <div v-if="hints[i].kind === 'silhouette'" class="hb-silhouette">
            <img v-if="images[i]" :src="images[i]" alt="Silhouette du monstre à trouver" />
            <span v-else class="tv-note">{{ imageError[i] ? 'La silhouette n’a pas pu être chargée.' : 'Chargement…' }}</span>
          </div>
          <p v-else-if="hints[i].kind === 'letter'" class="hb-value">Commence par « {{ shown(hints[i]) }} »</p>
          <p v-else-if="hints[i].kind === 'zone'" class="hb-value">
            <template v-if="hints[i].empty">{{ hints[i].empty }}</template>
            <template v-else>{{ hints[i].value.join(', ') }}<template v-if="hints[i].more"> (et {{ hints[i].more }} autre{{ hints[i].more > 1 ? 's' : '' }})</template></template>
          </p>
          <p v-else-if="hints[i].kind === 'class'" class="hb-value hb-class">
            <TaverneHead :breed-id="hints[i].breedId" :cls="hints[i].value" :pseudo="hints[i].value" />
            {{ cellText('class', hints[i].value) }}
          </p>
          <p v-else-if="hints[i].kind === 'item'" class="hb-value hb-loot">
            <template v-if="hints[i].value">
              <img v-if="serverImg(hints[i].image)" :src="serverImg(hints[i].image)" alt="" width="32" height="32" />
              {{ hints[i].value }}
            </template>
            <template v-else>{{ hints[i].empty }}</template>
          </p>
          <p v-else-if="hints[i].kind === 'recruiter'" class="hb-value">{{ hints[i].value || 'Personne : arrivé·e sans recruteur' }}</p>
          <p v-else class="hb-value">{{ shown(hints[i]) }}</p>
        </template>
        <span v-else class="hb-label hb-label--locked">{{ label }}</span>
      </div>
      <button
        v-if="i === hints.length && !finished && !locked(i)"
        type="button"
        class="hb-btn"
        :disabled="disabled"
        @click="$emit('take')"
      >
        {{ cost ? `Ouvrir · ${cost}` : 'Ouvrir' }}
      </button>
      <span v-else-if="i >= hints.length && !finished" class="hb-lock">{{ lockText(i) }}</span>
    </li>
  </ol>
</template>

<script setup>
// Les indices d'une partie (maquettes N2, N3) : dans l'ordre fixe du jeu, un à la fois, et ils
// restent acquis. Partie du jour : gratuits, ils s'ouvrent après 4, 8 puis 12 essais ratés
// (`unlocks`, donné par le serveur, qui le vérifie). Mode libre : à tout moment, contre 5 s. Le
// contenu vient du serveur : tant qu'un indice n'est pas ouvert, on n'en connaît que le nom.
import { onBeforeUnmount, reactive, watch } from 'vue';
import TaverneHead from './TaverneHead.vue';
import { hintImage } from '@/services/taverneApi';
import { cellText, serverImg } from '@/utils/taverne';

const ROMAN = ['I', 'II', 'III', 'IV', 'V'];

const props = defineProps({
  labels: { type: Array, required: true },
  hints: { type: Array, default: () => [] },
  /** Ce que coûte un indice (« −5 s ») ; vide : gratuit. */
  cost: { type: String, default: '' },
  /** Essais ratés qui ouvrent chaque indice ([4, 8, 12]) ; vide : pas de palier. */
  unlocks: { type: Array, default: () => [] },
  misses: { type: Number, default: 0 },
  disabled: { type: Boolean, default: false },
  finished: { type: Boolean, default: false },
  /** Chaîne d'artisan : le maillon en cours ; un indice qui porte `links` montre celui de ce maillon. */
  current: { type: Number, default: null },
});

// Un indice donné maillon par maillon (Chaîne d'artisan) : seulement celui du maillon en cours.
function shown(h) {
  if (!Array.isArray(h.links) || props.current == null) return h.value;
  const v = h.links[props.current];
  return Array.isArray(v) ? v.join(' ⟷ ') : v;
}
defineEmits(['take']);

const locked = (i) => props.unlocks[i] != null && props.misses < props.unlocks[i];
function lockText(i) {
  if (props.unlocks[i] == null) return `Après l’indice ${ROMAN[i - 1]}`;
  const left = props.unlocks[i] - props.misses;
  return i === props.hints.length && left > 0
    ? `Encore ${left} essai${left > 1 ? 's' : ''} raté${left > 1 ? 's' : ''}`
    : `Après ${props.unlocks[i]} essais ratés`;
}

// Les images des indices, lues en blob (la route demande la connexion).
const images = reactive({});
const imageError = reactive({});
const loaded = {};
watch(() => props.hints, async (hints) => {
  for (const [i, h] of hints.entries()) {
    if (h.kind !== 'silhouette' || !h.image || loaded[i] === h.image) continue;
    loaded[i] = h.image;
    try {
      const url = await hintImage(h.image);
      if (images[i]) URL.revokeObjectURL(images[i]);
      images[i] = url;
      imageError[i] = false;
    } catch {
      imageError[i] = true;
    }
  }
}, { immediate: true, deep: true });

onBeforeUnmount(() => Object.values(images).forEach((u) => URL.revokeObjectURL(u)));
</script>

<style scoped>
.hb-loot { display: flex; align-items: center; gap: 8px; }
.hb { display: flex; flex-direction: column; gap: 10px; margin: 0; padding: 0; list-style: none; }
.hb-item {
  display: grid;
  grid-template-columns: 28px minmax(0, 1fr) auto;
  align-items: center;
  gap: 10px;
  min-height: 56px;
  padding: 8px 12px;
  border: 1px dashed var(--er-line);
}
.hb-item.is-open { border-style: solid; border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.hb-num { font-family: var(--er-font-display); font-size: 18px; color: var(--er-gold-light); }
.hb-body { min-width: 0; }
.hb-label { display: block; font-size: 15px; color: var(--er-text); }
.hb-item.is-open .hb-label { font-size: 13px; color: var(--er-gold-light); }
.hb-label--locked { color: var(--er-muted); }
.hb-value { margin: 2px 0 0; font-size: 16px; color: var(--er-text); }
.hb-class { display: flex; align-items: center; gap: 8px; }
.hb-silhouette { display: grid; place-items: center; min-height: 120px; margin-top: 6px; background: color-mix(in srgb, var(--er-parchment) 85%, transparent); }
.hb-silhouette img { max-width: 100%; max-height: 160px; object-fit: contain; }
.hb-btn {
  min-height: 40px;
  padding: 0 12px;
  font: inherit;
  font-size: 14px;
  color: var(--er-text);
  white-space: nowrap;
  background: transparent;
  border: 1px solid var(--er-gold);
  cursor: pointer;
}
.hb-btn:hover { color: var(--er-gold-pale); background: var(--er-panel-2); }
.hb-btn:disabled { opacity: .5; cursor: not-allowed; }
.hb-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.hb-lock { font-size: 13px; color: var(--er-faint); white-space: nowrap; }
</style>
