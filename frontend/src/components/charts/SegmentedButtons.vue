<template>
  <div ref="group" class="seg" role="radiogroup" :aria-label="ariaLabel" @keydown="onKey">
    <button
      v-for="opt in options"
      :key="String(opt.value)"
      type="button"
      role="radio"
      class="seg-btn"
      :class="{ 'is-on': opt.value === modelValue }"
      :aria-checked="opt.value === modelValue ? 'true' : 'false'"
      :tabindex="opt.value === modelValue ? 0 : -1"
      :disabled="disabled"
      @click="$emit('update:modelValue', opt.value)"
    >
      {{ opt.label }}
    </button>
  </div>
</template>

<script setup>
// Boutons groupés (un seul choix) : « Arrivés » des statistiques, « Période » du recrutement.
// Clavier : flèches gauche et droite, comme un groupe de boutons radio.
import { ref } from 'vue';

const props = defineProps({
  modelValue: { type: [String, Number], default: null },
  /** [{ value, label }] */
  options: { type: Array, required: true },
  ariaLabel: { type: String, required: true },
  /** Tout le groupe inactif (pendant un tirage des Roues, par exemple). */
  disabled: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);
const group = ref(null);

function onKey(e) {
  if (props.disabled || !['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
  e.preventDefault();
  const i = props.options.findIndex((o) => o.value === props.modelValue);
  const next = (i + (e.key === 'ArrowRight' ? 1 : -1) + props.options.length) % props.options.length;
  emit('update:modelValue', props.options[next].value);
  requestAnimationFrame(() => group.value?.querySelectorAll('.seg-btn')[next]?.focus());
}
</script>

<style scoped>
.seg {
  display: inline-flex;
  max-width: 100%;
  overflow-x: auto;
  border: 1px solid color-mix(in srgb, var(--er-gold) 45%, transparent);
  background: color-mix(in srgb, var(--er-bg) 50%, transparent);
}
.seg-btn {
  flex: none;
  min-height: 42px;
  padding: 0 14px;
  border: 0;
  border-right: 1px solid color-mix(in srgb, var(--er-gold) 25%, transparent);
  background: transparent;
  color: var(--er-text-soft);
  font: inherit;
  font-size: 15px;
  white-space: nowrap;
  cursor: pointer;
}
.seg-btn:last-child { border-right: 0; }
.seg-btn:hover { background: color-mix(in srgb, var(--er-gold) 12%, transparent); }
.seg-btn.is-on { background: color-mix(in srgb, var(--er-gold) 28%, transparent); color: var(--er-gold-pale); }
.seg-btn:disabled { cursor: not-allowed; opacity: .55; }
.seg-btn:disabled:hover { background: transparent; }
.seg-btn.is-on:disabled:hover { background: color-mix(in srgb, var(--er-gold) 28%, transparent); }
.seg-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
</style>
