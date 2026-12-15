<template>
  <div v-if="show" class="gs" aria-hidden="true">
    <span v-for="f in flakes" :key="f.i" class="gs-flake" :style="f.style" />
  </div>
</template>

<script setup>
// Des paillettes d'or qui tombent quelques secondes (spec 11, § 4.5), en CSS, à la place de
// canvas-confetti. Rien si l'on réduit les animations. `burst` change : elles retombent.
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
  burst: { type: Number, default: 0 },
  count: { type: Number, default: 28 },
  duration: { type: Number, default: 3600 },
});

const reduced = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
const show = ref(false);
let timer = null;

/** Positions et délais fixes par index (une fonction de i, sans hasard : le rendu est stable). */
const flakes = computed(() => Array.from({ length: props.count }, (_, i) => {
  const x = (i * 37) % 100;
  const delay = ((i * 211) % 1400) / 1000;
  const fall = 1.8 + ((i * 53) % 90) / 100;
  const size = 4 + (i % 4) * 2;
  const tone = ['var(--er-gold)', 'var(--er-gold-light)', 'var(--er-gold-pale)'][i % 3];
  return { i, style: { left: `${x}%`, width: `${size}px`, height: `${size * 1.6}px`, background: tone, animationDelay: `${delay}s`, animationDuration: `${fall}s`, '--gs-drift': `${((i % 5) - 2) * 14}px` } };
}));

function start() {
  if (reduced) return;
  show.value = true;
  clearTimeout(timer);
  timer = setTimeout(() => { show.value = false; }, props.duration);
}

watch(() => props.burst, (v) => { if (v) start(); }, { immediate: true });
onBeforeUnmount(() => clearTimeout(timer));
</script>

<style scoped>
.gs { position: absolute; inset: 0; overflow: hidden; pointer-events: none; z-index: 3; }
.gs-flake {
  position: absolute; top: -20px; border-radius: 1px; opacity: 0;
  box-shadow: 0 0 6px color-mix(in srgb, var(--er-gold) 70%, transparent);
  animation-name: gs-fall; animation-timing-function: cubic-bezier(.3, .1, .6, 1); animation-iteration-count: 2;
}
@keyframes gs-fall {
  0% { transform: translate(0, 0) rotate(0deg); opacity: 0; }
  10% { opacity: 1; }
  100% { transform: translate(var(--gs-drift), 520px) rotate(540deg); opacity: 0; }
}
@media (prefers-reduced-motion: reduce) {
  .gs { display: none; }
}
</style>
