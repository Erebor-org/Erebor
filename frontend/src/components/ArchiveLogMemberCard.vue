<template>
  <div class="al-card" :class="[`al-card--${item.status}`, { 'al-card--nested': nested }]">
    <MemberCell
      :pseudo="item.pseudo || item.logPseudo"
      :cls="item.status === 'not_found' ? '' : item.class"
      :who="item"
      :rank="item.type === 'character' ? rank : null"
      :muted="item.status === 'already_archived'"
    >
      <span v-if="item.status === 'not_found'">Aucune correspondance dans le registre</span>
      <template v-else-if="item.type === 'mule'">
        <span class="tool-tag tool-tag--neutral">Mule</span>
        <span v-if="item.mainCharacterPseudo && !nested">de {{ item.mainCharacterPseudo }}</span>
      </template>
      <span v-else-if="mules">· {{ mules }} mule{{ mules > 1 ? 's' : '' }}</span>
    </MemberCell>
    <span v-if="statusLabel" class="tool-tag" :class="statusClass">{{ statusLabel }}</span>
    <button
      v-if="removable"
      type="button"
      class="tool-chip-x al-x"
      :aria-label="`Retirer ${item.pseudo} de l'archivage`"
      @click="$emit('remove', item)"
    >×</button>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import MemberCell from '@/components/registre/tools/MemberCell.vue';

// Une ligne de l'archivage depuis le log : un personnage ou une mule, avec son statut.
// `nested` : mule rangée sous son personnage (on ne répète pas « de X »).
const props = defineProps({
  item: { type: Object, required: true },
  rank: { type: Object, default: null },
  mules: { type: Number, default: 0 },
  removable: { type: Boolean, default: false },
  nested: { type: Boolean, default: false },
  showStatus: { type: Boolean, default: false },
});
defineEmits(['remove']);

const LABELS = { to_archive: 'À archiver', archived: 'Archivé', already_archived: 'Déjà archivé', not_found: 'Introuvable' };
const statusLabel = computed(() => (props.showStatus ? LABELS[props.item.status] : ''));
const statusClass = computed(() => ({
  'tool-tag--gold': ['to_archive', 'archived'].includes(props.item.status),
  'tool-tag--neutral': props.item.status === 'already_archived',
  'tool-tag--red': props.item.status === 'not_found',
}));
</script>

<style scoped>
.al-card {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
  padding: 8px 10px;
  border: 1px solid var(--er-line-soft);
  background: rgba(0, 0, 0, .22);
}
.al-card > :first-child { flex: 1; min-width: 0; }
.al-card--nested { margin-left: 28px; border-left: 2px solid var(--er-line); }
.al-x { margin-right: 0; width: 36px; height: 36px; font-size: 22px; }
</style>
