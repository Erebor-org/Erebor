<template>
  <WheelPage
    ref="pageRef"
    title="La roue des nombres"
    intro="Un nombre entre deux bornes : un lot de la tombola, l’ordre de passage, le nombre de tours d’un défi."
    left-title="La plage"
    right-title="Le nombre tiré"
  >
    <WheelStage3D
      :segments="segments"
      :highlight="d.highlight.value"
      :spin-request="d.spinRequest.value"
      :size="560"
      @done="onDone"
    />
    <div class="wn-launch">
      <ButtonRoyal size="lg" :disabled="!d.canSpin.value" @click="launch">
        Lancer la roue <kbd class="wn-kbd">Espace</kbd>
      </ButtonRoyal>
      <p class="wn-status" aria-live="polite">{{ status }}</p>
    </div>

    <template #left-meta>
      <span class="wn-count">{{ error ? '—' : numbers.length }} nombres</span>
    </template>
    <template #left>
      <div class="wn-bounds">
        <div v-for="b in BOUNDS" :key="b.key" class="wn-bound">
          <label :for="`wn-${b.key}`" class="wn-tk">{{ b.label }}</label>
          <div class="wn-numin er-stone-in">
            <button type="button" :aria-label="`${b.label} : moins un`" :disabled="d.spinning.value || range[b.key] <= BOUND_MIN" @click="step(b.key, -1)">−</button>
            <input
              :id="`wn-${b.key}`"
              type="number"
              inputmode="numeric"
              :min="BOUND_MIN"
              :max="BOUND_MAX"
              step="1"
              :value="range[b.key]"
              :disabled="d.spinning.value"
              :aria-invalid="error ? 'true' : undefined"
              :aria-describedby="error ? 'wn-err' : undefined"
              @change="setBound(b.key, $event.target)"
            />
            <button type="button" :aria-label="`${b.label} : plus un`" :disabled="d.spinning.value || range[b.key] >= BOUND_MAX" @click="step(b.key, 1)">+</button>
          </div>
        </div>
      </div>
      <div class="wn-presets">
        <span class="wn-tk">Raccourcis</span>
        <div class="wn-chips">
          <button
            v-for="p in PRESETS"
            :key="p.label"
            type="button"
            class="wn-chip"
            :aria-pressed="String(range.min === p.min && range.max === p.max)"
            :disabled="d.spinning.value"
            @click="setRange(p.min, p.max)"
          >
            {{ p.label }}
          </button>
        </div>
      </div>
      <p v-if="error" id="wn-err" class="wn-err" role="alert">{{ error }}</p>
      <p class="wn-note">{{ rangeHelp(error ? 0 : numbers.length) }}</p>
    </template>

    <template #right>
      <div class="wn-tablet" :class="{ 'is-on': shown }">
        <span v-if="shown" :key="shown.item.key" class="wn-num er-carved" :style="{ fontSize: `${numSize(shown.item.key)}px` }">{{ shown.item.key }}</span>
        <span v-else class="wn-q" aria-hidden="true">?</span>
      </div>
      <p class="wn-line">{{ shown ? `tiré entre ${shown.context.min} et ${shown.context.max}` : 'Lance la roue : le nombre tiré sera gravé ici.' }}</p>
      <div class="wn-hist">
        <span class="wn-tk">Derniers tirages</span>
        <ol v-if="d.history.value.length" class="wn-chips">
          <li v-for="(h, i) in d.history.value" :key="i" class="wn-hchip">{{ h.item.key }}</li>
        </ol>
        <p v-else class="wn-note">Aucun tirage pour l’instant.</p>
      </div>
    </template>
  </WheelPage>
</template>

<script setup>
// La roue des nombres (spec 11, § 6 ; maquette P3). Des entiers de 0 à 9999, 200 nombres au
// plus ; la plage par défaut reste 6 à 30. Le tirage est fait par useDrawWheel avant l'animation.
import { computed, defineAsyncComponent, reactive, ref } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import WheelPage from '@/components/roues/WheelPage.vue';
import { useDrawWheel } from '@/composables/useDrawWheel';
import { useWheelHotkey } from '@/composables/useWheelHotkey';
import {
  BOUND_MAX, BOUND_MIN, DEFAULT_RANGE, HISTORY_SIZE, PRESETS,
  clampBound, numberSegment, numberStatus, numbersIn, rangeError, rangeHelp,
} from '@/utils/wheelNumbers';

// La scène Three.js n'est chargée qu'ici, à la demande.
const WheelStage3D = defineAsyncComponent(() => import('@/components/roues/WheelStage3D.vue'));

const BOUNDS = [
  { key: 'min', label: 'De' },
  { key: 'max', label: 'À' },
];

const range = reactive({ ...DEFAULT_RANGE });
const error = computed(() => rangeError(range.min, range.max));
const numbers = computed(() => numbersIn(range.min, range.max));
const items = computed(() => numbers.value.map(numberSegment));
const segments = items;
const d = useDrawWheel({ items, historySize: HISTORY_SIZE });
const pageRef = ref(null);

/** Le résultat n'est montré qu'à l'arrêt de la roue. */
const shown = computed(() => (d.spinning.value ? null : d.result.value));
const status = computed(() => numberStatus({ min: range.min, max: range.max, error: error.value, spinning: d.spinning.value, result: shown.value }));

/** Le nombre tient dans la tablette : 96 px jusqu'à 2 chiffres, plus petit au-delà. */
const numSize = (n) => ({ 3: 76, 4: 60 })[String(n).length] ?? 96;

function setRange(min, max) {
  if (d.spinning.value) return;
  range.min = min;
  range.max = max;
}

