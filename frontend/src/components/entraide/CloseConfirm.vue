<template>
  <div class="en-confirm" :class="`en-confirm--${variant}`" role="group" :aria-label="label">
    <p class="en-confirm-text">{{ text }}</p>
    <div class="en-confirm-actions">
      <ButtonRoyal :variant="variant === 'danger' ? 'danger' : undefined" size="sm" :disabled="busy" @click="$emit('confirm')">{{ busy ? busyLabel : confirmLabel }}</ButtonRoyal>
      <button type="button" class="pf-btn" :disabled="busy" @click="$emit('cancel')">Annuler</button>
    </div>
  </div>
</template>

<script setup>
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';

// Confirmation en place (pas de fenêtre) : clore une demande (auteur ou table ronde), ou une
// action qui publie quelque chose (« Proposer un passage », variant royal).
defineProps({
  busy: { type: Boolean, default: false },
  text: { type: String, default: 'Clore la demande ? Les inscrits sont prévenus et elle quitte le tableau. Ce n\'est pas réversible.' },
  confirmLabel: { type: String, default: 'Oui, clore' },
  busyLabel: { type: String, default: 'Clôture…' },
  label: { type: String, default: 'Confirmer la clôture' },
  variant: { type: String, default: 'danger', validator: (v) => ['danger', 'royal'].includes(v) },
});
defineEmits(['confirm', 'cancel']);
</script>

<style scoped>
.en-confirm { padding: 14px 16px; }
.en-confirm--danger { background: color-mix(in srgb, var(--er-red) 22%, transparent); border-left: 3px solid var(--er-red-bright); }
.en-confirm--royal { background: color-mix(in srgb, var(--er-gold) 12%, transparent); border-left: 3px solid var(--er-gold); }
.en-confirm-text { margin: 0 0 12px; font-size: 15px; line-height: 1.45; color: var(--er-text); }
.en-confirm-actions { display: flex; flex-wrap: wrap; gap: 10px; }
</style>
