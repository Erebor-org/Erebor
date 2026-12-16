<template>
  <div ref="root" class="erd" :class="{ 'is-open': open }">
    <button
      :id="id"
      ref="trigger"
      type="button"
      class="erd-trigger"
      :class="triggerClass"
      :disabled="disabled"
      aria-haspopup="dialog"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-controls="popId"
      :aria-label="ariaLabel ? `${ariaLabel}${text ? ` : ${text}` : ''}` : undefined"
      :aria-describedby="ariaLabel ? undefined : textId"
      :aria-invalid="invalid ? 'true' : undefined"
      @click="toggle"
      @keydown.down.prevent.stop="show"
    >
      <svg class="erd-icon" viewBox="0 0 20 20" aria-hidden="true">
        <rect x="2.5" y="4" width="15" height="13.5" />
        <path d="M2.5 8h15M6.5 2v4M13.5 2v4" />
        <path class="erd-icon-dot" d="M9 11.5l1 1 1-1-1-1z" />
      </svg>
      <span :id="textId" class="erd-value" :class="{ 'is-placeholder': !text }">{{ text || placeholder }}</span>
      <span class="ers-caret" aria-hidden="true" />
    </button>
    <input
      v-if="required"
      class="ers-native"
      tabindex="-1"
      aria-hidden="true"
      :value="modelValue || ''"
      required
      @invalid.prevent="onInvalid"
    />

    <Teleport :to="layer">
      <div
        v-if="open"
        :id="popId"
        ref="pop"
        class="erd-pop"
        :class="{ 'has-time': withTime, 'erd-pop--parchment': tone === 'parchment' }"
        role="dialog"
        aria-modal="false"
        :aria-label="ariaLabel ? `Choisir : ${ariaLabel}` : 'Choisir une date'"
        @keydown.esc.prevent.stop="hide()"
      >
        <div class="erd-cal">
          <div class="erd-head">
            <button type="button" class="erd-nav" aria-label="Mois précédent" @click="shiftMonth(-1)">‹</button>
            <p class="erd-month" aria-live="polite">{{ MONTHS[view.m - 1] }} {{ view.y }}</p>
            <button type="button" class="erd-nav" aria-label="Mois suivant" @click="shiftMonth(1)">›</button>
          </div>
          <table class="erd-grid" role="grid" :aria-label="`${MONTHS[view.m - 1]} ${view.y}`" @keydown="onGridKey">
            <thead>
              <tr>
                <th v-for="w in WEEKDAYS" :key="w" scope="col" :abbr="w">{{ w.slice(0, 1).toUpperCase() }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(week, wi) in weeks" :key="wi">
                <td v-for="day in week" :key="day.key" role="gridcell" :aria-selected="isSelected(day) ? 'true' : 'false'">
                  <button
                    :ref="(el) => keepFocusEl(day, el)"
                    type="button"
                    class="erd-day"
                    :class="{ 'is-out': !day.inMonth, 'is-today': day.key === todayKey, 'is-selected': isSelected(day) }"
                    :tabindex="day.key === focusKey ? 0 : -1"
                    :disabled="outOfRange(day, min, max)"
                    :aria-label="dayLabel(day)"
                    :aria-current="day.key === todayKey ? 'date' : undefined"
                    @click="pickDay(day)"
                  >
                    {{ day.d }}
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="withTime" class="erd-time">
          <p :id="`${popId}-h`" class="erd-time-label">Heure</p>
          <div class="erd-chips erd-chips--hours" role="group" :aria-labelledby="`${popId}-h`">
            <button
              v-for="h in 24"
              :key="h"
              type="button"
              class="erd-chip"
              :class="{ 'is-selected': time && time.h === h - 1 }"
              :aria-pressed="time && time.h === h - 1 ? 'true' : 'false'"
              :aria-label="`${h - 1} heures`"
              @click="pickTime({ h: h - 1 })"
            >
              {{ String(h - 1).padStart(2, '0') }}
            </button>
          </div>
          <p :id="`${popId}-m`" class="erd-time-label">Minutes</p>
          <div class="erd-chips erd-chips--minutes" role="group" :aria-labelledby="`${popId}-m`">
            <button
              v-for="mi in minutes"
              :key="mi"
              type="button"
              class="erd-chip"
              :class="{ 'is-selected': time && time.mi === mi }"
              :aria-pressed="time && time.mi === mi ? 'true' : 'false'"
              :aria-label="`${mi} minutes`"
              @click="pickTime({ mi })"
            >
              :{{ String(mi).padStart(2, '0') }}
            </button>
          </div>
        </div>

        <div class="erd-foot">
          <button v-if="clearable && modelValue" type="button" class="erd-link" @click="clear">Effacer</button>
          <button v-else-if="!withTime" type="button" class="erd-link" :disabled="outOfRange(today, min, max)" @click="pickDay(today)">Aujourd’hui</button>
          <span class="erd-summary">{{ text || 'Aucune date' }}</span>
          <button type="button" class="erd-ok" @click="hide()">OK</button>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
// Le champ de date du site (thème Royaume), à la place de <input type="date|datetime-local"> dont
// le calendrier suit le système. Même valeur qu'avant (« 2026-12-20 » ou « 2026-12-20T21:00 »,
// heure de Paris), si bien que les formulaires n'ont rien d'autre à changer.
// Calendrier au clavier : flèches (jour, semaine), Pages (mois), Début et Fin (semaine), Entrée.
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { layerTarget, placePopover, uid } from './popover';
import {
  MONTHS, WEEKDAYS, addDays, addMonths, dayKey, dayLabel, fieldText, monthGrid, outOfRange, parseWall, todayParis, wallValue,
} from '@/utils/calendar';

const props = defineProps({
  modelValue: { type: String, default: '' },
  /** « datetime » (date et heure) ou « date ». */
  mode: { type: String, default: 'datetime' },
  min: { type: String, default: '' },
  max: { type: String, default: '' },
  /** L'heure proposée quand on choisit d'abord le jour. */
  defaultTime: { type: String, default: '21:00' },
  minuteStep: { type: Number, default: 15 },
  id: { type: String, default: undefined },
  ariaLabel: { type: String, default: '' },
  placeholder: { type: String, default: 'Choisir une date' },
  required: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  clearable: { type: Boolean, default: null },
  /** « parchment » sur les fiches du registre (papier clair, encre). */
  tone: { type: String, default: 'dark' },
  triggerClass: { type: [String, Array, Object], default: 'pf-input' },
});
const emit = defineEmits(['update:modelValue', 'change']);

const root = ref(null);
const trigger = ref(null);
const pop = ref(null);
const open = ref(false);
const invalid = ref(false);
const layer = ref('body');
const popId = uid('erd');
const textId = uid('erd-text');
let focusEl = null;
const keepFocusEl = (day, el) => { if (el && day.key === dayKey(focus.value)) focusEl = el; };

const withTime = computed(() => props.mode === 'datetime');
const clearable = computed(() => (props.clearable === null ? !props.required : props.clearable));
const value = computed(() => parseWall(props.modelValue));
const time = computed(() => (value.value && value.value.h !== null ? { h: value.value.h, mi: value.value.mi } : null));
const text = computed(() => fieldText(props.modelValue));
const today = todayParis();
const todayKey = dayKey(today);
const minutes = computed(() => Array.from({ length: Math.ceil(60 / props.minuteStep) }, (_, i) => i * props.minuteStep));

// Le mois affiché et le jour qui a le focus du clavier.
const focus = ref(today);
const view = computed(() => ({ y: focus.value.y, m: focus.value.m }));
const focusKey = computed(() => dayKey(focus.value));
const weeks = computed(() => {
  const cells = monthGrid(view.value.y, view.value.m);
  return Array.from({ length: 6 }, (_, i) => cells.slice(i * 7, i * 7 + 7));
});
const isSelected = (day) => value.value !== null && dayKey(value.value) === day.key;

function place() {
  placePopover(trigger.value, pop.value, { width: withTime.value && window.innerWidth >= 640 ? 560 : 320 });
}

async function show() {
  if (props.disabled || open.value) return;
  focus.value = value.value ? { y: value.value.y, m: value.value.m, d: value.value.d } : today;
  open.value = true;
  await nextTick();
  place();
  focusEl?.focus();
  window.addEventListener('scroll', onScroll, true);
  window.addEventListener('resize', place);
  document.addEventListener('pointerdown', onOutside, true);
  document.addEventListener('focusin', onFocusOut);
}

function hide(focusTrigger = true) {
  if (!open.value) return;
  open.value = false;
  window.removeEventListener('scroll', onScroll, true);
  window.removeEventListener('resize', place);
  document.removeEventListener('pointerdown', onOutside, true);
  document.removeEventListener('focusin', onFocusOut);
  if (focusTrigger) trigger.value?.focus();
}
const toggle = () => (open.value ? hide() : show());

function set(next) {
  invalid.value = false;
  if (next !== props.modelValue) {
    emit('update:modelValue', next);
    emit('change', next);
  }
}

function pickDay(day) {
  if (outOfRange(day, props.min, props.max)) return;
  focus.value = { y: day.y, m: day.m, d: day.d };
  if (!withTime.value) {
    set(wallValue(day));
    hide();
    return;
  }
  const [h, mi] = props.defaultTime.split(':').map(Number);
  set(wallValue(day, time.value ?? { h, mi }));
}

function pickTime(part) {
  const day = value.value ?? focus.value;
  const [h, mi] = props.defaultTime.split(':').map(Number);
  set(wallValue(day, { ...(time.value ?? { h, mi }), ...part }));
}

function clear() {
  set('');
  hide();
}

async function moveFocus(day) {
  focus.value = day;
  await nextTick();
  focusEl?.focus();
}
const shiftMonth = (n) => { focus.value = addMonths(focus.value, n); };

function onGridKey(e) {
  const moves = {
    ArrowLeft: () => addDays(focus.value, -1),
    ArrowRight: () => addDays(focus.value, 1),
    ArrowUp: () => addDays(focus.value, -7),
    ArrowDown: () => addDays(focus.value, 7),
    PageUp: () => addMonths(focus.value, e.shiftKey ? -12 : -1),
    PageDown: () => addMonths(focus.value, e.shiftKey ? 12 : 1),
    Home: () => addDays(focus.value, -((new Date(Date.UTC(focus.value.y, focus.value.m - 1, focus.value.d)).getUTCDay() + 6) % 7)),
    End: () => addDays(focus.value, 6 - ((new Date(Date.UTC(focus.value.y, focus.value.m - 1, focus.value.d)).getUTCDay() + 6) % 7)),
  };
  if (moves[e.key]) {
    e.preventDefault();
    e.stopPropagation();
    moveFocus(moves[e.key]());
  }
}

function onOutside(e) {
  if (root.value?.contains(e.target) || pop.value?.contains(e.target)) return;
  hide(false);
}
function onFocusOut(e) {
  if (root.value?.contains(e.target) || pop.value?.contains(e.target)) return;
  hide(false);
}
function onScroll(e) {
  if (pop.value?.contains(e.target)) return;
  place();
}
function onInvalid() {
  invalid.value = true;
  trigger.value?.focus();
}

watch(() => props.disabled, (d) => d && hide(false));
onMounted(() => { layer.value = layerTarget(root.value); });
onBeforeUnmount(() => hide(false));
defineExpose({ focus: () => trigger.value?.focus(), open: show, close: hide });
</script>

<style>
/* Hors `scoped` : le calendrier vit dans <body>. Préfixe `erd-` (le chevron vient d'ErSelect : `ers-caret`). */
.erd { position: relative; display: block; min-width: 0; }
.erd-trigger { display: flex; align-items: center; gap: 10px; width: 100%; text-align: left; cursor: pointer; }
.erd-trigger:disabled { cursor: not-allowed; opacity: .55; }
.erd-trigger[aria-invalid='true'] { border-color: var(--er-red-bright); }
.erd-icon { flex: none; width: 18px; height: 18px; fill: none; stroke: var(--er-gold); stroke-width: 1.4; }
.erd-icon-dot { fill: var(--er-gold-light); stroke: none; }
.erd-value { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.erd-value.is-placeholder { color: var(--er-faint); }
.erd .ers-caret {
  flex: none; width: 8px; height: 8px; margin: -4px 2px 0 0;
  border-right: 2px solid var(--er-gold); border-bottom: 2px solid var(--er-gold); transform: rotate(45deg);
}

.erd-pop {
  position: fixed;
  z-index: 1200;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  overflow-y: auto;
  background: var(--er-panel);
  border: 1px solid var(--er-gold);
  box-shadow: 0 18px 40px rgba(0, 0, 0, .6), 0 0 0 1px rgba(0, 0, 0, .4);
  font-family: var(--er-font-body);
  color: var(--er-text);
}
[data-theme='royaume'] .erd-pop { background: linear-gradient(165deg, rgba(42, 21, 24, .97), rgba(23, 12, 14, .98)), var(--er-panel); }
.erd-pop.has-time { grid-template-columns: minmax(0, 1fr); }
@media (min-width: 640px) {
  .erd-pop.has-time { grid-template-columns: 300px minmax(0, 1fr); }
  .erd-pop.has-time .erd-time { border-top: 0; border-left: 1px solid var(--er-line-soft); }
}
.erd-pop::before,
.erd-pop::after {
  content: ''; position: absolute; width: 10px; height: 10px; pointer-events: none;
  border-color: var(--er-gold-light); border-style: solid;
}
.erd-pop::before { top: -3px; left: -3px; border-width: 2px 0 0 2px; }
.erd-pop::after { bottom: -3px; right: -3px; border-width: 0 2px 2px 0; }

.erd-cal { padding: 12px 12px 6px; }
.erd-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px; }
.erd-month {
  margin: 0;
  font-family: var(--er-font-display);
  font-size: 15px;
  font-weight: 600;
  letter-spacing: .08em;
  text-transform: capitalize;
  color: var(--er-gold-light);
}
.erd-nav {
  width: 36px; height: 36px;
  display: inline-flex; align-items: center; justify-content: center;
  font-size: 22px; line-height: 1; color: var(--er-gold-light);
  background: transparent; border: 1px solid var(--er-line); cursor: pointer;
}
.erd-nav:hover { border-color: var(--er-gold); background: var(--er-panel-2); }
.erd-grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
.erd-grid th {
  padding: 6px 0;
  font-family: var(--er-font-display);
  font-size: 11px;
  font-weight: 500;
  letter-spacing: .1em;
  color: var(--er-faint);
  text-align: center;
}
.erd-grid td { padding: 1px; text-align: center; }
.erd-day {
  width: 100%; height: 36px;
  font: inherit; font-size: 15px;
  color: var(--er-text);
  background: transparent;
  border: 1px solid transparent;
  cursor: pointer;
}
.erd-day:hover:not(:disabled) { background: var(--er-panel-2); border-color: var(--er-line); }
.erd-day.is-out { color: var(--er-faint); }
.erd-day.is-today { border-color: var(--er-line); color: var(--er-gold-light); font-weight: 700; }
.erd-day.is-selected { background: var(--er-gold); border-color: var(--er-gold); color: var(--er-on-gold); font-weight: 700; }
.erd-day:disabled { color: var(--er-faint); opacity: .4; cursor: not-allowed; text-decoration: line-through; }
.erd-day:focus-visible, .erd-chip:focus-visible, .erd-nav:focus-visible { outline: 2px solid var(--ring); outline-offset: 1px; }

.erd-time { padding: 12px; border-top: 1px solid var(--er-line-soft); }
.erd-time-label {
  margin: 0 0 6px;
  font-family: var(--er-font-display);
  font-size: 11px;
  letter-spacing: .2em;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
.erd-chips { display: grid; gap: 4px; margin-bottom: 12px; }
.erd-chips--hours { grid-template-columns: repeat(6, minmax(0, 1fr)); }
.erd-chips--minutes { grid-template-columns: repeat(4, minmax(0, 1fr)); }
.erd-chip {
  height: 34px;
  font-family: var(--er-font-body);
  font-size: 14px;
  font-variant-numeric: tabular-nums;
  color: var(--er-text-soft);
  background: color-mix(in srgb, var(--er-bg) 60%, transparent);
  border: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.erd-chip:hover { border-color: var(--er-gold); color: var(--er-text); }
.erd-chip.is-selected { background: var(--er-gold); border-color: var(--er-gold); color: var(--er-on-gold); font-weight: 700; }

.erd-foot {
  grid-column: 1 / -1;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 12px;
  border-top: 1px solid var(--er-line-soft);
}
.erd-link {
  padding: 0; font: inherit; font-size: 14px; color: var(--er-gold-light);
  background: none; border: 0; text-decoration: underline; text-underline-offset: 3px; cursor: pointer;
}
.erd-link:disabled { color: var(--er-faint); cursor: not-allowed; }
.erd-ok {
  min-width: 64px; height: 38px; padding: 0 14px;
  font-family: var(--er-font-display); font-size: 13px; font-weight: 700; letter-spacing: .1em;
  color: var(--er-on-gold); background: var(--er-gold); border: 1px solid var(--er-gold); cursor: pointer;
}
.erd-ok:hover { background: var(--er-gold-light); }
.erd-link:focus-visible, .erd-ok:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.erd-summary { flex: 1; min-width: 0; font-size: 14px; color: var(--er-muted); text-align: right; }

/* Sur le parchemin des fiches du registre. */
.erd-pop--parchment,
[data-theme='royaume'] .erd-pop--parchment { background: var(--er-parchment); border-color: var(--er-parchment-line); color: var(--er-ink); box-shadow: 0 14px 30px rgba(0, 0, 0, .45); }
.erd-pop--parchment::before, .erd-pop--parchment::after { border-color: var(--er-ink-gold); }
.erd-pop--parchment .erd-month, .erd-pop--parchment .erd-time-label, .erd-pop--parchment .erd-nav, .erd-pop--parchment .erd-link { color: var(--er-ink-red); }
.erd-pop--parchment .erd-nav, .erd-pop--parchment .erd-chip { border-color: var(--er-parchment-line); background: transparent; color: var(--er-ink); }
.erd-pop--parchment .erd-grid th, .erd-pop--parchment .erd-day.is-out, .erd-pop--parchment .erd-summary { color: var(--er-ink-muted); }
.erd-pop--parchment .erd-day { color: var(--er-ink); }
.erd-pop--parchment .erd-day:hover:not(:disabled), .erd-pop--parchment .erd-nav:hover { background: var(--er-parchment-light); border-color: var(--er-parchment-line); }
.erd-pop--parchment .erd-day.is-today { color: var(--er-ink-red); border-color: var(--er-parchment-line); }
.erd-pop--parchment .erd-day.is-selected, .erd-pop--parchment .erd-chip.is-selected, .erd-pop--parchment .erd-ok { background: var(--er-ink-red); border-color: var(--er-ink-red); color: var(--er-wax-text); }
.erd-pop--parchment .erd-foot, .erd-pop--parchment .erd-time { border-color: var(--er-parchment-line); }
</style>
