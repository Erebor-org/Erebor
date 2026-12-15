<template>
  <!-- L'Ascension : une montagne et son drapeau (rappel de la montagne de l'accueil) ;
       la Précision : une cible et sa flèche. -->
  <svg class="li" viewBox="0 0 40 40" width="40" height="40" aria-hidden="true">
    <template v-if="kind === 'mountain'">
      <path d="M4 33 L16 13 L22 22 L26 17 L36 33 Z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
      <path d="M16 13 V5 M16 5 L23 7.5 L16 10" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
      <path d="M12 20 L16 23 L19 19" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" />
    </template>
    <template v-else>
      <circle cx="18" cy="22" r="13" fill="none" stroke="currentColor" stroke-width="2" />
      <circle cx="18" cy="22" r="7.5" fill="none" stroke="currentColor" stroke-width="2" />
      <circle cx="18" cy="22" r="2.5" fill="currentColor" />
      <path d="M18 22 L33 7 M28 6 L33 7 L34 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
    </template>
  </svg>
</template>

<script setup>
defineProps({ kind: { type: String, required: true, validator: (v) => ['mountain', 'target'].includes(v) } });
</script>

<style scoped>
.li { flex: none; color: var(--er-gold-light); }
</style>
