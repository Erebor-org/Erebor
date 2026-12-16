<template>
  <section class="tcp" aria-labelledby="tcp-h">
    <h3 id="tcp-h" class="tcp-h"><span class="tcp-no" aria-hidden="true">2</span> Tu as déjà des classes en tête ?</h3>
    <p class="tcp-help">Facultatif : les classes dont tu es sûr. La roue tirera le reste.</p>
    <div class="tcp-row">
      <ButtonRoyal ref="openerRef" variant="secondary" size="sm" :disabled="disabled || full" :aria-expanded="String(open)" aria-controls="tcp-grid" @click="toggle">
        + Choisir une classe
      </ButtonRoyal>
    </div>
    <p class="tcp-line" aria-live="polite">{{ line }}</p>
    <div v-if="open" id="tcp-grid" ref="panelRef" class="tcp-panel" tabindex="-1" role="region" aria-label="Choisir une classe" @keydown.esc="close">
      <div class="tcp-grid">
        <ClassTile
          v-for="k in TEAM_CLASSES"
          :key="k"
          :class-key="k"
          :tone="taken(k) ? 'off' : 'plain'"
          :badge="taken(k) ? 'Dans l’équipe' : ''"
          :disabled="disabled || full || taken(k)"
          with-info
          @pick="$emit('add', k)"
          @info="$emit('info', k, $event)"
        />
      </div>
      <div class="tcp-end">
        <ButtonRoyal size="sm" @click="close">Terminé</ButtonRoyal>
      </div>
    </div>
  </section>
</template>

<script setup>
// L'étape 2 (spec 11, § 5.2) : « + Choisir une classe » ouvre les 20 classes. Un clic ajoute la
// classe devant les classes tirées ; le sélecteur reste ouvert pour en ajouter une autre, et se
// ferme quand l'équipe est pleine ou avec « Terminé ». « ou je la choisis », sur une place vide,
// l'ouvre aussi (show()).
import { computed, nextTick, ref, watch } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import ClassTile from '@/components/roues/ClassTile.vue';
import { TEAM_CLASSES } from '@/utils/classRoles';

const props = defineProps({
  slots: { type: Array, required: true },
  size: { type: Number, required: true },
  dupes: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
});
defineEmits(['add', 'info']);

const open = ref(false);
const panelRef = ref(null);
const openerRef = ref(null);

const full = computed(() => props.slots.length >= props.size);
const chosen = computed(() => props.slots.filter((s) => s.chosen).length);
const taken = (k) => !props.dupes && props.slots.some((s) => s.cls === k);

const line = computed(() => {
  if (full.value) return 'L’équipe est pleine : retire une classe (✕) pour en choisir une autre.';
  const left = props.size - props.slots.length;
  const forWheel = `${left} place${left > 1 ? 's' : ''} pour la roue`;
  if (!chosen.value) return props.slots.length ? `Aucune classe choisie : ${forWheel}.` : 'Aucune classe choisie : la roue tirera toute l’équipe.';
  return `${chosen.value} classe${chosen.value > 1 ? 's' : ''} choisie${chosen.value > 1 ? 's' : ''}, ${forWheel}.`;
});

async function show() {
  open.value = true;
  await nextTick();
  panelRef.value?.scrollIntoView?.({ block: 'nearest' });
  panelRef.value?.focus({ preventScroll: true });
}
function close() {
  open.value = false;
  nextTick(() => openerRef.value?.$el?.focus?.());
}
function toggle() {
  if (open.value) close();
  else show();
}

// Équipe pleine : le sélecteur se ferme.
watch(full, (f) => { if (f && open.value) close(); });

defineExpose({ show, close, open });
</script>

<style scoped>
.tcp { display: flex; flex-direction: column; gap: 8px; }
.tcp-h { display: flex; align-items: center; gap: 10px; margin: 0; font-family: var(--er-font-display); font-weight: 700; font-size: 18px; color: var(--er-gold-light); }
.tcp-no {
  display: grid; place-items: center; width: 28px; height: 28px; flex: none; font-size: 15px;
  color: var(--er-on-gold); background: var(--er-gold);
}
.tcp-help, .tcp-line { margin: 0; font-size: 15px; color: var(--er-text-soft); }
.tcp-line { color: var(--er-muted); min-height: 1.4em; }
.tcp-row { display: flex; flex-wrap: wrap; gap: 8px; }
.tcp-panel { display: flex; flex-direction: column; gap: 10px; padding: 10px; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 50%, transparent); }
.tcp-panel:focus-visible { outline: 2px solid var(--er-gold-pale); outline-offset: 2px; }
.tcp-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 6px; }
.tcp-end { display: flex; justify-content: flex-end; }
@media (max-width: 1279.98px) { .tcp-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
@media (max-width: 420px) { .tcp-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
</style>
