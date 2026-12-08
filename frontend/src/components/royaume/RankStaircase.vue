<template>
  <div class="rank-staircase">
    <svg :viewBox="`0 0 ${width} 330`" class="rank-staircase-svg" role="img" :aria-label="ariaLabel">
      <defs>
        <radialGradient :id="haloId">
          <stop offset="0" style="stop-color: var(--er-gold-light); stop-opacity: .5" />
          <stop offset="1" style="stop-color: var(--er-gold-light); stop-opacity: 0" />
        </radialGradient>
      </defs>
      <g v-for="step in steps" :key="step.key" :class="`step step--${step.state}${step.summit ? ' step--summit' : ''}`">
        <polygon class="step-left" :points="step.left" />
        <polygon class="step-right" :points="step.right" />
        <polygon class="step-top" :points="step.top" />
        <image
          v-if="step.logo"
          class="step-logo"
          :href="step.logo"
          :x="step.lx - 15"
          :y="step.ly - 24"
          width="30"
          height="30"
        />
      </g>
      <template v-if="marker">
        <circle :cx="marker.x" :cy="marker.y" r="40" :fill="`url(#${haloId})`" />
        <g class="step-marker">
          <path :d="`M${marker.x} ${marker.y - 64} l11 15 l-11 15 l-11 -15 z`" class="step-marker-diamond" />
        </g>
      </template>
      <g v-for="label in labels" :key="`l-${label.key}`" class="step-label" :class="`step-label--${label.state}`">
        <text :x="label.x" :y="label.y" text-anchor="middle" class="step-label-name">{{ label.name }}</text>
        <text :x="label.x" :y="label.y + 18" text-anchor="middle" class="step-label-cond">{{ label.cond }}</text>
        <text v-if="label.count !== null" :x="label.x" :y="label.y + 36" text-anchor="middle" class="step-label-count">{{ label.count }}</text>
      </g>
    </svg>
  </div>
</template>

<script setup>
import { computed, useId } from 'vue';
import { formatRequiredDays, tierState } from '@/utils/seniority';
import { rankLogo } from '@/utils/rankTiers';

// Escalier des rangs en fausse 3D (SVG isométrique, calcul repris de la maquette :
// fonction S(x, y, z) et boucle des marches). La marche du membre est dorée, avec un
// repère flottant. ranks : [{ name, requiredDays, memberCount? }], triés par seuil.
const props = defineProps({
  ranks: { type: Array, required: true },
  currentIndex: { type: Number, default: -1 },
  meLabel: { type: String, default: 'toi' },
});

const haloId = `stair-halo-${useId()}`;
const width = 860;
const su = 40, sox = 40, soy = 190;
const S = (x, y, z) => [(x - y) * 0.866 * su + sox, (x + y) * 0.5 * su - z * su + soy];
const pts = (a) => a.map(p => `${p[0].toFixed(1)},${p[1].toFixed(1)}`).join(' ');

const geometry = computed(() => props.ranks.map((rank, i) => {
  const x0 = i * 1.4, y0 = -i * 1.4 - 1.2, x1 = x0 + 1.2, y1 = y0 + 1.2, z1 = 0.5 + i * 0.42;
  return { rank, i, x0, y0, x1, y1, z1, state: tierState(i, props.currentIndex) };
}));

const steps = computed(() => geometry.value.map(g => ({
  key: g.rank.id ?? g.rank.name,
  // Logo du rang posé sur le dessus de la marche
  logo: rankLogo(g.rank, g.i),
  lx: +S(g.x0 + 0.6, g.y0 + 0.6, g.z1)[0].toFixed(1),
  ly: +S(g.x0 + 0.6, g.y0 + 0.6, g.z1)[1].toFixed(1),
  state: g.state,
  summit: g.i === props.ranks.length - 1 && g.state === 'upcoming',
  left: pts([S(g.x0, g.y1, g.z1), S(g.x1, g.y1, g.z1), S(g.x1, g.y1, 0), S(g.x0, g.y1, 0)]),
  right: pts([S(g.x1, g.y0, g.z1), S(g.x1, g.y1, g.z1), S(g.x1, g.y1, 0), S(g.x1, g.y0, 0)]),
  top: pts([S(g.x0, g.y0, g.z1), S(g.x1, g.y0, g.z1), S(g.x1, g.y1, g.z1), S(g.x0, g.y1, g.z1)]),
})));

