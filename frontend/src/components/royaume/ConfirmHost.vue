<template>
  <ToolConfirm
    :open="state.open"
    :title="state.title"
    :confirm-label="state.confirmLabel"
    :cancel-label="state.cancelLabel"
    :danger="state.danger"
    @confirm="answerConfirm(true)"
    @cancel="answerConfirm(false)"
  >
    <p v-if="state.body">{{ state.body }}</p>
  </ToolConfirm>
</template>

<script setup>
// La fenêtre de confirmation unique du site (voir useConfirm) : dalle de pierre, focus piégé,
// Échap pour annuler.
import ToolConfirm from '@/components/registre/tools/ToolConfirm.vue';
import '@/components/registre/tools/tools.css';
import { answerConfirm, confirmState as state } from '@/composables/useConfirm';
</script>
