<template>
  <div v-if="c" class="ec">
    <p class="ec-label">{{ label }}</p>
    <time class="ec-blocks" :datetime="until" :aria-label="`${label} : ${spoken}`">
      <span v-for="b in blocks" :key="b.unit" class="ec-block" aria-hidden="true">
        <span class="ec-num">{{ b.value }}</span>
        <span class="ec-unit">{{ b.unit }}</span>
      </span>
    </time>
  </div>
</template>

<script setup>
// Le compte à rebours d'une échéance (jours, heures, minutes), à l'heure de `now` (useNow). Un
// <time> lisible par les lecteurs d'écran ; les cases sont décoratives.
import { computed } from 'vue';
import { countdown, countdownText } from '@/utils/events';

const props = defineProps({
  until: { type: String, default: null },
  now: { type: Date, required: true },
  label: { type: String, default: 'Les inscriptions ferment dans' },
});

const c = computed(() => countdown(props.until, props.now));
const blocks = computed(() => [
  { unit: c.value.days > 1 ? 'jours' : 'jour', value: c.value.days },
  { unit: c.value.hours > 1 ? 'heures' : 'heure', value: String(c.value.hours).padStart(2, '0') },
  { unit: 'min', value: String(c.value.minutes).padStart(2, '0') },
]);
const spoken = computed(() => countdownText(props.until, props.now));
</script>

<style scoped>
.ec-label { margin: 0 0 8px; font-size: 13px; color: var(--er-text-soft); }
.ec-blocks { display: flex; gap: 8px; }
.ec-block {
  display: flex; flex-direction: column; align-items: center; justify-content: center; min-width: 62px; padding: 8px 6px 6px;
  border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 70%, transparent);
}
.ec-num { font-family: var(--er-font-display); font-size: 26px; font-weight: 700; line-height: 1; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.ec-unit { margin-top: 4px; font-size: 11px; letter-spacing: .1em; text-transform: uppercase; color: var(--er-muted); }
</style>
