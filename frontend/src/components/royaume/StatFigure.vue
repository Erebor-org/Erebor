<template>
  <div class="stat-figure">
    <span class="stat-figure-value" :class="{ 'stat-figure-value--highlight': highlight }">
      <slot name="value">{{ value ?? '—' }}</slot><span v-if="unit" class="stat-figure-unit">{{ unit }}</span>
    </span>
    <span class="stat-figure-label">{{ label }}</span>
    <span v-if="$slots.default" class="stat-figure-note"><slot /></span>
  </div>
</template>

<script setup>
// Grand chiffre Cinzel avec sa légende. highlight : en or avec un léger halo.
defineProps({
  value: { type: [Number, String], default: null },
  unit: { type: String, default: '' },
  label: { type: String, required: true },
  highlight: { type: Boolean, default: false },
});
</script>

<style scoped>
.stat-figure {
  display: flex;
  flex-direction: column;
  min-width: 0;
}
.stat-figure-value {
  font-family: var(--er-font-display);
  font-weight: 600;
  font-size: 42px;
  line-height: 1.1;
  color: var(--er-text);
  text-shadow: 0 6px 18px rgba(0, 0, 0, 0.35);
  font-variant-numeric: lining-nums tabular-nums;
}
.stat-figure-value--highlight {
  color: var(--er-gold-light);
  text-shadow: 0 0 18px rgba(var(--accent-rgb), 0.35);
}
.stat-figure-unit {
  margin-left: 0.2em;
  font-size: 0.45em;
  font-weight: 500;
  color: var(--er-muted);
  text-shadow: none;
}
.stat-figure-label {
  color: var(--er-muted);
}
.stat-figure-note {
  margin-top: 0.25rem;
  font-size: 14px;
  color: var(--er-faint);
}
</style>
