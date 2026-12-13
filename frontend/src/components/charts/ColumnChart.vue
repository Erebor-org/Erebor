<template>
  <div ref="root" class="cc">
    <div class="cc-frame">
      <div class="cc-axis" aria-hidden="true" :style="{ height: `${height}px` }">
        <span v-for="t in ticks" :key="t" class="cc-tick" :style="{ bottom: `${(100 * t) / top}%` }">{{ t }}</span>
      </div>
      <div ref="scroller" class="cc-scroll">
        <div class="cc-main" :style="{ minWidth }">
          <div class="cc-plot" role="group" :aria-label="ariaLabel" :style="{ height: `${height}px` }">
            <span
              v-for="t in ticks"
              :key="t"
              class="cc-grid"
              :class="{ 'is-base': t === 0 }"
              :style="{ bottom: `${(100 * t) / top}%` }"
              aria-hidden="true"
            ></span>
            <div
              v-for="(cat, i) in categories"
              :key="cat.key"
              class="cc-cat"
              :class="{ 'is-hot': tipIndex === i }"
              tabindex="0"
              :aria-label="[cat.title || cat.label, ...(cat.tipLines || []).map(lineText)].join(', ')"
              :aria-describedby="tipIndex === i ? tipId : undefined"
              @mouseenter="show(i, $event.currentTarget)"
              @mouseleave="hide"
              @focus="show(i, $event.currentTarget)"
              @blur="hide"
            >
              <template v-for="s in series" :key="s.key">
                <span v-if="s.values[i] !== null && s.values[i] !== undefined" class="cc-bar-slot" :style="{ height: `${(100 * s.values[i]) / top}%` }">
                  <span v-if="showValues" class="cc-value">{{ s.values[i] }}</span>
                  <span class="cc-bar" :style="{ background: colorAt(s, i) }"></span>
                </span>
                <span v-else class="cc-bar-slot is-empty" aria-hidden="true"></span>
              </template>
            </div>
          </div>
          <div class="cc-labels" aria-hidden="true">
            <span v-for="cat in categories" :key="cat.key" class="cc-label">{{ cat.label }}</span>
          </div>
        </div>
      </div>
    </div>
    <ChartTooltip
      :id="tipId"
      :visible="tipIndex !== null"
      :title="tipIndex !== null ? (categories[tipIndex].title || categories[tipIndex].label) : ''"
      :lines="tipIndex !== null ? (categories[tipIndex].tipLines || []) : []"
      :left="tipPos.left"
      :top="tipPos.top"
    />
  </div>
</template>

<script setup>
// Colonnes simples ou groupées (spec 07) : une grille discrète, un seul axe (gauche), des barres
// fines aux bouts arrondis, une couleur par série (ou par colonne avec series.colors). Chaque
// groupe de colonnes est focalisable : bulle au survol et au clavier. Une valeur null n'a pas de
// barre (« pas encore suivi »). minWidth : largeur minimale, la zone défile sur mobile.
import { computed, onMounted, reactive, ref, useId } from 'vue';
import ChartTooltip from './ChartTooltip.vue';
import { niceTicks } from '@/utils/statistics';

const props = defineProps({
  /** [{ key, label, title?, tipLines?: (string | { text, accent })[] }] */
  categories: { type: Array, required: true },
  /** [{ key, label, color, colors?: string[], values: (number | null)[] }] */
  series: { type: Array, required: true },
  ariaLabel: { type: String, required: true },
  height: { type: Number, default: 200 },
  showValues: { type: Boolean, default: false },
  minWidth: { type: String, default: '0' },
});

const root = ref(null);
const scroller = ref(null);
const tipId = `cc-tip-${useId()}`;
const tipIndex = ref(null);
const tipPos = reactive({ left: '0px', top: '0px' });

const ticks = computed(() => {
  const max = Math.max(0, ...props.series.flatMap((s) => s.values.filter((v) => v !== null && v !== undefined)));
  return niceTicks(max);
});
const top = computed(() => ticks.value[ticks.value.length - 1] || 1);

const colorAt = (s, i) => s.colors?.[i] || s.color;
const lineText = (line) => line?.text ?? line;

function show(i, el) {
  if (!root.value || !el) return;
  const box = root.value.getBoundingClientRect();
  const r = el.getBoundingClientRect();
  const half = 75;
  const left = Math.min(Math.max(r.left - box.left + r.width / 2, half), box.width - half);
  tipPos.left = `${Math.round(left)}px`;
  // Au-dessus de la plus haute barre du groupe (ou du haut du graphique s'il n'y en a pas).
  const bars = [...el.querySelectorAll('.cc-bar-slot:not(.is-empty)')].map((b) => b.getBoundingClientRect().top);
  const barTop = bars.length ? Math.min(...bars) - 16 : r.top;
  tipPos.top = `${Math.round(Math.max(barTop, r.top) - box.top)}px`;
  tipIndex.value = i;
}
function hide() {
  tipIndex.value = null;
}

// Sur un écran étroit, la zone défile : on l'ouvre sur les mois les plus récents (à droite).
onMounted(() => {
  if (scroller.value) scroller.value.scrollLeft = scroller.value.scrollWidth;
});
</script>

<style scoped>
.cc { position: relative; }
.cc-frame { display: grid; grid-template-columns: 30px minmax(0, 1fr); gap: 6px; padding-top: 18px; }
.cc-scroll { overflow-x: auto; overflow-y: hidden; margin-top: -18px; padding-top: 18px; }
.cc-axis { position: relative; }
.cc-tick {
  position: absolute;
  right: 0;
  transform: translateY(50%);
  font-size: 12px;
  color: var(--er-faint);
  font-variant-numeric: tabular-nums;
}
.cc-main { min-width: 0; }
.cc-plot { position: relative; display: flex; align-items: stretch; }
.cc-grid {
  position: absolute;
  left: 0;
  right: 0;
  height: 1px;
  background: color-mix(in srgb, var(--er-gold) 14%, transparent);
}
.cc-grid.is-base { background: color-mix(in srgb, var(--er-gold) 45%, transparent); }
.cc-cat {
  position: relative;
  flex: 1 1 0;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  gap: 3px;
  min-width: 0;
  padding: 0 2px;
  outline: none;
}
.cc-cat:hover,
.cc-cat.is-hot { background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.cc-cat:focus-visible { box-shadow: inset 0 0 0 2px var(--ring); }
.cc-bar-slot {
  position: relative;
  display: flex;
  flex-direction: column;
  justify-content: flex-end;
  width: min(22px, 40%);
}
.cc-bar-slot.is-empty { height: 0; }
.cc-bar { display: block; flex: 1; border-radius: 4px 4px 0 0; }
.cc-value {
  position: absolute;
  bottom: 100%;
  left: 50%;
  transform: translateX(-50%);
  padding-bottom: 3px;
  font-size: 13px;
  color: var(--er-text-soft);
  font-variant-numeric: tabular-nums;
}
.cc-labels { display: flex; padding-top: 6px; }
.cc-label {
  flex: 1 1 0;
  min-width: 0;
  text-align: center;
  font-size: 13px;
  color: var(--er-muted);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
