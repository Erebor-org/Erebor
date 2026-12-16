<template>
  <div class="erdu" role="group" :aria-labelledby="labelledby || undefined">
    <div class="erdu-chips">
      <button
        v-for="m in choices"
        :key="m"
        type="button"
        class="erdu-chip"
        :aria-pressed="modelValue === m ? 'true' : 'false'"
        :disabled="disabled"
        @click="set(m)"
      >
        {{ durationText(m) }}
      </button>
    </div>
    <div class="erdu-step">
      <button type="button" class="erdu-btn" :disabled="disabled || modelValue <= min" aria-label="Quinze minutes de moins" @click="set(modelValue - step)">−</button>
      <output class="erdu-value" aria-live="polite">{{ durationText(modelValue) }}</output>
      <button type="button" class="erdu-btn" :disabled="disabled || modelValue >= max" aria-label="Quinze minutes de plus" @click="set(modelValue + step)">+</button>
      <span v-if="endText" class="erdu-end">fin à {{ endText }}</span>
    </div>
  </div>
</template>

<script setup>
// La durée d'un événement (minutes) : les durées courantes en boutons, et un réglage au quart d'heure
// près pour le reste. L'heure de fin est rappelée quand le début est connu.
import { computed } from 'vue';
import { DURATIONS, addMinutes, durationText } from '@/utils/eventsManage';
import { parseWall, timeText } from '@/utils/calendar';

const props = defineProps({
  modelValue: { type: Number, default: 60 },
  /** Le début (« 2026-12-20T21:00 ») pour afficher la fin. */
  startsAt: { type: String, default: '' },
  labelledby: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  min: { type: Number, default: 15 },
  max: { type: Number, default: 12 * 60 },
  step: { type: Number, default: 15 },
});
const emit = defineEmits(['update:modelValue']);

const choices = DURATIONS;
const set = (m) => emit('update:modelValue', Math.min(props.max, Math.max(props.min, m)));
const endText = computed(() => {
  if (!props.startsAt) return '';
  const end = parseWall(addMinutes(props.startsAt, props.modelValue));
  const start = parseWall(props.startsAt);
  if (!end || !start) return '';
  return `${timeText(end)}${end.d !== start.d ? ' le lendemain' : ''}`;
});
</script>

<style scoped>
.erdu { display: grid; gap: 10px; }
.erdu-chips { display: flex; flex-wrap: wrap; gap: 6px; }
.erdu-chip {
  min-height: 38px;
  padding: 0 12px;
  font-family: var(--er-font-body);
  font-size: 15px;
  color: var(--er-text-soft);
  background: color-mix(in srgb, var(--er-bg) 60%, transparent);
  border: 1px solid var(--er-line);
  cursor: pointer;
}
.erdu-chip:hover:not(:disabled) { border-color: var(--er-gold); color: var(--er-text); }
.erdu-chip[aria-pressed='true'] { background: var(--er-gold); border-color: var(--er-gold); color: var(--er-on-gold); font-weight: 700; }
.erdu-step { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.erdu-btn {
  width: 38px;
  height: 38px;
  font-size: 20px;
  line-height: 1;
  color: var(--er-gold-light);
  background: transparent;
  border: 1px solid var(--er-line);
  cursor: pointer;
}
.erdu-btn:hover:not(:disabled) { border-color: var(--er-gold); background: var(--er-panel-2); }
.erdu-btn:disabled, .erdu-chip:disabled { opacity: .45; cursor: not-allowed; }
.erdu-value {
  min-width: 72px;
  font-family: var(--er-font-body);
  font-size: 17px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  text-align: center;
  color: var(--er-gold-light);
}
.erdu-end { font-size: 14px; color: var(--er-muted); }
.erdu-chip:focus-visible, .erdu-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: 1px; }
</style>
