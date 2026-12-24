<template>
  <svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <template v-if="status === 'MEMBRE'">
      <path d="M12 3l7 9-7 9-7-9z" />
      <path d="M12 8.5l2.8 3.5-2.8 3.5L9.2 12z" fill="currentColor" stroke="none" />
    </template>
    <template v-else-if="status === 'AMI'">
      <path d="M2 20L9.5 6l3 5L15 7.5 22 20z" />
      <path d="M9.5 20v-3.5a2.5 2.5 0 015 0V20z" fill="currentColor" stroke="none" />
    </template>
    <template v-else>
      <path d="M8 21L15.5 4.5" stroke-width="2" />
      <path d="M15.5 4.5a3 3 0 103.2 3.6" />
      <path d="M3 21h16" />
    </template>
  </svg>
</template>

<script setup>
// L'icône d'un statut (lot 16) : losange du membre, montagne de l'ami, bâton du voyageur.
defineProps({
  status: { type: String, required: true },
  size: { type: Number, default: 18 },
});
</script>
