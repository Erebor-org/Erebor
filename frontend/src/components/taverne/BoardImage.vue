<template>
  <figure class="bi" :class="{ 'is-loading': !url }" :aria-busy="!url">
    <img v-if="url" :src="url" :alt="alt" class="bi-img" />
    <figcaption v-if="failed" class="tv-note" role="alert">L’image ne s’est pas chargée. <button type="button" class="tv-link" @click="fetchImage(src)">Réessayer</button></figcaption>
    <figcaption v-else-if="caption" class="tv-note bi-caption">{{ caption }}</figcaption>
  </figure>
</template>

<script setup>
// L'image du plateau d'un jeu (Sortdle, Fragment…) : préparée par le serveur, servie par jeton,
// lue en blob (la route demande la connexion). L'image précédente reste affichée tant que la
// suivante charge, pour que le plateau ne clignote pas à chaque essai.
import { onBeforeUnmount, ref, watch } from 'vue';
import { hintImage } from '@/services/taverneApi';

const props = defineProps({
  src: { type: String, default: null },
  alt: { type: String, default: 'Image à deviner' },
  caption: { type: String, default: '' },
});

const url = ref(null);
const failed = ref(false);
let asked = null;

async function fetchImage(src) {
  if (!src) return;
  asked = src;
  failed.value = false;
  try {
    const next = await hintImage(src);
    if (asked !== src) {
      URL.revokeObjectURL(next);
      return;
    }
    if (url.value) URL.revokeObjectURL(url.value);
    url.value = next;
  } catch {
    if (asked === src) failed.value = true;
  }
}

watch(() => props.src, fetchImage, { immediate: true });
onBeforeUnmount(() => url.value && URL.revokeObjectURL(url.value));
</script>

<style scoped>
.bi { display: flex; flex-direction: column; align-items: center; gap: 8px; margin: 0; }
.bi-img { display: block; width: auto; height: auto; min-width: min(100%, 300px); max-width: min(100%, 420px); max-height: 340px; object-fit: contain; image-rendering: auto; }
.bi.is-loading { min-height: 240px; width: 100%; max-width: 420px; margin: 0 auto; background: color-mix(in srgb, var(--er-gold) 6%, transparent); }
.bi-caption { margin: 0; text-align: center; }
</style>