function setBound(key, input) {
  if (d.spinning.value) return;
  range[key] = clampBound(input.value, range[key]);
  // La valeur affichée suit la valeur gardée (saisie vide, décimale ou hors bornes).
  input.value = String(range[key]);
}

function step(key, delta) {
  if (d.spinning.value) return;
  range[key] = clampBound(range[key] + delta, range[key]);
}

function launch() {
  d.spin({ min: range.min, max: range.max });
}

function onDone(k) {
  d.onDone(k);
  // Sur téléphone, le résultat est dans un volet : on l'ouvre.
  if (pageRef.value?.open) pageRef.value.open.right = true;
}

useWheelHotkey(launch, computed(() => true));
</script>

<style scoped>
.wn-launch { display: flex; flex-direction: column; align-items: center; gap: 8px; }
.wn-kbd {
  margin-left: 10px; padding: 1px 6px; font: 600 11px/1.6 var(--er-font-display); letter-spacing: .08em;
  border: 1px solid color-mix(in srgb, var(--er-on-gold) 45%, transparent); color: inherit; background: transparent;
}
.wn-status { margin: 0; min-height: 1.5em; font-size: 16px; color: var(--er-text-soft); text-align: center; }
.wn-count {
  padding: 1px 8px; font-size: 13px; white-space: nowrap; color: var(--er-gold-pale);
  background: color-mix(in srgb, var(--er-gold) 18%, transparent); border: 1px solid color-mix(in srgb, var(--er-gold) 40%, transparent);
}
.wn-tk { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .16em; text-transform: uppercase; color: var(--er-gold-light); }
.wn-bounds { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.wn-bound { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.wn-numin { display: grid; grid-template-columns: 44px minmax(0, 1fr) 44px; align-items: stretch; padding: 0; }
.wn-numin button {
  min-height: 52px; border: 0; background: color-mix(in srgb, var(--er-bg) 60%, transparent);
  color: var(--er-gold-pale); font-size: 22px; cursor: pointer;
}
.wn-numin button:hover:not(:disabled) { background: color-mix(in srgb, var(--er-gold) 15%, transparent); }
.wn-numin button:disabled { opacity: .4; cursor: not-allowed; }
.wn-numin input {
  min-width: 0; height: 52px; border: 0; border-left: 1px solid var(--er-line-soft); border-right: 1px solid var(--er-line-soft);
  background: transparent; text-align: center; font-family: var(--er-font-display); font-size: 24px; font-weight: 700; color: var(--er-gold-pale);
  -moz-appearance: textfield; appearance: textfield;
}
.wn-numin input::-webkit-outer-spin-button, .wn-numin input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
.wn-numin input[aria-invalid='true'] { color: var(--er-red-bright); }
.wn-numin :focus-visible { outline: 2px solid var(--er-gold-pale); outline-offset: -2px; }
.wn-presets { display: flex; flex-direction: column; gap: 8px; }
.wn-chips { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 6px; }
.wn-chip {
  display: inline-flex; align-items: center; min-height: 36px; padding: 0 12px;
  border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 60%, transparent);
  color: var(--er-text-soft); font: inherit; font-size: 14px; cursor: pointer;
}
.wn-chip:hover:not(:disabled) { border-color: var(--er-gold); }
.wn-chip[aria-pressed='true'] { background: var(--er-gold-light); border-color: var(--er-gold); color: var(--er-on-gold); font-weight: 700; }
.wn-chip:disabled { opacity: .5; cursor: not-allowed; }
.wn-err {
  margin: 0; padding: 8px 10px; font-size: 15px; color: var(--er-text);
  border: 1px solid var(--er-red-bright); background: color-mix(in srgb, var(--er-red) 30%, transparent);
}
.wn-note { margin: 0; font-size: 14px; color: var(--er-muted); }

/* La tablette de pierre où le nombre est gravé */
.wn-tablet {
  display: grid; place-items: center; width: 220px; max-width: 100%; height: 200px; margin: 0 auto;
  background:
    radial-gradient(ellipse at 50% 35%, color-mix(in srgb, var(--er-gold) 16%, transparent), transparent 65%),
    linear-gradient(160deg, var(--er-panel-2), var(--er-panel) 60%, var(--er-bg));
  border: 2px solid var(--er-gold);
  box-shadow: inset 0 0 0 6px rgba(0, 0, 0, .25), inset 0 -8px 18px rgba(0, 0, 0, .6), var(--er-shadow-panel);
  clip-path: polygon(8% 0, 92% 0, 100% 8%, 100% 100%, 0 100%, 0 8%);
}
.wn-num { font-family: var(--er-font-display); font-weight: 700; font-size: 96px; line-height: 1; animation: wn-in .45s ease-out both; }
.wn-q { font-family: var(--er-font-display); font-size: 64px; color: color-mix(in srgb, var(--er-gold) 35%, transparent); }
.wn-line { margin: 0; text-align: center; font-size: 15px; color: var(--er-text-soft); }
.wn-hist { display: flex; flex-direction: column; gap: 6px; }
.wn-hchip {
  display: inline-flex; align-items: center; min-height: 32px; padding: 0 10px;
  font-family: var(--er-font-display); font-weight: 700; font-size: 15px; color: var(--er-gold-pale);
  background: color-mix(in srgb, var(--er-bg) 60%, transparent); border: 1px solid var(--er-line);
}
@keyframes wn-in { from { opacity: 0; transform: scale(.85); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) {
  .wn-num { animation: none; }
}
@media (max-width: 1279.98px) {
  .wn-bounds { grid-template-columns: 1fr; }
}
@media (max-width: 1023.98px) {
  .wn-bounds { grid-template-columns: 1fr 1fr; }
}
</style>
