<template>
  <div v-if="show" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4">
    <div class="glass-modal rounded-2xl p-8 max-w-md w-full">
      <h2 class="text-xl font-serif font-bold text-theme-primary mb-4">{{ title }}</h2>
      <p class="text-theme-text mb-6">{{ message }}</p>
      <div class="flex justify-end gap-3">
        <button @click="$emit('cancel')" :disabled="busy" class="disabled:opacity-50 px-4 py-2 rounded-lg bg-theme-bg-muted text-theme-text hover:bg-theme-error/10 border border-theme-border transition-colors">Annuler</button>
        <button @click="!busy && $emit('confirm')" :disabled="busy" class="px-4 py-2 rounded-lg bg-theme-primary text-white hover:bg-theme-primary-hover font-semibold transition-colors disabled:opacity-50 disabled:cursor-not-allowed">{{ busy ? 'En cours…' : (confirmText || 'Confirmer') }}</button>
      </div>
    </div>
  </div>
</template>

<script>
export default {
  name: 'ConfirmModal',
  props: {
    show: { type: Boolean, required: true },
    title: { type: String, default: 'Confirmation' },
    message: { type: String, required: true },
    confirmText: { type: String, default: 'Confirmer' },
    busy: { type: Boolean, default: false },
  },
};
</script>
