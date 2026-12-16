<template>
  <component :is="interactive ? 'button' : 'span'" :type="interactive ? 'button' : undefined" class="ec" :class="{ 'is-btn': interactive, 'is-none': !el }" :style="{ '--ec-c': el?.color ?? 'var(--er-muted)' }" :aria-label="interactive ? `Élément : ${el?.label ?? 'à venir'}. Changer d’élément` : undefined">
    <span class="ec-dot" aria-hidden="true" />
    <span>{{ el?.label ?? 'à venir' }}</span>
  </component>
</template>

<script setup>
// Un élément (Terre, Feu, Eau, Air, Multi) : une pastille et son nom, jamais la couleur seule.
// En bouton, un clic passe au suivant (spec 11, § 5.7).
import { computed } from 'vue';
import { ELEMENTS } from '@/utils/classRoles';

const props = defineProps({
  element: { type: String, default: null },
  interactive: { type: Boolean, default: false },
});
const el = computed(() => (props.element ? ELEMENTS[props.element] ?? null : null));
</script>

<style scoped>
.ec {
  display: inline-flex; align-items: center; gap: 6px; min-height: 30px; padding: 0 10px;
  font: inherit; font-weight: 700; font-size: 14px; color: var(--er-text);
  border: 1px solid color-mix(in srgb, var(--ec-c) 75%, transparent); background: color-mix(in srgb, var(--er-bg) 70%, transparent);
}
.ec.is-btn { min-height: 36px; cursor: pointer; }
.ec.is-btn:hover { border-color: var(--er-gold-pale); }
.ec.is-btn:focus-visible { outline: 2px solid var(--er-gold-pale); outline-offset: 2px; }
.ec.is-none { font-weight: 400; color: var(--er-muted); border-style: dashed; }
.ec-dot { width: 10px; height: 10px; border-radius: 50%; background: var(--ec-c); box-shadow: 0 0 0 1px rgba(0, 0, 0, .4); }
</style>
