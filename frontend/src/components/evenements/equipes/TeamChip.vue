<template>
  <span v-if="label" class="tmc" :class="{ 'tmc--short': short }">{{ short ? 'Par équipes' : label }}</span>
</template>

<script setup>
// La pastille « Par équipes · de 2 à 4 » (lot 12.1) : sur la bannière, les cartes et la gestion.
// `short` : « Par équipes » seul, là où la place manque. Rien pour un événement individuel.
import { computed } from 'vue';
import { teamLabel } from '@/utils/eventsTeams';

const props = defineProps({
  event: { type: Object, required: true },
  short: { type: Boolean, default: false },
});
const label = computed(() => teamLabel(props.event));
</script>

<style scoped>
.tmc {
  display: inline-flex; align-items: center; padding: 4px 10px; white-space: nowrap;
  border: 1px solid var(--er-state-partant); background: color-mix(in srgb, var(--er-bg) 82%, transparent);
  color: var(--er-state-partant); font-size: 13px;
}
.tmc--short { padding: 2px 8px; font-size: 12px; font-weight: 700; }
</style>
