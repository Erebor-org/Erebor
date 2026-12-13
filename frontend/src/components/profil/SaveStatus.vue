<template>
  <span class="save-status" :class="`save-status--${status}`" role="status" aria-live="polite">
    <template v-if="status === 'saving' || status === 'pending'">Enregistrement…</template>
    <template v-else-if="status === 'saved'">enregistré ✓</template>
  </span>
  <p v-if="status === 'error' && error" class="pf-callout pf-callout--error save-error" role="alert">{{ error }}</p>
</template>

<script setup>
// La mention d'enregistrement d'une section : « Enregistrement… », puis « enregistré ✓ ».
// Une erreur s'affiche en dessous, la saisie reste en place.
defineProps({
  status: { type: String, default: 'idle' },
  error: { type: String, default: '' },
});
</script>

<style scoped>
.save-status { min-height: 1em; font-size: 14px; color: var(--er-faint); white-space: nowrap; }
.save-status--saved { color: var(--er-gold-light); }
.save-error { flex-basis: 100%; margin-top: 10px; }
</style>
