<template>
  <div class="tlp">
    <span id="tlp-l" class="tlp-l">Éléments conseillés pour</span>
    <SegmentedButtons :model-value="tier" :options="OPTIONS" aria-label="Éléments conseillés pour" :disabled="disabled" @update:model-value="$emit('update:tier', $event)" />
  </div>
</template>

<script setup>
// Le palier (spec 11, § 5.7) : « Leveling » (1 à 199) ou « Niveau 200 » (équipe). Il change
// l'élément de toutes les cartes, sauf celles où le joueur a choisi lui-même.
import SegmentedButtons from '@/components/charts/SegmentedButtons.vue';
import { TIERS } from '@/utils/classRoles';

const OPTIONS = Object.values(TIERS).map((t) => ({ value: t.key, label: `${t.label} · ${t.hint}` }));

defineProps({
  tier: { type: String, required: true },
  disabled: { type: Boolean, default: false },
});
defineEmits(['update:tier']);
</script>

<style scoped>
.tlp { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; }
.tlp-l { font-family: var(--er-font-display); font-size: 13px; letter-spacing: .16em; text-transform: uppercase; color: var(--er-gold-light); }
</style>
