<template>
  <section class="twp" aria-labelledby="twp-h">
    <h3 id="twp-h" class="twp-h"><span class="twp-no" aria-hidden="true">3</span> {{ heading }}</h3>
    <p class="twp-help">Laisse toutes les classes, retires-en, ou ne garde que tes hésitations.</p>
    <SegmentedButtons :model-value="mode" :options="MODES" aria-label="Les classes sur la roue" :disabled="disabled" @update:model-value="$emit('update:mode', $event)" />
    <template v-if="mode !== 'all'">
      <p class="twp-help">{{ mode === 'except' ? 'Un clic retire une classe de la roue.' : 'Un clic met une classe sur la roue.' }}</p>
      <div v-if="mode === 'only'" class="twp-roles">
        <span class="twp-tk">Les classes qui apportent :</span>
        <button v-for="r in ROLE_KEYS" :key="r" type="button" class="twp-role" :disabled="disabled" :aria-label="`Mettre sur la roue les classes ${ROLES[r].label}`" @click="$emit('addRole', r)">
          <RoleBadge :role="r" size="sm" />
        </button>
      </div>
      <div class="twp-grid">
        <ClassTile
          v-for="k in TEAM_CLASSES"
          :key="k"
          :class-key="k"
          v-bind="tileOf(k)"
          with-info
          @pick="$emit('toggle', k)"
          @info="$emit('info', k, $event)"
        />
      </div>
    </template>
    <p class="twp-sum" aria-live="polite">{{ summary }}</p>
  </section>
</template>

<script setup>
// L'étape 3 (spec 11, § 5.2) : ce que la roue tire. « Toutes les classes », « Toutes, sauf… »
// (un clic retire une classe : grisée, « Retirée ») ou « Seulement… » (un clic la met sur la
// roue : dorée), avec des raccourcis par rôle. Les classes de l'équipe sont inactives (sauf avec
// les doublons). La ligne de résumé dit tout.
import { computed } from 'vue';
import SegmentedButtons from '@/components/charts/SegmentedButtons.vue';
import ClassTile from '@/components/roues/ClassTile.vue';
import RoleBadge from '@/components/roues/RoleBadge.vue';
import { ROLES, ROLE_KEYS, TEAM_CLASSES } from '@/utils/classRoles';
import { classLabel } from '@/utils/classes';
import { joinFr } from '@/utils/teamReport';

const MODES = [
  { value: 'all', label: 'Toutes les classes' },
  { value: 'except', label: 'Toutes, sauf…' },
  { value: 'only', label: 'Seulement…' },
];

const props = defineProps({
  mode: { type: String, required: true },
  keys: { type: Array, required: true },
  slots: { type: Array, required: true },
  size: { type: Number, required: true },
  dupes: { type: Boolean, default: false },
  /** Les classes sur la roue pour la prochaine place. */
  pool: { type: Array, required: true },
  disabled: { type: Boolean, default: false },
});
defineEmits(['update:mode', 'toggle', 'addRole', 'info']);

const left = computed(() => Math.max(0, props.size - props.slots.length));
const heading = computed(() => {
  if (left.value === 0) return 'L’équipe est complète';
  if (left.value === 1) return props.size === 1 ? 'La roue tire ton personnage parmi…' : 'La roue tire la dernière place parmi…';
  return `La roue tire les ${left.value} places restantes parmi…`;
});

const inTeam = (k) => !props.dupes && props.slots.some((s) => s.cls === k);
function tileOf(k) {
  if (inTeam(k)) return { tone: 'off', badge: 'Dans l’équipe', disabled: true, pressed: null };
  if (props.mode === 'except') {
    const off = props.keys.includes(k);
    return { tone: off ? 'off' : 'plain', badge: off ? 'Retirée' : '', disabled: props.disabled, pressed: !off };
  }
  const on = props.keys.includes(k);
  return { tone: on ? 'on' : 'plain', badge: on ? 'Sur la roue' : '', disabled: props.disabled, pressed: on };
}

const summary = computed(() => {
  const mine = props.slots.filter((s) => s.chosen).map((s) => classLabel(s.cls));
  const parts = [];
  if (mine.length) parts.push(`Tu joues ${joinFr(mine)}.`);
  if (left.value === 0) {
    parts.push('L’équipe est complète.');
    return parts.join(' ');
  }
  const n = props.pool.length;
  const what = left.value === 1 ? (props.size === 1 ? 'ton personnage' : 'le dernier personnage') : `les ${left.value} personnages restants`;
  if (n === 0) parts.push('Aucune classe sur la roue : change le réglage.');
  else if (n <= 6) parts.push(`La roue tire ${what} parmi ${n} classe${n > 1 ? 's' : ''} : ${joinFr(props.pool.map(classLabel))}.`);
  else parts.push(`La roue tire ${what} parmi ${n} classes.`);
  return parts.join(' ');
});
</script>

<style scoped>
.twp { display: flex; flex-direction: column; gap: 8px; }
.twp-h { display: flex; align-items: center; gap: 10px; margin: 0; font-family: var(--er-font-display); font-weight: 700; font-size: 18px; color: var(--er-gold-light); }
.twp-no {
  display: grid; place-items: center; width: 28px; height: 28px; flex: none; font-size: 15px;
  color: var(--er-on-gold); background: var(--er-gold);
}
.twp-help { margin: 0; font-size: 15px; color: var(--er-text-soft); }
.twp-roles { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.twp-tk { font-size: 14px; color: var(--er-muted); margin-right: 2px; }
.twp-role { padding: 0; border: 0; background: none; cursor: pointer; min-height: 32px; }
.twp-role:hover:not(:disabled) :deep(.rb) { border-color: var(--er-gold-pale); }
.twp-role:focus-visible { outline: 2px solid var(--er-gold-pale); outline-offset: 2px; }
.twp-role:disabled { cursor: not-allowed; opacity: .6; }
.twp-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 6px; }
.twp-sum { margin: 0; font-size: 15px; color: var(--er-text); min-height: 1.4em; }
@media (max-width: 1279.98px) { .twp-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
@media (max-width: 420px) { .twp-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
/* Sur téléphone, les trois modes tiennent sur la largeur au lieu de défiler. */
@media (max-width: 520px) {
  .twp :deep(.seg) { display: flex; width: 100%; }
  .twp :deep(.seg-btn) { flex: 1 1 0; min-width: 0; padding: 4px 6px; white-space: normal; line-height: 1.2; }
}
</style>
