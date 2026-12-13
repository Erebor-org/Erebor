<template>
  <svg :width="size" :height="size" viewBox="0 0 16 16" fill="none" stroke="currentColor" aria-hidden="true" focusable="false">
    <path v-if="icon === 'check'" d="M3 8.5l3.2 3L13 4.5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
    <path v-else-if="icon === 'star'" d="M8 1.8l1.9 3.9 4.3.6-3.1 3 .7 4.3L8 11.6l-3.8 2 .7-4.3-3.1-3 4.3-.6z" fill="currentColor" stroke="none" />
    <g v-else-if="icon === 'search'" stroke-width="1.8" stroke-linecap="round"><circle cx="7" cy="7" r="4.2" /><path d="M10.2 10.2L14 14" /></g>
    <g v-else-if="icon === 'trophy'" stroke-width="1.5" stroke-linejoin="round"><path d="M4.5 2.5h7v3a3.5 3.5 0 0 1-7 0z" /><path d="M4.5 3.5H2.5a2 2 0 0 0 2 3M11.5 3.5h2a2 2 0 0 1-2 3M8 9v2.5M5.5 13.5h5" stroke-linecap="round" /></g>
  </svg>
</template>

<script setup>
// Icônes des états des donjons (✓ partant, ★ je fais passer, loupe je cherche) et des succès.
defineProps({
  icon: { type: String, required: true },
  size: { type: Number, default: 14 },
});
</script>
