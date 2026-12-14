<template>
  <figure class="pc">
    <svg :viewBox="`0 0 ${W} ${H}`" class="pc-svg" role="img" :aria-label="summary">
      <g class="pc-grid">
        <line v-for="t in ticks" :key="t" :x1="PAD_L" :x2="W - PAD_R" :y1="y(t)" :y2="y(t)" />
        <text v-for="t in ticks" :key="`l${t}`" :x="PAD_L - 6" :y="y(t) + 4" text-anchor="end">{{ fmt(t) }}</text>
      </g>
      <polyline v-if="points.length > 1" class="pc-line pc-line--help" :points="line('renownHelp')" />
      <polyline v-if="points.length > 1" class="pc-line pc-line--games" :points="line('renownGames')" />
      <circle v-if="last" class="pc-dot" :cx="x(points.length - 1)" :cy="y(last.renownGames)" r="4" />
      <text class="pc-axis" :x="PAD_L" :y="H - 4">{{ firstLabel }}</text>
      <text class="pc-axis" :x="W - PAD_R" :y="H - 4" text-anchor="end">{{ lastLabel }}</text>
    </svg>
    <figcaption class="pc-legend">
      <span><i class="pc-key pc-key--games" aria-hidden="true" />Renommée des jeux</span>
      <span><i class="pc-key pc-key--help" aria-hidden="true" />Renommée d’entraide</span>
    </figcaption>
  </figure>
</template>

<script setup>
// La courbe de progression (fiche, onglet Taverne ; maquette N8) : Renommée des jeux en trait
// plein, d'entraide en pointillé, cumulées jour après jour. Couleurs d'encre du parchemin
// (tokens : --er-ink-red et --er-ink-partant). Le résumé lisible part dans aria-label.
import { computed } from 'vue';
import { fmt } from '@/utils/taverne';

const props = defineProps({ curve: { type: Array, default: () => [] } });

const W = 560;
const H = 170;
const PAD_L = 44;
const PAD_R = 10;
const PAD_T = 10;
const PAD_B = 22;

const points = computed(() => props.curve);
const last = computed(() => points.value[points.value.length - 1] || null);
const max = computed(() => {
  const m = Math.max(0, ...points.value.map((p) => Math.max(p.renownGames || 0, p.renownHelp || 0)));
  if (m <= 0) return 10;
  const step = 10 ** Math.floor(Math.log10(m));
  return Math.ceil(m / step) * step;
});
const ticks = computed(() => [0, max.value / 2, max.value]);
const x = (i) => PAD_L + (points.value.length > 1 ? (i / (points.value.length - 1)) * (W - PAD_L - PAD_R) : 0);
const y = (v) => PAD_T + (1 - (v || 0) / max.value) * (H - PAD_T - PAD_B);
const line = (key) => points.value.map((p, i) => `${x(i).toFixed(1)},${y(p[key]).toFixed(1)}`).join(' ');

const short = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short' });
const label = (day) => (day ? short.format(new Date(`${day}T12:00:00`)) : '');
const firstLabel = computed(() => label(points.value[0]?.day));
const lastLabel = computed(() => label(last.value?.day));
const summary = computed(() => (last.value
  ? `Progression du ${firstLabel.value} au ${lastLabel.value} : ${fmt(last.value.renownGames)} de Renommée des jeux et ${fmt(last.value.renownHelp)} d’entraide.`
  : 'Pas encore de progression.'));
</script>

<style scoped>
.pc { margin: 0; }
.pc-svg { display: block; width: 100%; height: auto; }
.pc-grid line { stroke: var(--er-parchment-line); stroke-width: 1; }
.pc-grid text, .pc-axis { font-family: var(--er-font-body); font-size: 11px; fill: var(--er-ink-muted); }
.pc-line { fill: none; stroke-width: 2.5; stroke-linejoin: round; stroke-linecap: round; }
.pc-line--games { stroke: var(--er-ink-red); }
.pc-line--help { stroke: var(--er-ink-partant); stroke-dasharray: 2 5; }
.pc-dot { fill: var(--er-ink-red); }
.pc-legend { display: flex; flex-wrap: wrap; gap: 6px 18px; margin-top: 6px; font-size: 13px; color: var(--er-ink-soft); }
.pc-legend span { display: inline-flex; align-items: center; gap: 8px; }
.pc-key { display: inline-block; width: 22px; height: 0; border-top: 2.5px solid var(--er-ink-red); }
.pc-key--help { border-top: 2.5px dotted var(--er-ink-partant); }
</style>
