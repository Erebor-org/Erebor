<template>
  <Teleport to="body">
    <div class="tt-stack">
      <div class="tt-live" aria-live="polite" role="status">
        <TransitionGroup name="tt">
          <p v-for="t in okToasts" :key="t.id" class="tt">
            <span class="tt-seal" aria-hidden="true">✓</span>
            <span class="tt-text">{{ t.text }}</span>
            <button type="button" class="tt-close" aria-label="Fermer le message" @click="dismiss(t.id)">×</button>
          </p>
        </TransitionGroup>
      </div>
      <div class="tt-live" role="alert">
        <TransitionGroup name="tt">
          <p v-for="t in errorToasts" :key="t.id" class="tt tt--error">
            <span class="tt-seal" aria-hidden="true">!</span>
            <span class="tt-text">{{ t.text }}</span>
            <button type="button" class="tt-close" aria-label="Fermer le message" @click="dismiss(t.id)">×</button>
          </p>
        </TransitionGroup>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { computed } from 'vue';
import { useToasts } from '@/composables/useToasts';

// Bande de parchemin en bas de l'écran, au-dessus de la fiche et des modales.
const { toasts, dismiss } = useToasts();
const okToasts = computed(() => toasts.filter((t) => t.tone !== 'error'));
const errorToasts = computed(() => toasts.filter((t) => t.tone === 'error'));
</script>

<style scoped>
.tt-stack {
  position: fixed;
  left: 50%;
  bottom: 24px;
  z-index: 90;
  width: min(560px, calc(100vw - 24px));
  transform: translateX(-50%);
  display: flex;
  flex-direction: column;
  gap: 8px;
  pointer-events: none;
}
.tt-live { display: flex; flex-direction: column; gap: 8px; }
.tt {
  pointer-events: auto;
  margin: 0;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 12px 10px 10px;
  color: var(--er-ink);
  font-family: var(--er-font-body);
  font-size: 16px;
  background:
    radial-gradient(ellipse at 15% 20%, var(--er-parchment-light), transparent 60%),
    var(--er-parchment);
  border: 1px solid var(--er-parchment-line);
  box-shadow: 0 10px 24px rgba(20, 12, 6, .45);
  clip-path: polygon(0 4%, 3% 0, 30% 6%, 60% 0, 88% 5%, 100% 0, 99% 50%, 100% 100%, 70% 95%, 40% 100%, 12% 94%, 0 100%, 1% 50%);
}
.tt-seal {
  flex: none;
  width: 32px;
  height: 32px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: var(--er-ink-gold);
  color: var(--er-parchment);
  font-family: var(--er-font-display);
  font-size: 16px;
}
.tt--error .tt-seal { background: var(--er-wax); color: var(--er-wax-text); }
.tt--error .tt-text { color: var(--er-ink-red); }
.tt-text { flex: 1; min-width: 0; }
.tt-close {
  flex: none;
  width: 28px;
  height: 28px;
  border: 0;
  background: transparent;
  color: var(--er-ink-muted);
  font-size: 20px;
  line-height: 1;
  cursor: pointer;
}
.tt-close:focus-visible { outline: 2px solid var(--er-ink-red); outline-offset: 2px; }
.tt-enter-active, .tt-leave-active { transition: opacity .25s ease, transform .25s ease; }
.tt-enter-from, .tt-leave-to { opacity: 0; transform: translateY(12px); }
@media (prefers-reduced-motion: reduce) {
  .tt-enter-active, .tt-leave-active { transition: none; }
}
</style>
