<template>
  <span
    v-if="rank"
    class="cc"
    :class="`cc--${rank}`"
    role="img"
    :aria-label="label"
    :title="label"
    tabindex="0"
  >
    <svg viewBox="0 0 20 18" :width="size" :height="Math.round(size * .9)" aria-hidden="true">
      <path d="M2 15 L1 5 L6 9 L10 2 L14 9 L19 5 L18 15 Z" fill="currentColor" stroke="var(--er-bg)" stroke-width="1" stroke-linejoin="round" />
      <rect x="2" y="15" width="16" height="2.4" fill="currentColor" stroke="var(--er-bg)" stroke-width="1" />
      <text x="10" y="13.2" text-anchor="middle" font-size="6.5" font-weight="700" fill="var(--er-bg)">{{ rank }}</text>
    </svg>
  </span>
</template>

<script setup>
// La couronne des champions du mois (spec 10.1, § 11) : or, argent ou bronze, le rang gravé, à
// droite du pseudo, partout où le membre apparaît, pendant tout le mois qui suit son podium.
// Rien ne bouge. Au survol et au focus : « Couronne de novembre : 1ʳᵉ place de l'Ascension ».
// Jamais sur un portrait de classe. La donnée vient du serveur (`crown: { rank, season }`).
import { computed } from 'vue';
import { seasonLabel } from '@/utils/taverne';

const props = defineProps({
  rank: { type: Number, default: null },
  season: { type: String, default: '' },
  size: { type: Number, default: 18 },
});

const label = computed(() => {
  const place = props.rank === 1 ? '1ʳᵉ' : `${props.rank}ᵉ`;
  return `Couronne de ${seasonLabel(props.season)} : ${place} place de l’Ascension`;
});
</script>

<style scoped>
.cc { display: inline-flex; flex: none; align-items: center; vertical-align: -2px; margin-left: 4px; line-height: 0; cursor: help; }
.cc:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; border-radius: 2px; }
.cc--1 { color: var(--er-medal-gold); }
.cc--2 { color: var(--er-medal-silver); }
.cc--3 { color: var(--er-medal-bronze); }
</style>
