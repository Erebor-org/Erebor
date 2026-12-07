<template>
  <div
    class="progress-royal"
    role="progressbar"
    :aria-valuenow="clamped"
    aria-valuemin="0"
    aria-valuemax="100"
    :aria-label="label"
    :aria-valuetext="valueText || `${clamped} %`"
  >
    <div class="progress-royal-fill" :style="{ width: `${clamped}%` }"></div>
  </div>
</template>

<script setup>
import { computed } from 'vue';

// Barre de progression : fond sombre, filet or, remplissage rouge Erebor → or.
const props = defineProps({
  value: { type: Number, default: 0 },
  label: { type: String, default: 'Progression' },
  valueText: { type: String, default: '' },
});
const clamped = computed(() => Math.max(0, Math.min(100, Math.round(props.value || 0))));
</script>

<style scoped>
.progress-royal {
  height: 8px;
  background-color: var(--er-bg);
  border: 1px solid var(--er-line);
}
.progress-royal-fill {
  height: 100%;
  background-image: linear-gradient(90deg, var(--er-red), var(--er-gold));
}
</style>
