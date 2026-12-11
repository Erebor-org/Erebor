<template>
  <div class="av">
    <table class="av-grid" :class="{ 'av-grid--compact': compact }">
      <caption class="pf-sr-only">Créneaux où tu joues d'habitude, du lundi au dimanche</caption>
      <thead>
        <tr>
          <th scope="col"><span class="pf-sr-only">Moment</span></th>
          <th v-for="d in DAYS" :key="d.index" scope="col" :abbr="d.label">
            <span class="av-day-long">{{ d.short }}</span><span class="av-day-short" aria-hidden="true">{{ d.letter }}</span>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="s in SLOTS" :key="s.code">
          <th scope="row" :title="`${s.label} (${s.hours})`">{{ s.short }}</th>
          <td v-for="d in DAYS" :key="d.index">
            <button
              type="button"
              class="av-cell"
              :aria-pressed="has(d.index, s.code)"
              :aria-label="`${d.label} ${s.label.toLowerCase()}`"
              :disabled="readonly"
              @click="toggle(d.index, s.code)"
            >
              <span v-if="has(d.index, s.code)" aria-hidden="true">✓</span>
            </button>
          </td>
        </tr>
      </tbody>
    </table>
    <div v-if="presets && !readonly" class="av-presets">
      <button type="button" class="pf-btn pf-btn--sm" @click="add(AVAILABILITY_PRESETS.weekdayEvenings)">Soirs de semaine</button>
      <button type="button" class="pf-btn pf-btn--sm" @click="add(AVAILABILITY_PRESETS.weekend)">Le week-end</button>
      <button type="button" class="pf-btn pf-btn--sm" @click="$emit('update:modelValue', [])">Tout effacer</button>
    </div>
    <p v-if="presets" class="pf-note av-legend">
      {{ SLOTS.map((s) => `${s.label.toLowerCase()} ${s.hours}`).join(' · ') }}. Une indication, pas un engagement.
    </p>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { AVAILABILITY_PRESETS, DAYS, SLOTS, mergeSlots, slotKey } from '@/utils/helpVocabulary';

// Grille des disponibilités : 7 jours sur 4 créneaux, chaque case est un bouton à bascule.
const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  presets: { type: Boolean, default: false },
  readonly: { type: Boolean, default: false },
  compact: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);

const keys = computed(() => new Set(props.modelValue.map((a) => slotKey(a.day, a.slot))));
const has = (day, slot) => keys.value.has(slotKey(day, slot));

function toggle(day, slot) {
  if (has(day, slot)) {
    emit('update:modelValue', props.modelValue.filter((a) => !(a.day === day && a.slot === slot)));
  } else {
    emit('update:modelValue', mergeSlots(props.modelValue, [{ day, slot }]));
  }
}
const add = (slots) => emit('update:modelValue', mergeSlots(props.modelValue, slots));
</script>

<style scoped>
.av-grid { width: 100%; border-collapse: separate; border-spacing: 4px; table-layout: fixed; }
.av-grid th { font-weight: 400; }
.av-grid thead th {
  font-family: var(--er-font-display);
  font-size: 13px;
  letter-spacing: .12em;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
.av-grid thead th:first-child { width: 58px; }
.av-grid tbody th { padding-right: 4px; font-size: 14px; text-align: left; color: var(--er-muted); white-space: nowrap; }
.av-cell {
  display: grid;
  place-items: center;
  width: 100%;
  height: 32px;
  font-size: 13px;
  color: var(--er-on-gold);
  background: color-mix(in srgb, var(--er-bg) 60%, transparent);
  border: 1px solid var(--er-line-soft);
  border-radius: 0;
  cursor: pointer;
}
.av-cell:hover:not(:disabled) { border-color: var(--er-gold); }
.av-cell:focus-visible { outline: 2px solid var(--ring); outline-offset: 1px; }
.av-cell[aria-pressed='true'] { background: var(--er-gold); border-color: var(--er-gold-light); }
.av-cell:disabled { cursor: default; }
.av-day-short { display: none; }
.av-grid--compact .av-cell { height: 26px; }
.av-presets { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
.av-legend { margin-top: 10px; }
@media (max-width: 560px) {
  .av-grid { border-spacing: 3px; }
  .av-grid thead th:first-child { width: 44px; }
  .av-day-long { display: none; }
  .av-day-short { display: inline; }
  .av-cell { height: 36px; }
}
</style>
