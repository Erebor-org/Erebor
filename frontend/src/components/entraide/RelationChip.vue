<template>
  <span v-if="state" class="en-rel" :style="{ '--rel': state.color }">
    <StateIcon :icon="state.icon" :size="12" /> {{ label }}
  </span>
</template>

<script setup>
import { computed } from 'vue';
import StateIcon from '@/components/profil/StateIcon.vue';
import { DUNGEON_STATES } from '@/utils/helpVocabulary';

// La relation d'un membre au donjon d'une demande, avec la couleur et l'icône de l'état du
// lot 08 : bleu ✓ partant, or ★ fait passer, rose loupe cherche.
const props = defineProps({
  dungeon: { type: String, default: null },
});

const LABELS = { PARTANT: 'Partant', CARRY: 'Fait passer ce donjon', CHERCHE: 'Cherche ce donjon' };
const state = computed(() => DUNGEON_STATES.find((s) => s.code === props.dungeon) || null);
const label = computed(() => LABELS[props.dungeon] || state.value?.short);
</script>

<style scoped>
.en-rel {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 28px;
  padding: 0 8px;
  font-size: 13px;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 50%, transparent);
  border: 1px solid var(--rel);
}
.en-rel svg { color: var(--rel); }
</style>
