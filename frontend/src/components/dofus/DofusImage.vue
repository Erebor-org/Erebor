<template>
  <img
    v-if="current"
    :src="current"
    :alt="alt"
    :width="width"
    :height="height"
    :loading="loading"
    decoding="async"
    @error="next"
  />
  <span v-else-if="placeholder" class="dofus-image--empty" :style="emptyStyle" aria-hidden="true" />
</template>

<script setup>
// Une image du jeu (pack dofus-assets) avec ses secours : si un fichier manque, l'image passe
// à l'adresse suivante de `fallback` (chaîne ou liste), puis à une case vide si `placeholder`.
// Les adresses viennent toujours des helpers de utils/dofusAssets.js.
import { computed, ref, watch } from 'vue';

const props = defineProps({
  src: { type: String, default: null },
  fallback: { type: [String, Array], default: () => [] },
  alt: { type: String, default: '' },
  width: { type: [Number, String], default: undefined },
  height: { type: [Number, String], default: undefined },
  loading: { type: String, default: 'lazy' },
  placeholder: { type: Boolean, default: false },
});

const sources = computed(() => [props.src, ...[].concat(props.fallback || [])].filter(Boolean));
const index = ref(0);
watch(sources, () => { index.value = 0; });

const current = computed(() => sources.value[index.value] || null);
const next = () => { index.value += 1; };

const emptyStyle = computed(() => ({
  width: props.width ? `${props.width}px` : undefined,
  height: props.height ? `${props.height}px` : undefined,
}));
</script>

<style scoped>
.dofus-image--empty {
  display: inline-block;
  border-radius: 4px;
  background: rgba(212, 166, 72, 0.08);
}
</style>