const labels = computed(() => geometry.value.map(g => {
  const b = S(g.x1, g.y1, 0);
  const count = g.rank.memberCount;
  return {
    key: g.rank.id ?? g.rank.name,
    state: g.state,
    x: +b[0].toFixed(1),
    y: +(b[1] + 26).toFixed(1),
    name: g.state === 'current' ? `${g.rank.name} · ${props.meLabel}` : g.rank.name,
    cond: formatRequiredDays(g.rank.requiredDays),
    count: count === undefined || count === null ? null : `${count} membre${count > 1 ? 's' : ''}`,
  };
}));

const marker = computed(() => {
  const g = geometry.value[props.currentIndex];
  if (!g) return null;
  const c = S(g.x0 + 0.6, g.y0 + 0.6, g.z1);
  return { x: +c[0].toFixed(1), y: +c[1].toFixed(1) };
});

const ariaLabel = computed(() => {
  const n = props.ranks.length;
  const first = props.ranks[0]?.name, last = props.ranks[n - 1]?.name;
  const me = props.ranks[props.currentIndex];
  const base = `Escalier de ${n} marches, de ${first} à ${last}.`;
  return me ? `${base} La marche ${props.currentIndex + 1}, ${me.name}, est la tienne.` : base;
});
</script>

<style scoped>
.rank-staircase {
  min-width: 0;
  overflow-x: auto;
}
.rank-staircase-svg {
  display: block;
  width: 100%;
  min-width: 560px;
  height: auto;
}
.step polygon {
  stroke-width: 1.2;
  stroke-linejoin: round;
}
/* Franchie : or éteint */
.step--done .step-top { fill: color-mix(in srgb, var(--er-gold) 45%, var(--er-panel)); }
.step--done .step-left { fill: color-mix(in srgb, var(--er-gold) 20%, var(--er-panel)); }
.step--done .step-right { fill: color-mix(in srgb, var(--er-gold) 12%, var(--er-panel)); }
.step--done polygon { stroke: rgba(var(--accent-rgb), 0.6); }
/* Actuelle : or plein */
.step--current .step-top { fill: var(--er-gold); }
.step--current .step-left { fill: color-mix(in srgb, var(--er-gold) 62%, #000); }
.step--current .step-right { fill: color-mix(in srgb, var(--er-gold) 46%, #000); }
.step--current polygon { stroke: var(--er-gold-pale); }
/* À venir : pierre sombre ; le sommet en pierre claire */
.step--upcoming .step-top { fill: color-mix(in srgb, var(--er-text) 18%, var(--er-panel)); }
.step--upcoming .step-left { fill: color-mix(in srgb, var(--er-text) 9%, var(--er-panel)); }
.step--upcoming .step-right { fill: color-mix(in srgb, var(--er-text) 4%, var(--er-panel)); }
.step--upcoming polygon { stroke: rgba(var(--text-rgb), 0.14); }
.step--summit .step-top { fill: #ece4d6; }
.step--summit .step-left { fill: #bdb3a6; }
.step--summit .step-right { fill: #9d9387; }

.step-logo {
  filter: drop-shadow(0 2px 1px rgba(0, 0, 0, 0.5));
}
.step--upcoming .step-logo {
  opacity: 0.55;
  filter: grayscale(0.6) drop-shadow(0 2px 1px rgba(0, 0, 0, 0.5));
}

.step-marker {
  animation: stair-bob 2.4s ease-in-out infinite;
  transform-box: fill-box;
}
.step-marker-diamond {
  fill: var(--er-gold-light);
  stroke: var(--er-bg);
  stroke-width: 2;
}
@keyframes stair-bob {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-7px); }
}

.step-label text {
  font-size: 13px;
}
.step-label-name {
  font-family: var(--er-font-display);
  font-weight: 500;
  fill: var(--er-muted);
}
.step-label--done .step-label-name { fill: var(--er-text); }
.step-label--current .step-label-name { fill: var(--er-gold-pale); font-weight: 700; }
.step-label-cond {
  font-family: var(--er-font-body);
  fill: var(--er-faint);
}
.step-label-count {
  font-family: var(--er-font-body);
  fill: var(--er-gold-light);
}

@media (prefers-reduced-motion: reduce) {
  .step-marker { animation: none; }
}
</style>
