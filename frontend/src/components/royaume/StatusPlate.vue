<template>
  <span class="splate" :class="[`splate--${info.tone}`, { 'splate--ink': ink }]">
    <StatusIcon :status="status" :size="16" />{{ label || (short ? info.short : info.label) }}
  </span>
</template>

<script setup>
import { computed } from 'vue';
import StatusIcon from './StatusIcon.vue';
import { statusOf } from '@/utils/memberStatus';

// La plaque de statut (lot 16, maquette V2) : une icône et un nom, jamais la couleur seule.
const props = defineProps({
  status: { type: String, required: true },
  short: { type: Boolean, default: false },
  // Le rang d'un membre, à la place de « Membre ».
  label: { type: String, default: '' },
  // Sur parchemin : encre brune, la médaille passe dans le filet.
  ink: { type: Boolean, default: false },
});
const info = computed(() => statusOf(props.status));
</script>

<style scoped>
.splate {
  --tone: var(--er-medal-bronze);
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 3px 12px 3px 9px;
  font-family: var(--er-font-display);
  font-size: 14px;
  letter-spacing: .06em;
  color: var(--tone);
  border: 1px solid var(--tone);
}
.splate--gold { --tone: var(--er-medal-gold); }
.splate--silver { --tone: var(--er-medal-silver); }
.splate--ink { color: var(--er-ink); background: var(--er-parchment-light); border-color: var(--er-ink-soft); }
.splate :deep(svg) { flex: none; }
</style>
