<template>
  <RouterLink v-if="to" :to="to" class="btn-royal" :class="classes"><slot /></RouterLink>
  <a v-else-if="href" :href="href" class="btn-royal" :class="classes"><slot /></a>
  <button v-else :type="type" class="btn-royal" :class="classes" :disabled="disabled"><slot /></button>
</template>

<script setup>
import { computed } from 'vue';

// Bouton taillé (rayon 0) du thème Royaume.
// primary : fond or ; secondary : contour or ; danger : fond rouge Erebor et bordure or.
const props = defineProps({
  variant: { type: String, default: 'primary', validator: v => ['primary', 'secondary', 'danger'].includes(v) },
  size: { type: String, default: 'md', validator: v => ['sm', 'md', 'lg'].includes(v) },
  to: { type: [String, Object], default: null },
  href: { type: String, default: null },
  type: { type: String, default: 'button' },
  disabled: { type: Boolean, default: false },
  block: { type: Boolean, default: false },
});

const classes = computed(() => [`btn-royal--${props.variant}`, `btn-royal--${props.size}`, { 'btn-royal--block': props.block }]);
</script>

<style scoped>
.btn-royal {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  padding: 0 24px;
  font-family: var(--er-font-display);
  font-size: 15px;
  letter-spacing: 0.06em;
  text-decoration: none;
  border: 1px solid var(--er-gold);
  border-radius: 0;
  cursor: pointer;
  white-space: nowrap;
  transition: background-color 0.2s, color 0.2s, border-color 0.2s;
}
.btn-royal--sm { min-height: 40px; padding: 0 16px; font-size: 14px; }
.btn-royal--md { min-height: 46px; }
.btn-royal--lg { min-height: 50px; padding: 0 26px; }
.btn-royal--block { display: flex; width: 100%; }

.btn-royal--primary {
  font-weight: 700;
  color: var(--er-on-gold);
  background-color: var(--er-gold);
}
.btn-royal--primary:hover { background-color: var(--er-gold-light); border-color: var(--er-gold-light); }

.btn-royal--secondary {
  font-weight: 500;
  color: var(--er-text);
  background-color: transparent;
}
.btn-royal--secondary:hover { color: var(--er-gold-pale); background-color: var(--er-panel-2); }

.btn-royal--danger {
  font-weight: 600;
  color: var(--er-on-red);
  background-color: var(--er-red);
}
.btn-royal--danger:hover { background-color: var(--er-red-bright); }

.btn-royal:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 3px;
}
.btn-royal:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
</style>
