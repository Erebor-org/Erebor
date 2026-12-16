<template>
  <span class="tc"><EventTypeIcon :type="type" :size="15" />{{ label }}</span>
</template>

<script setup>
import { computed } from 'vue';
import EventTypeIcon from './EventTypeIcon.vue';
import { typeLabel } from '@/utils/events';

const props = defineProps({ type: { type: String, required: true } });
const label = computed(() => typeLabel(props.type));
</script>

<style scoped>
.tc {
  display: inline-flex; align-items: center; gap: 7px; padding: 4px 10px;
  border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 82%, transparent);
  color: var(--er-text); font-size: 13px; white-space: nowrap;
}
</style>
