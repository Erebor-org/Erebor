<template>
  <Teleport to="body">
    <div v-if="open" class="rd-overlay" @mousedown.self="$emit('close')">
      <section
        ref="box"
        class="rd"
        :class="{ 'rd--wide': wide, 'rd--pierre': variant === 'pierre' }"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="labelledby"
        tabindex="-1"
        @keydown="onKeydown"
      >
        <button type="button" class="rd-close" :aria-label="closeLabel" @click="$emit('close')">×</button>
        <slot />
      </section>
    </div>
  </Teleport>
</template>

<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { lockScroll, unlockScroll } from '@/utils/scrollLock';

// Coquille des dialogues du registre (enrôlement, ajout de mule) : parchemin, focus piégé,
// Échap et clic dehors pour fermer, défilement de la page bloqué, focus rendu en sortie.
const props = defineProps({
  open: { type: Boolean, default: false },
  labelledby: { type: String, required: true },
  wide: { type: Boolean, default: false },
  closeLabel: { type: String, default: 'Fermer' },
  // 'parchemin' (registre) ou 'pierre' (outils du registre, spec 05).
  variant: { type: String, default: 'parchemin', validator: (v) => ['parchemin', 'pierre'].includes(v) },
});
const emit = defineEmits(['close']);

const box = ref(null);
let returnFocus = null;
let locked = false;

watch(() => props.open, async (open) => {
  if (open) {
    returnFocus = document.activeElement;
    if (!locked) { lockScroll(); locked = true; }
    await nextTick();
    const first = box.value?.querySelector('[autofocus], input, textarea, select');
    (first || box.value)?.focus();
  } else {
    if (locked) { unlockScroll(); locked = false; }
    returnFocus?.focus?.();
    returnFocus = null;
  }
}, { immediate: true });

onBeforeUnmount(() => { if (locked) unlockScroll(); });

function onKeydown(e) {
  if (e.key === 'Escape') {
    e.preventDefault();
    e.stopPropagation();
    emit('close');
    return;
  }
  if (e.key !== 'Tab') return;
  const items = [...box.value.querySelectorAll('button:not([disabled]), [href], input:not([disabled]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])')];
  if (!items.length) return;
  const first = items[0];
  const last = items[items.length - 1];
  if (e.shiftKey && (document.activeElement === first || document.activeElement === box.value)) { e.preventDefault(); last.focus(); }
  else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
}
</script>

<style scoped>
.rd-overlay {
  position: fixed;
  inset: 0;
  z-index: 70;
  display: grid;
  place-items: start center;
  padding: 24px 12px;
  overflow-y: auto;
  background: var(--er-overlay);
}
.rd {
  position: relative;
  margin: auto 0;
  width: min(640px, 100%);
  padding: 34px 36px 28px;
  color: var(--er-ink);
  font-family: var(--er-font-body);
  background:
    radial-gradient(ellipse at 18% 12%, var(--er-parchment-light), transparent 55%),
    radial-gradient(ellipse at 85% 90%, var(--er-parchment-stain), transparent 50%),
    var(--er-parchment);
  box-shadow: 0 24px 60px rgba(8, 4, 5, .6);
  outline: none;
  animation: rd-in .25s ease-out;
}
.rd--wide { width: min(1120px, 100%); }
.rd-close {
  position: absolute;
  top: 12px;
  right: 12px;
  width: 36px;
  height: 36px;
  border: 1px solid var(--er-parchment-line);
  background: transparent;
  color: var(--er-ink);
  font-size: 24px;
  line-height: 1;
  cursor: pointer;
}
.rd-close:focus-visible { outline: 2px solid var(--er-ink-red); outline-offset: 2px; }
/* Dalle de pierre : les confirmations des outils du registre. Hors Royaume, panneau uni. */
.rd--pierre {
  color: var(--er-text);
  background: linear-gradient(160deg, var(--er-panel-2), var(--er-panel));
  border: 1px solid var(--er-line);
}
[data-theme='royaume'] .rd--pierre {
  background: var(--er-slab-tint), url('@/assets/textures/pierre.webp') 0 0 / 380px;
  border-color: var(--er-slab-line);
  box-shadow: var(--er-slab-shadow), 0 24px 60px rgba(8, 4, 5, .6);
}
.rd--pierre .rd-close { border-color: var(--er-line); color: var(--er-gold-light); }
.rd--pierre .rd-close:focus-visible { outline-color: var(--ring); }
@keyframes rd-in { from { opacity: 0; transform: translateY(10px); } }
@media (prefers-reduced-motion: reduce) { .rd { animation: none; } }
@media (max-width: 760px) { .rd { padding: 28px 16px 20px; } }
</style>
