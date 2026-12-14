<template>
  <FramePanel variant="gradient">
    <h2 class="tv-h2">Mode</h2>
    <div class="en-seg mp-seg" role="group" aria-label="Mode de jeu">
      <button type="button" :aria-pressed="mode === 'jour' ? 'true' : 'false'" @click="$emit('mode', 'jour')">Du jour</button>
      <button type="button" :aria-pressed="mode === 'libre' ? 'true' : 'false'" @click="$emit('mode', 'libre')">Libre · 90 s</button>
    </div>
    <slot />
  </FramePanel>
</template>

<script setup>
// Le choix « Du jour » / « Libre · 90 s » des pages de jeu (maquettes N2, N3).
import FramePanel from '@/components/royaume/FramePanel.vue';
import './taverne.css';

defineProps({ mode: { type: String, default: 'jour' } });
defineEmits(['mode']);
</script>

<style scoped>
.mp-seg { display: flex; width: 100%; margin-bottom: 14px; }
.mp-seg button { flex: 1; }
</style>
