<template>
  <div class="el-picker" role="group" :aria-label="label">
    <button
      v-for="el in ELEMENTS"
      :key="el.code"
      type="button"
      class="pf-chip el-chip"
      :aria-pressed="modelValue.includes(el.code)"
      @click="toggle(el.code)"
    >
      <span class="pf-dot" :style="{ background: el.color }" aria-hidden="true"></span>
      {{ el.label }}
    </button>
  </div>
</template>

<script setup>
import { ELEMENTS } from '@/utils/helpVocabulary';

// Les éléments joués par un personnage : cinq boutons à bascule (pastille et nom).
const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  label: { type: String, default: 'Éléments' },
});
const emit = defineEmits(['update:modelValue']);

function toggle(code) {
  const set = new Set(props.modelValue);
  set.has(code) ? set.delete(code) : set.add(code);
  emit('update:modelValue', ELEMENTS.map((e) => e.code).filter((c) => set.has(c)));
}
</script>

<style scoped>
.el-picker { display: flex; flex-wrap: wrap; gap: 6px; }
.el-chip { padding: 0 12px; font-size: 14px; }
</style>
