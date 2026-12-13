<template>
  <div class="pf-seg" role="group" :aria-label="label">
    <button
      v-for="option in options"
      :key="option.code"
      type="button"
      :aria-pressed="modelValue === option.code"
      @click="$emit('update:modelValue', modelValue === option.code ? null : option.code)"
    >
      {{ option.label }}
    </button>
  </div>
</template>

<script setup>
// Un seul choix (le vocal). Un second clic sur le choix actif le retire.
defineProps({
  modelValue: { type: String, default: null },
  options: { type: Array, required: true },
  label: { type: String, required: true },
});
defineEmits(['update:modelValue']);
</script>
