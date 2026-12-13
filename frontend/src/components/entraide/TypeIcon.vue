<template>
  <svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    <g v-if="icon === 'dungeon'"><path d="M4 20V9.5L12 4l8 5.5V20" /><path d="M9.5 20v-5.5a2.5 2.5 0 0 1 5 0V20" /></g>
    <g v-else-if="icon === 'job'"><path d="M14.5 4.5l5 5-8.5 8.5-5-5z" /><path d="M6 13l-2 2 5 5 2-2" /></g>
    <g v-else-if="icon === 'quest'"><path d="M7 3.5h8.5L18 6v14.5H7z" /><path d="M10 9h5M10 12.5h5M10 16h3" /></g>
    <path v-else-if="icon === 'other'" d="M12 3.6l2.5 5.1 5.6.8-4 3.9.9 5.6-5-2.6-5 2.6.9-5.6-4-3.9 5.6-.8z" />
    <g v-else-if="icon === 'clock'"><circle cx="12" cy="12" r="8" /><path d="M12 7.5V12l3 2" /></g>
  </svg>
</template>

<script setup>
// Icônes de l'entraide : les quatre types de demande (donjon, métier, quête, autre) et l'horloge.
defineProps({
  icon: { type: String, required: true },
  size: { type: Number, default: 20 },
});
</script>
