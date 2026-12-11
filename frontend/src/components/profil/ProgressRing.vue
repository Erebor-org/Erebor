<template>
  <div class="ring" :style="{ width: `${size}px`, height: `${size}px` }" role="img" :aria-label="`Profil complété à ${percent} %`">
    <svg :viewBox="`0 0 ${size} ${size}`" aria-hidden="true">
      <circle :cx="size / 2" :cy="size / 2" :r="r" class="ring-track" :stroke-width="stroke" />
      <circle
        :cx="size / 2"
        :cy="size / 2"
        :r="r"
        class="ring-fill"
        :stroke-width="stroke"
        :stroke-dasharray="circumference"
        :stroke-dashoffset="circumference * (1 - Math.min(100, Math.max(0, percent)) / 100)"
        :transform="`rotate(-90 ${size / 2} ${size / 2})`"
      />
    </svg>
    <span class="ring-value">{{ percent }}%</span>
  </div>
</template>

<script setup>
import { computed } from 'vue';

// Anneau de progression du profil d'entraide (pourcentage d'étapes validées).
const props = defineProps({
  percent: { type: Number, default: 0 },
  size: { type: Number, default: 90 },
  stroke: { type: Number, default: 6 },
});
const r = computed(() => props.size / 2 - props.stroke);
const circumference = computed(() => 2 * Math.PI * r.value);
</script>

<style scoped>
.ring { position: relative; flex: none; display: grid; place-items: center; }
.ring svg { position: absolute; inset: 0; }
.ring-track { fill: none; stroke: color-mix(in srgb, var(--er-gold) 20%, transparent); }
.ring-fill { fill: none; stroke: var(--er-gold); stroke-linecap: round; transition: stroke-dashoffset .4s ease; }
.ring-value { font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
@media (prefers-reduced-motion: reduce) { .ring-fill { transition: none; } }
</style>
