<template>
  <div class="en-confirm" role="group" aria-label="Confirmer la clôture">
    <p class="en-confirm-text">Clore la demande ? Les inscrits sont prévenus et elle quitte le tableau. Ce n'est pas réversible.</p>
    <div class="en-confirm-actions">
      <ButtonRoyal variant="danger" size="sm" :disabled="busy" @click="$emit('confirm')">{{ busy ? 'Clôture…' : 'Oui, clore' }}</ButtonRoyal>
      <button type="button" class="pf-btn" :disabled="busy" @click="$emit('cancel')">Annuler</button>
    </div>
  </div>
</template>

<script setup>
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';

// Confirmation en place (pas de fenêtre) avant de clore une demande : auteur ou table ronde.
defineProps({ busy: { type: Boolean, default: false } });
defineEmits(['confirm', 'cancel']);
</script>

<style scoped>
.en-confirm { padding: 14px 16px; background: color-mix(in srgb, var(--er-red) 22%, transparent); border-left: 3px solid var(--er-red-bright); }
.en-confirm-text { margin: 0 0 12px; font-size: 15px; line-height: 1.45; color: var(--er-text); }
.en-confirm-actions { display: flex; flex-wrap: wrap; gap: 10px; }
</style>
