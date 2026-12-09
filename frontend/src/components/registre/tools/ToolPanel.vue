<template>
  <FramePanel
    v-if="open"
    ref="root"
    as="section"
    variant="pierre"
    still
    class="tp"
    :aria-labelledby="titleId"
    @keydown.esc.stop="$emit('close')"
  >
    <div class="tp-head">
      <h2 :id="titleId" class="tp-title">{{ title }}</h2>
      <button type="button" class="tool-btn tool-btn--sm tp-close" aria-label="Fermer" @click="$emit('close')">×</button>
    </div>
    <form class="tp-body" novalidate @submit.prevent="$emit('submit')">
      <slot />
      <div class="tp-foot">
        <button type="button" class="tool-btn" @click="$emit('close')">Annuler</button>
        <ButtonRoyal type="submit" :variant="submitVariant" size="sm" :disabled="busy">{{ busy ? busyLabel : submitLabel }}</ButtonRoyal>
      </div>
    </form>
  </FramePanel>
</template>

<script setup>
import { nextTick, ref, watch } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';

// Panneau de formulaire des outils (inscrire, modifier…) posé au-dessus de la liste. Le focus
// va au premier champ à l'ouverture et revient au bouton qui l'a ouvert ; Échap ferme.
const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, required: true },
  submitLabel: { type: String, default: 'Enregistrer' },
  busyLabel: { type: String, default: 'Enregistrement…' },
  submitVariant: { type: String, default: 'primary' },
  busy: { type: Boolean, default: false },
});
defineEmits(['close', 'submit']);

const root = ref(null);
const titleId = `tp-${Math.random().toString(36).slice(2, 8)}`;
let returnFocus = null;

watch(() => props.open, async (open) => {
  if (open) {
    returnFocus = document.activeElement;
    await nextTick();
    const el = root.value?.$el;
    el?.scrollIntoView?.({ block: 'nearest' });
    el?.querySelector('input, textarea, select')?.focus();
  } else {
    returnFocus?.focus?.();
    returnFocus = null;
  }
}, { immediate: true });
</script>

<style scoped>
.tp { display: flex; flex-direction: column; gap: 14px; padding: 22px; }
.tp-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
.tp-title { margin: 0; font-family: var(--er-font-display); font-size: 20px; font-weight: 600; color: var(--er-text); }
.tp-close { font-size: 20px; width: 40px; }
.tp-body { display: flex; flex-direction: column; gap: 14px; }
.tp-foot { display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap; }
@media (max-width: 600px) {
  .tp { padding: 18px 14px; }
  .tp-foot > * { flex: 1; }
}
</style>
