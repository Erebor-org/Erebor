<template>
  <RegistreDialog :open="open" :labelledby="titleId" variant="pierre" :wide="wide" @close="cancel">
    <h2 :id="titleId" class="tc-title">{{ title }}</h2>
    <div class="tc-body"><slot /></div>
    <div class="tc-foot">
      <button type="button" class="tool-btn" @click="cancel">{{ cancelLabel }}</button>
      <ButtonRoyal :variant="danger ? 'danger' : 'primary'" size="sm" :disabled="busy" @click="$emit('confirm')">
        {{ busy ? busyLabel : confirmLabel }}
      </ButtonRoyal>
    </div>
  </RegistreDialog>
</template>

<script setup>
import RegistreDialog from '@/components/registre/RegistreDialog.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';

// Confirmation des outils du registre : dalle de pierre (Teleport, focus piégé, Échap), bouton
// bordeaux pour une action qui engage. Pendant l'envoi, la fermeture est bloquée.
const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, required: true },
  confirmLabel: { type: String, default: 'Confirmer' },
  cancelLabel: { type: String, default: 'Annuler' },
  busyLabel: { type: String, default: 'En cours…' },
  danger: { type: Boolean, default: true },
  busy: { type: Boolean, default: false },
  wide: { type: Boolean, default: false },
});
const emit = defineEmits(['confirm', 'cancel']);
const titleId = `tc-${Math.random().toString(36).slice(2, 8)}`;

function cancel() {
  if (!props.busy) emit('cancel');
}
</script>

<style scoped>
.tc-title { margin: 0 40px 12px 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.tc-body { display: flex; flex-direction: column; gap: 10px; font-size: 16px; color: var(--er-text-soft); }
.tc-body :deep(p) { margin: 0; }
.tc-foot { display: flex; justify-content: flex-end; gap: 10px; margin-top: 22px; flex-wrap: wrap; }
@media (max-width: 600px) { .tc-foot > * { flex: 1; } }
</style>
