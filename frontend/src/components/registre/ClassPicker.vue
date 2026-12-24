<template>
  <div class="cp" :class="{ 'cp--dark': dark }" role="group" :aria-label="label">
    <button
      v-for="c in classes"
      :key="c.key"
      type="button"
      class="cp-item"
      :class="{ 'is-on': c.key === modelValue }"
      :aria-pressed="c.key === modelValue ? 'true' : 'false'"
      :disabled="disabled"
      @click="$emit('update:modelValue', c.key)"
    >
      <img :src="c.icon" alt="" width="44" height="44" />
      <span>{{ c.label }}</span>
    </button>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { CLASS_KEYS, classIcon, classLabel } from '@/utils/classes';

// Grille des classes (portrait et nom), sur parchemin, ou sur la pierre avec `dark`. Un clic choisit
// la classe. `sex` (0 homme, 1 femme) choisit les portraits.
const props = defineProps({
  modelValue: { type: String, default: '' },
  label: { type: String, default: 'Classe' },
  disabled: { type: Boolean, default: false },
  dark: { type: Boolean, default: false },
  sex: { type: Number, default: null },
});
defineEmits(['update:modelValue']);

const classes = computed(() => CLASS_KEYS.map((key) => ({ key, label: classLabel(key), icon: classIcon(key, { sex: props.sex }) })));
</script>

<style scoped>
.cp {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(76px, 1fr));
  gap: 6px;
}
.cp-item {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 3px;
  padding: 6px 2px 5px;
  border: 1px solid var(--er-parchment-line);
  background: transparent;
  color: var(--er-ink);
  font: inherit;
  font-size: 13px;
  line-height: 1.1;
  cursor: pointer;
}
.cp-item img { width: 44px; height: 44px; border-radius: 50%; }
.cp-item:hover:not(:disabled) { background: color-mix(in srgb, var(--er-ink-gold) 14%, transparent); }
.cp-item.is-on {
  border-color: var(--er-ink-red);
  background: color-mix(in srgb, var(--er-ink-red) 12%, transparent);
  box-shadow: inset 0 0 0 1px var(--er-ink-red);
}
.cp-item:disabled { opacity: .5; cursor: default; }
.cp-item:focus-visible { outline: 2px solid var(--er-ink-red); outline-offset: 2px; }
.cp--dark .cp-item { border-color: var(--er-line); background: color-mix(in srgb, var(--er-bg) 50%, transparent); color: var(--er-text); }
.cp--dark .cp-item:hover:not(:disabled) { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.cp--dark .cp-item.is-on { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 22%, transparent); box-shadow: inset 0 0 0 1px var(--er-gold); }
.cp--dark .cp-item:focus-visible { outline-color: var(--ring); }
@media (max-width: 560px) {
  .cp { grid-template-columns: repeat(auto-fill, minmax(64px, 1fr)); }
  .cp-item img { width: 36px; height: 36px; }
}
</style>
