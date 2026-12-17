<template>
  <svg class="eti" :width="size" :height="size" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
    <g fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
      <template v-if="glyph === 'book'">
        <path d="M12 6.5C10 5 7 4.6 3.5 5v13c3.5-.4 6.5 0 8.5 1.5 2-1.5 5-1.9 8.5-1.5V5C17 4.6 14 5 12 6.5Z" />
        <path d="M12 6.5v13" />
      </template>
      <template v-else-if="glyph === 'brush'">
        <path d="M14.5 4.5l5 5-7.5 7.5-5-5z" />
        <path d="M7 12l-2.6 2.6a2.5 2.5 0 0 0 0 3.5l-.9 2.4 2.4-.9a2.5 2.5 0 0 0 3.5 0L12 17" />
      </template>
      <template v-else-if="glyph === 'swords'">
        <path d="M4 4l9 9M4 4h3.5L14 10.5M4 4v3.5l6.5 6.5" />
        <path d="M20 4l-9 9M20 4h-3.5M20 4v3.5" />
        <path d="M8 16l-3 3M16 16l3 3M6.5 14.5l3 3M17.5 14.5l-3 3" />
      </template>
      <template v-else-if="glyph === 'wheel'">
        <circle cx="12" cy="12" r="8.5" />
        <circle cx="12" cy="12" r="2" />
        <path d="M12 3.5v6.5M12 14v6.5M3.5 12H10M14 12h6.5M6 6l4.6 4.6M13.4 13.4 18 18M18 6l-4.6 4.6M10.6 13.4 6 18" />
      </template>
      <template v-else-if="glyph === 'compass'">
        <circle cx="12" cy="12" r="8.5" />
        <path d="M15.5 8.5l-2 5-5 2 2-5z" />
        <path d="M12 3.5v1.5M12 19v1.5M3.5 12H5M19 12h1.5" />
      </template>
      <path v-else d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z" />
    </g>
  </svg>
</template>

<script setup>
// Le pictogramme d'un type d'événement (utils/events.js, EVENT_TYPES). Décoratif : le nom du type
// l'accompagne toujours.
import { computed } from 'vue';
import { typeGlyph } from '@/utils/events';

const props = defineProps({
  type: { type: String, default: 'AUTRE' },
  size: { type: Number, default: 16 },
});
const glyph = computed(() => typeGlyph(props.type));
</script>

<style scoped>
.eti { flex: none; color: var(--er-gold); }
</style>
