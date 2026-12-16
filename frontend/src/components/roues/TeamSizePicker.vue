<template>
  <div class="tsp" role="group" aria-label="Combien de personnages ?">
    <button
      v-for="s in SIZES"
      :key="s.size"
      type="button"
      class="tsp-btn"
      :aria-pressed="String(s.size === size)"
      :disabled="disabled || s.size < minSize"
      @click="$emit('update:size', s.size)"
    >
      {{ s.label }}
    </button>
  </div>
</template>

<script setup>
// La taille de l'équipe, de Solo à B8 (spec 11, § 5.2). Les tailles plus petites que le nombre
// de classes choisies sont inactives.
import { SIZES } from '@/utils/teamState';

defineProps({
  size: { type: Number, required: true },
  minSize: { type: Number, default: 1 },
  disabled: { type: Boolean, default: false },
});
defineEmits(['update:size']);
</script>

<style scoped>
.tsp { display: flex; flex-wrap: wrap; border: 1px solid color-mix(in srgb, var(--er-gold) 45%, transparent); background: color-mix(in srgb, var(--er-bg) 50%, transparent); }
.tsp-btn {
  flex: 1 0 auto; min-width: 52px; min-height: 44px; padding: 0 12px; border: 0; border-right: 1px solid color-mix(in srgb, var(--er-gold) 25%, transparent);
  background: transparent; color: var(--er-text-soft); font: 600 14px/1 var(--er-font-display); letter-spacing: .04em; cursor: pointer;
}
.tsp-btn:last-child { border-right: 0; }
.tsp-btn:hover:not(:disabled) { color: var(--er-gold-pale); background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.tsp-btn[aria-pressed='true'] { background: var(--er-gold); color: var(--er-on-gold); }
.tsp-btn:focus-visible { outline: 2px solid var(--er-gold-pale); outline-offset: -3px; }
.tsp-btn:disabled { color: color-mix(in srgb, var(--er-muted) 55%, transparent); cursor: not-allowed; }
</style>
