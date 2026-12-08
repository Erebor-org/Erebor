<template>
  <ol class="rank-list" :class="`rank-list--${layout}`" :aria-label="ariaLabel">
    <li v-for="(rank, i) in ranks" :key="rank.id ?? rank.name">
      <button
        type="button"
        class="rank-list-item"
        :class="[`rank-list-item--${stateOf(i)}`, { 'rank-list-item--active': activeIndex === i }]"
        :aria-current="i === currentIndex ? 'step' : undefined"
        :aria-pressed="visitedIndex === i ? 'true' : 'false'"
        @mouseenter="$emit('hover', i)"
        @focus="$emit('hover', i)"
        @mouseleave="$emit('hover', -1)"
        @blur="$emit('hover', -1)"
        @click="$emit('visit', i)"
      >
        <RankDiamond :state="stateOf(i)" :size="11" :img="rankLogo(rank, i)" :logo-size="layout === 'row' ? 24 : 22" />
        <span>{{ rank.name }}<template v-if="i === currentIndex">&nbsp;· {{ meLabel }}</template></span>
      </button>
    </li>
  </ol>
</template>

<script setup>
import RankDiamond from './RankDiamond.vue';
import { tierState } from '@/utils/seniority';
import { rankLogo } from '@/utils/rankTiers';

// Les 8 rangs d'ancienneté, en 2 colonnes (layout « columns ») ou en une ligne de boutons
// encadrés qui passe à la ligne (layout « row », héros de l'accueil v2). Survol ou focus : `hover` (index, -1 en sortie) ;
// clic ou Entrée : `visit`. Le parent relie ces événements à la montagne.
const props = defineProps({
  ranks: { type: Array, required: true },
  currentIndex: { type: Number, default: -1 },
  activeIndex: { type: Number, default: -1 },
  visitedIndex: { type: Number, default: -1 },
  meLabel: { type: String, default: 'toi' },
  ariaLabel: { type: String, default: 'Les paliers d’ancienneté' },
  layout: { type: String, default: 'columns', validator: (v) => ['columns', 'row'].includes(v) },
});
defineEmits(['hover', 'visit']);

const stateOf = (i) => tierState(i, props.currentIndex);
</script>

<style scoped>
.rank-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 2px 16px;
  max-width: 440px;
}
.rank-list--row {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 6px;
  max-width: none;
}
.rank-list-item {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  min-height: 40px;
  padding: 0 8px;
  font-family: var(--er-font-body);
  font-size: 15px;
  text-align: left;
  background: transparent;
  border: 0;
  cursor: pointer;
}
.rank-list--row .rank-list-item {
  width: auto;
  padding: 0 12px;
  border: 1px solid color-mix(in srgb, var(--er-gold) 40%, transparent);
}
.rank-list-item--done { color: var(--er-text); }
.rank-list-item--current { color: var(--er-gold-pale); font-weight: 700; }
.rank-list-item--upcoming { color: var(--er-faint); }
.rank-list-item:hover,
.rank-list-item--active,
.rank-list-item[aria-pressed='true'] {
  background-color: rgba(var(--accent-rgb), 0.16);
}
.rank-list-item:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 1px;
}
</style>
