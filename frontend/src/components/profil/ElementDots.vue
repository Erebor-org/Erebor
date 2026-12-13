<template>
  <span v-if="modelValue.length" class="el-dots">
    <span v-for="code in modelValue" :key="code" class="pf-dot" :style="{ background: color(code) }" aria-hidden="true"></span>
    <span class="el-dots-text">{{ modelValue.map((c) => labelOf(ELEMENTS, c)).join(', ') }}</span>
  </span>
  <span v-else class="el-dots el-dots--none">Éléments ?</span>
</template>

<script setup>
import { ELEMENTS, labelOf } from '@/utils/helpVocabulary';

// Résumé des éléments d'un personnage : pastilles, puis noms.
defineProps({ modelValue: { type: Array, default: () => [] } });
const color = (code) => ELEMENTS.find((e) => e.code === code)?.color;
</script>

<style scoped>
.el-dots { display: inline-flex; align-items: center; gap: 4px; font-size: 14px; color: var(--er-text-soft); white-space: nowrap; }
.el-dots-text { margin-left: 4px; }
.el-dots--none { color: var(--er-faint); }
</style>
