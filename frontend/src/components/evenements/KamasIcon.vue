<template>
  <svg class="kmi" :width="size" :height="size" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
    <path d="M12 2.5l2 5.2 5.5-2.2-2.2 5.5 5.2 2-5.2 2 2.2 5.5-5.5-2.2-2 5.2-2-5.2-5.5 2.2 2.2-5.5-5.2-2 5.2-2-2.2-5.5 5.5 2.2z" />
    <circle cx="12" cy="13" r="3.2" class="kmi-hole" />
  </svg>
</template>

<script setup>
// Le kama : une étoile d'or dessinée (aucun visuel du pack n'en donne). Décoratif : le montant
// est toujours écrit à côté, suivi de « kamas » quand le contexte ne le dit pas.
defineProps({ size: { type: Number, default: 16 } });
</script>

<style scoped>
.kmi { flex: none; fill: var(--er-gold); }
.kmi-hole { fill: var(--er-bg); opacity: .55; }
</style>
