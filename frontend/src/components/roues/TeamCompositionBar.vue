<template>
  <div class="tcb" :aria-label="sentence" role="group">
    <span class="tcb-lead" aria-hidden="true">{{ teamShort(size) }} =</span>
    <template v-for="(p, i) in places" :key="i">
      <span v-if="i > 0" class="tcb-plus" aria-hidden="true">+</span>
      <span class="tcb-box" :class="`tcb-box--${p.kind}`">
        <svg v-if="p.kind === 'wheel'" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" class="tcb-dice">
          <rect x="4" y="4" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" />
          <circle cx="9" cy="9" r="1.4" fill="currentColor" /><circle cx="15" cy="15" r="1.4" fill="currentColor" /><circle cx="12" cy="12" r="1.4" fill="currentColor" />
        </svg>
        <span class="tcb-name" aria-hidden="true">{{ p.label }}</span>
        <span class="tcb-tag" aria-hidden="true">{{ p.tag }}</span>
        <button v-if="p.kind !== 'wheel'" type="button" class="tcb-x" :disabled="disabled" :aria-label="p.kind === 'chosen' ? `Retirer ${p.label} de l’équipe` : `Vider la place ${i + 1} (${p.label})`" @click="$emit('remove', i)">✕</button>
      </span>
    </template>
  </div>
</template>

<script setup>
// La barre de composition (spec 11, § 5.2), toujours visible : elle se lit comme une phrase,
// « Ta B4 = Bellaphone + Zobal + Sacrieur + la roue ». Case dorée : ton choix ; case bleue :
// tirée ; case en pointillés avec un dé : à tirer.
import { computed } from 'vue';
import { classLabel } from '@/utils/classes';
import { joinFr } from '@/utils/teamReport';
import { teamShort } from '@/utils/teamState';

const props = defineProps({
  slots: { type: Array, required: true },
  size: { type: Number, required: true },
  disabled: { type: Boolean, default: false },
});
defineEmits(['remove']);

const places = computed(() => Array.from({ length: props.size }, (_, i) => {
  const s = props.slots[i];
  if (!s) return { kind: 'wheel', label: 'la roue', tag: 'à tirer' };
  return { kind: s.chosen ? 'chosen' : 'drawn', label: classLabel(s.cls), tag: s.chosen ? 'ton choix' : 'tirée' };
}));

const sentence = computed(() => {
  const names = props.slots.map((s) => `${classLabel(s.cls)} (${s.chosen ? 'ton choix' : 'tirée'})`);
  const left = props.size - props.slots.length;
  if (left > 0) names.push(left === 1 ? 'une place pour la roue' : `${left} places pour la roue`);
  return `${teamShort(props.size)} : ${joinFr(names)}`;
});
</script>

<style scoped>
.tcb { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.tcb-lead { font-family: var(--er-font-display); font-weight: 700; font-size: 20px; color: var(--er-gold-pale); margin-right: 2px; }
.tcb-plus { color: var(--er-gold-light); font-weight: 700; }
.tcb-box {
  display: inline-flex; align-items: center; gap: 6px; min-height: 40px; padding: 0 4px 0 10px;
  border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 60%, transparent);
}
.tcb-name { font-weight: 700; color: var(--er-text); }
.tcb-tag { font-size: 12px; color: var(--er-muted); }
.tcb-box--chosen { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 16%, var(--er-bg)); }
.tcb-box--chosen .tcb-tag { color: var(--er-gold-light); }
.tcb-box--drawn { border-color: var(--er-state-partant); background: color-mix(in srgb, var(--er-state-partant) 12%, var(--er-bg)); }
.tcb-box--drawn .tcb-tag { color: var(--er-state-partant); }
.tcb-box--wheel { padding-right: 10px; border-style: dashed; border-color: color-mix(in srgb, var(--er-gold) 55%, transparent); }
.tcb-box--wheel .tcb-name { font-weight: 400; color: var(--er-text-soft); }
.tcb-dice { color: var(--er-gold-light); }
.tcb-x {
  display: grid; place-items: center; width: 32px; height: 32px; padding: 0; border: 0; background: none;
  color: var(--er-text-soft); font-size: 14px; cursor: pointer;
}
.tcb-x:hover:not(:disabled) { color: var(--er-gold-pale); }
.tcb-x:focus-visible { outline: 2px solid var(--er-gold-pale); outline-offset: -2px; }
.tcb-x:disabled { cursor: not-allowed; opacity: .5; }
</style>
