<template>
  <div class="pf-chips" role="group" :aria-label="label">
    <button
      v-for="option in options"
      :key="option.code"
      type="button"
      class="pf-chip"
      :aria-pressed="modelValue.includes(option.code)"
      :title="showCode ? option.label : undefined"
      :disabled="disabled"
      @click="toggle(option.code)"
    >
      {{ showCode ? option.code : option.label }}
      <span v-if="showCode" class="pf-sr-only">{{ option.label }}</span>
    </button>
  </div>
</template>

<script setup>
// Puces à bascule, plusieurs choix possibles (envies, rôle, aide, langues). L'ordre rendu
// suit le vocabulaire, pas l'ordre des clics.
const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  options: { type: Array, required: true },
  label: { type: String, required: true },
  // Langues : on affiche le code (FR, EN…), le nom complet en infobulle et pour les lecteurs d'écran.
  showCode: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);

function toggle(code) {
  const set = new Set(props.modelValue);
  set.has(code) ? set.delete(code) : set.add(code);
  emit('update:modelValue', props.options.map((o) => o.code).filter((c) => set.has(c)));
}
</script>
